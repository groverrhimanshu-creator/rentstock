<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class Sales
{
    /* Next invoice number of the financial year, e.g. KPI/26-27/001. Each year starts again at 001. A deleted invoice's number is used again. */
    public static function nextNo(): string
    {
        return Numbers::invoice();
    }

    /* Tags that are only a placeholder, not a real serial number. */
    public static function junkSerial(string $t): bool
    {
        return in_array(strtolower(trim($t)), ['', '0', '-', '--', 'na', 'n/a', 'none', 'null', 'nil', 'no'], true);
    }

    /* Serial numbers (brand tags) written on the purchases of no-barcode items and not yet sold or out on rent. Returns [item id => [serial, ...]]. */
    public static function serialPool(?array $itemIds = null): array
    {
        $split = fn ($v) => preg_split('/[\s,;]+/', (string) $v);
        $q = DB::table('purchase_lines')->where('barcoded', 0)->whereNotNull('brand_tags')->where('brand_tags', '!=', '');
        if ($itemIds !== null) {
            $q->whereIn('item_id', $itemIds);
        }
        $pool = [];
        foreach ($q->get(['item_id', 'brand_tags']) as $r) {
            foreach ($split($r->brand_tags) as $t) {
                if (!self::junkSerial($t)) {
                    $pool[(int) $r->item_id][$t] = true;
                }
            }
        }
        $used = DB::table('sale_lines')->whereNotNull('serials')->where('serials', '!=', '');
        if ($itemIds !== null) {
            $used->whereIn('item_id', $itemIds);
        }
        foreach ($used->get(['item_id', 'serials']) as $r) {
            foreach ($split($r->serials) as $t) {
                unset($pool[(int) $r->item_id][$t]);
            }
        }
        if (!\Illuminate\Support\Facades\Schema::hasColumn('rental_lines', 'serials')) {
            return array_map(fn ($a) => array_keys($a), array_filter($pool));   // migration not run yet
        }
        $out = DB::table('rental_lines')->whereNotNull('serials')->where('serials', '!=', '')->whereColumn('qty_back', '<', 'qty');
        if ($itemIds !== null) {
            $out->whereIn('item_id', $itemIds);
        }
        foreach ($out->get(['item_id', 'serials']) as $r) {
            foreach ($split($r->serials) as $t) {
                unset($pool[(int) $r->item_id][$t]);
            }
        }
        return array_map(fn ($a) => array_keys($a), array_filter($pool));
    }

    /* Checks the serial numbers given for one quantity line: not more than the quantity and all still in stock. Throws a plain message. */
    public static function checkSerials(int $itemId, int $qty, array $serials): void
    {
        if (!$serials) {
            return;
        }
        $nm = (string) DB::table('items')->where('id', $itemId)->value('name');
        if (count($serials) > $qty) {
            throw new RuntimeException($nm . ': ' . count($serials) . ' serial numbers given for a quantity of ' . $qty . '.');
        }
        $avail = self::serialPool([$itemId])[$itemId] ?? [];
        foreach ($serials as $t) {
            if (!in_array($t, $avail, true)) {
                throw new RuntimeException('Serial ' . $t . ' of ' . $nm . ' is not in stock (already sold or on rent).');
            }
        }
    }

    /*
     * $d: customer_id, type, pay_mode, remark, lines => [['code' => int|null, 'item_id' => int, 'qty' => int, 'price' => float]]
     * Returns the new sale id. Throws RuntimeException with a plain message when something cannot be sold.
     */
    public static function create(array $d, ?int $userId): int
    {
        return DB::transaction(function () use ($d, $userId) {
            $customer = DB::table('customers')->where('id', $d['customer_id'])->first(['id', 'name', 'state_code']);
            if (!$customer) {
                throw new RuntimeException('Please choose a customer.');
            }
            $companyState = (string) DB::table('company_profile')->where('id', 1)->value('state_code');
            $mode = Tax::mode((string) $customer->state_code, $d['type'], $companyState);

            // Barcoded pieces: lock them and make sure each is still in stock.
            $codes = array_values(array_filter(array_column($d['lines'], 'code')));
            $devs = $codes ? DB::table('devices')->whereIn('code', $codes)->lockForUpdate()->get(['code', 'item_id', 'status'])->keyBy('code') : collect();
            $need = [];
            foreach ($d['lines'] as $l) {
                if ($l['code']) {
                    $dv = $devs[$l['code']] ?? null;
                    if (!$dv) {
                        throw new RuntimeException('Barcode ' . Barcodes::text($l['code']) . ' is not in the system.');
                    }
                    if ($dv->status !== 'in_stock') {
                        throw new RuntimeException(Barcodes::text($l['code']) . ' is ' . strtolower(Stock::STATUS[$dv->status][0] ?? $dv->status) . ', not in stock.');
                    }
                } else {
                    $need[$l['item_id']] = ($need[$l['item_id']] ?? 0) + $l['qty'];
                }
            }
            // Items that are not counted in stock need no check. The rest: lock the count and make sure there is enough.
            $need = array_diff_key($need, Stock::unstocked(array_keys($need)));
            foreach ($need as $itemId => $qty) {
                $have = (int) DB::table('item_qty')->where('item_id', $itemId)->lockForUpdate()->value('qty');
                if ($have < $qty) {
                    $name = (string) DB::table('items')->where('id', $itemId)->value('name');
                    throw new RuntimeException('Not enough ' . $name . ' in stock (' . $have . ' left).');
                }
            }

            // Serial numbers given for no-barcode pieces: not more than the quantity, none twice, none already sold.
            $taken = [];
            foreach ($d['lines'] as $l) {
                $ser = $l['serials'] ?? [];
                if (!$ser) {
                    continue;
                }
                $nm = (string) DB::table('items')->where('id', $l['item_id'])->value('name');
                if (count($ser) > $l['qty']) {
                    throw new RuntimeException($nm . ': ' . count($ser) . ' serial numbers given for a quantity of ' . $l['qty'] . '.');
                }
                $avail = self::serialPool([(int) $l['item_id']])[(int) $l['item_id']] ?? [];
                foreach ($ser as $t) {
                    if (isset($taken[$l['item_id'] . '|' . $t])) {
                        throw new RuntimeException('Serial ' . $t . ' is added twice.');
                    }
                    $taken[$l['item_id'] . '|' . $t] = true;
                    if (DB::table('sale_lines')->where('item_id', $l['item_id'])->where('serials', 'like', '%' . $t . '%')->get(['serials'])->contains(fn ($x) => in_array($t, preg_split('/[\s,;]+/', (string) $x->serials), true))) {
                        throw new RuntimeException('Serial ' . $t . ' of ' . $nm . ' is already sold.');
                    }
                }
            }

            $items = DB::table('items')->whereIn('id', array_column($d['lines'], 'item_id'))->get(['id', 'hsn', 'gst_percent'])->keyBy('id');
            $calc = [];
            foreach ($d['lines'] as $l) {
                $calc[] = ['qty' => $l['qty'], 'price' => $l['price'], 'gst' => (float) $items[$l['item_id']]->gst_percent];
            }
            $t = Tax::totals($calc, $mode);

            $no = self::nextNo();
            $sid = DB::table('sales')->insertGetId([
                'no' => $no, 'customer_id' => $customer->id, 'type' => $d['type'], 'pay_mode' => $d['pay_mode'], 'remark' => $d['remark'],
                'tax_mode' => $mode, 'taxable' => $t['taxable'], 'cgst' => $t['cg'], 'sgst' => $t['sg'], 'igst' => $t['ig'], 'total' => $t['total'],
                'user_id' => $userId, 'created_at' => now(),
            ]);

            $now = now();
            $history = [];
            foreach ($d['lines'] as $l) {
                $it = $items[$l['item_id']];
                DB::table('sale_lines')->insert([
                    'sale_id' => $sid, 'item_id' => $l['item_id'], 'code' => $l['code'] ?: null, 'qty' => $l['qty'],
                    'price' => $l['price'], 'gst_percent' => $it->gst_percent, 'hsn' => $it->hsn,
                    'serials' => !empty($l['serials']) ? implode(', ', $l['serials']) : null,
                ]);
                if ($l['code']) {
                    DB::table('devices')->where('code', $l['code'])->update(['status' => 'sold', 'customer_id' => $customer->id]);
                    $history[] = ['code' => $l['code'], 'at' => $now, 'text' => 'Sold to ' . $customer->name . ' · invoice ' . $no, 'user_id' => $userId];
                }
            }
            foreach (array_chunk($history, 500) as $c) {
                DB::table('device_history')->insert($c);
            }
            foreach ($need as $itemId => $qty) {
                DB::table('item_qty')->where('item_id', $itemId)->decrement('qty', $qty);
            }
            Audit::created('sale invoice', 'sales', (int) $sid);
            return $sid;
        });
    }

    /*
     * For sold items that go on a rental invoice. $lines: [['code' => int|null, 'item_id' => int, 'qty' => int, 'price' => float]].
     * checkLines locks the pieces and counts and throws when something is not in stock. Call it inside a transaction.
     */
    public static function checkLines(array $lines): void
    {
        $codes = array_values(array_filter(array_column($lines, 'code')));
        $devs = $codes ? DB::table('devices')->whereIn('code', $codes)->lockForUpdate()->get(['code', 'item_id', 'status'])->keyBy('code') : collect();
        $need = [];
        foreach ($lines as $l) {
            if ($l['code']) {
                $dv = $devs[$l['code']] ?? null;
                if (!$dv) {
                    throw new RuntimeException('Barcode ' . Barcodes::text($l['code']) . ' is not in the system.');
                }
                if ($dv->status !== 'in_stock') {
                    throw new RuntimeException(Barcodes::text($l['code']) . ' is ' . strtolower(Stock::STATUS[$dv->status][0] ?? $dv->status) . ', not in stock.');
                }
            } else {
                $need[$l['item_id']] = ($need[$l['item_id']] ?? 0) + $l['qty'];
            }
        }
        $need = array_diff_key($need, Stock::unstocked(array_keys($need)));
        foreach ($need as $itemId => $qty) {
            $have = (int) DB::table('item_qty')->where('item_id', $itemId)->lockForUpdate()->value('qty');
            if ($have < $qty) {
                $name = (string) DB::table('items')->where('id', $itemId)->value('name');
                throw new RuntimeException('Not enough ' . $name . ' in stock (' . $have . ' left).');
            }
        }
    }

    /* Takes the sold lines out of stock: pieces become sold to the customer, quantity items are reduced. Call after checkLines. */
    public static function takeLines(array $lines, object $customer, string $no, ?int $userId): void
    {
        $now = now();
        $history = [];
        $unstocked = Stock::unstocked(array_column(array_filter($lines, fn ($l) => !$l['code']), 'item_id'));
        foreach ($lines as $l) {
            if ($l['code']) {
                DB::table('devices')->where('code', $l['code'])->update(['status' => 'sold', 'customer_id' => $customer->id]);
                $history[] = ['code' => $l['code'], 'at' => $now, 'text' => 'Sold to ' . $customer->name . ' · invoice ' . $no, 'user_id' => $userId];
            } elseif (!isset($unstocked[(int) $l['item_id']])) {
                DB::table('item_qty')->where('item_id', $l['item_id'])->decrement('qty', $l['qty']);
            }
        }
        foreach (array_chunk($history, 500) as $c) {
            DB::table('device_history')->insert($c);
        }
    }

    /* Invoice rows: lines with the same item and price are joined into one row, with all their barcodes listed. */
    public static function groupLines($lines): array
    {
        $g = [];
        foreach ($lines as $l) {
            $k = $l->item_id . '|' . $l->price;
            $g[$k] ??= ['item_id' => $l->item_id, 'name' => $l->name, 'hsn' => $l->hsn, 'price' => (float) $l->price, 'gst' => (float) $l->gst_percent, 'qty' => 0, 'codes' => [], 'serials' => []];
            $g[$k]['qty'] += $l->qty;
            if (!empty($l->serials)) {
                $g[$k]['serials'] = array_merge($g[$k]['serials'], preg_split('/[\s,;]+/', (string) $l->serials));
            }
            if ($l->code) {
                $g[$k]['codes'][] = (int) $l->code;
            }
        }
        return array_values($g);
    }

    /* Why an invoice cannot be edited or deleted, or null when it can. */
    public static function blocker(int $id, bool $forDelete): ?string
    {
        $s = DB::table('sales')->where('id', $id)->first(['id', 'customer_id', 'paid']);
        if (!$s) {
            return 'That invoice was not found.';
        }
        $verb = $forDelete ? 'deleted' : 'edited';
        if ($forDelete && (float) $s->paid > 0) {
            return 'This invoice cannot be ' . $verb . '. A payment of INR ' . Tax::money($s->paid) . ' is already recorded against it.';
        }
        if ($forDelete) {
            $moved = DB::table('sale_lines as l')->join('devices as d', 'd.code', '=', 'l.code')->where('l.sale_id', $id)
                ->where(function ($w) use ($s) {
                    $w->where('d.status', '!=', 'sold')->orWhere('d.customer_id', '!=', $s->customer_id);
                })->count();
            if ($moved) {
                return 'This invoice cannot be deleted. ' . $moved . ' of its items are no longer shown as sold to this customer (they may have moved on since).';
            }
        }
        return null;
    }

    /* Is this serial already on another sale line of the item? */
    private static function serialSold(int $itemId, string $t, int $exceptLine = 0): bool
    {
        return DB::table('sale_lines')->where('item_id', $itemId)->where('id', '!=', $exceptLine)->where('serials', 'like', '%' . $t . '%')->get(['serials'])
            ->contains(fn ($x) => in_array($t, preg_split('/[\s,;]+/', (string) $x->serials), true));
    }

    /*
     * Edit: customer, type, payment mode, remark, the price of each line, and the items.
     * $d['prices'] [line id => price]; $d['qtys'] [line id => new quantity] (items without barcode only); $d['lserials'] [line id => [serials]];
     * $d['remove'] [line id, ...] (the piece / quantity goes back into stock); $d['add'] same lines as a new sale (code, item_id, qty, price, serials).
     */
    public static function update(int $id, array $d, ?int $userId): void
    {
        DB::transaction(function () use ($id, $d, $userId) {
            $s = DB::table('sales')->where('id', $id)->lockForUpdate()->first();
            if (!$s) {
                throw new RuntimeException('That invoice was not found.');
            }
            if ($m = self::blocker($id, false)) {
                throw new RuntimeException($m);
            }
            $customer = DB::table('customers')->where('id', $d['customer_id'])->first(['id', 'name', 'state_code']);
            if (!$customer) {
                throw new RuntimeException('Please choose a customer.');
            }
            $companyState = (string) DB::table('company_profile')->where('id', 1)->value('state_code');
            $mode = Tax::mode((string) $customer->state_code, $d['type'], $companyState);
            $now = now();
            $remove = array_map('intval', $d['remove'] ?? []);
            $qtys = $d['qtys'] ?? [];
            $lser = $d['lserials'] ?? [];
            $add = $d['add'] ?? [];
            $changes = [];
            $hist = [];

            $lines = DB::table('sale_lines')->where('sale_id', $id)->get();
            $unstockedAll = Stock::unstocked($lines->pluck('item_id')->merge(array_column($add, 'item_id'))->unique()->values()->all());
            $stockBack = function (int $itemId, int $n) use ($unstockedAll) {
                if ($n > 0 && !isset($unstockedAll[$itemId])) {
                    DB::statement('INSERT INTO item_qty (item_id, qty) VALUES (?, ?) ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)', [$itemId, $n]);
                }
            };
            $stockTake = function (int $itemId, int $n) use ($unstockedAll) {
                if ($n <= 0 || isset($unstockedAll[$itemId])) {
                    return;
                }
                $have = (int) DB::table('item_qty')->where('item_id', $itemId)->lockForUpdate()->value('qty');
                if ($have < $n) {
                    throw new RuntimeException('Not enough ' . (string) DB::table('items')->where('id', $itemId)->value('name') . ' in stock (' . $have . ' left).');
                }
                DB::table('item_qty')->where('item_id', $itemId)->decrement('qty', $n);
            };

            $left = 0;
            foreach ($lines as $l) {
                $nm = (string) DB::table('items')->where('id', $l->item_id)->value('name');
                if (in_array((int) $l->id, $remove, true)) {
                    if ($l->code) {
                        $dv = DB::table('devices')->where('code', $l->code)->lockForUpdate()->first(['status', 'customer_id']);
                        if (!$dv || $dv->status !== 'sold' || (int) $dv->customer_id !== (int) $s->customer_id) {
                            throw new RuntimeException(Barcodes::text($l->code) . ' cannot be taken off this invoice. It is no longer shown as sold to this customer (it may have moved on since).');
                        }
                        DB::table('devices')->where('code', $l->code)->update(['status' => 'in_stock', 'customer_id' => null]);
                        $hist[] = ['code' => $l->code, 'at' => $now, 'text' => 'Taken off invoice ' . $s->no . ' (invoice edited), back in stock', 'user_id' => $userId];
                    } else {
                        $stockBack((int) $l->item_id, (int) $l->qty);
                    }
                    DB::table('sale_lines')->where('id', $l->id)->delete();
                    $changes[] = 'removed ' . $nm . ' x' . $l->qty;
                    continue;
                }
                $left++;
                $update = [];
                $price = array_key_exists($l->id, $d['prices']) ? $d['prices'][$l->id] : (float) $l->price;
                if (abs($price - (float) $l->price) > 0.0001) {
                    $update['price'] = $price;
                    $changes[] = 'line ' . $l->id . ' price ' . $l->price . ' to ' . $price;
                }
                if (!$l->code) {
                    $q = isset($qtys[$l->id]) ? (int) $qtys[$l->id] : (int) $l->qty;
                    if ($q < 1) {
                        throw new RuntimeException($nm . ': quantity must be 1 or more (tick Remove to take the line off).');
                    }
                    if ($q !== (int) $l->qty) {
                        $q > $l->qty ? $stockTake((int) $l->item_id, $q - (int) $l->qty) : $stockBack((int) $l->item_id, (int) $l->qty - $q);
                        $update['qty'] = $q;
                        $changes[] = $nm . ' quantity ' . $l->qty . ' to ' . $q;
                    }
                    if (array_key_exists($l->id, $lser)) {
                        $ser = array_values(array_unique(array_filter(array_map(fn ($t) => mb_substr(trim((string) $t), 0, 255), (array) $lser[$l->id]), fn ($t) => $t !== '')));
                        if (count($ser) > $q) {
                            throw new RuntimeException($nm . ': ' . count($ser) . ' serial numbers given for a quantity of ' . $q . '.');
                        }
                        foreach ($ser as $t) {
                            if (self::serialSold((int) $l->item_id, $t, (int) $l->id)) {
                                throw new RuntimeException('Serial ' . $t . ' of ' . $nm . ' is already on another invoice.');
                            }
                        }
                        $new = $ser ? implode(', ', $ser) : null;
                        if ($new !== ($l->serials !== '' ? $l->serials : null)) {
                            $update['serials'] = $new;
                            $changes[] = $nm . ' serial numbers changed';
                        }
                    }
                }
                if ($update) {
                    DB::table('sale_lines')->where('id', $l->id)->update($update);
                }
            }

            // New lines
            if ($add) {
                $items = DB::table('items')->whereIn('id', array_column($add, 'item_id'))->get(['id', 'name', 'hsn', 'gst_percent'])->keyBy('id');
                $codes = array_values(array_filter(array_column($add, 'code')));
                $devs = $codes ? DB::table('devices')->whereIn('code', $codes)->lockForUpdate()->get(['code', 'status'])->keyBy('code') : collect();
                foreach ($add as $l) {
                    $it = $items[$l['item_id']];
                    if ($l['code']) {
                        $dv = $devs[$l['code']] ?? null;
                        if (!$dv || $dv->status !== 'in_stock') {
                            throw new RuntimeException(Barcodes::text($l['code']) . ' is ' . ($dv ? strtolower(Stock::STATUS[$dv->status][0] ?? $dv->status) . ', not in stock.' : 'not in the system.'));
                        }
                        if (DB::table('sale_lines')->where('sale_id', $id)->where('code', $l['code'])->exists()) {
                            throw new RuntimeException(Barcodes::text($l['code']) . ' is already on this invoice.');
                        }
                        DB::table('devices')->where('code', $l['code'])->update(['status' => 'sold', 'customer_id' => $customer->id]);
                        $hist[] = ['code' => $l['code'], 'at' => $now, 'text' => 'Sold to ' . $customer->name . ' · invoice ' . $s->no . ' (added by edit)', 'user_id' => $userId];
                    } else {
                        $ser = $l['serials'] ?? [];
                        if (count($ser) > $l['qty']) {
                            throw new RuntimeException($it->name . ': ' . count($ser) . ' serial numbers given for a quantity of ' . $l['qty'] . '.');
                        }
                        foreach ($ser as $t) {
                            if (self::serialSold((int) $l['item_id'], $t)) {
                                throw new RuntimeException('Serial ' . $t . ' of ' . $it->name . ' is already sold.');
                            }
                        }
                        $stockTake((int) $l['item_id'], (int) $l['qty']);
                    }
                    DB::table('sale_lines')->insert(['sale_id' => $id, 'item_id' => $l['item_id'], 'code' => $l['code'] ?: null, 'qty' => $l['qty'], 'price' => $l['price'],
                        'gst_percent' => $it->gst_percent, 'hsn' => $it->hsn, 'serials' => !empty($l['serials']) ? implode(', ', $l['serials']) : null]);
                    $left++;
                    $changes[] = 'added ' . $it->name . ' x' . $l['qty'];
                }
            }
            if ($left < 1) {
                throw new RuntimeException('An invoice needs at least one item. To cancel the whole invoice, use Delete.');
            }

            $calc = [];
            foreach (DB::table('sale_lines')->where('sale_id', $id)->get() as $l) {
                $calc[] = ['qty' => $l->qty, 'price' => (float) $l->price, 'gst' => (float) $l->gst_percent];
            }
            $t = Tax::totals($calc, $mode);
            if ((float) $s->paid > 0 && $t['total'] < (float) $s->paid - 0.004) {
                throw new RuntimeException('The new total (INR ' . Tax::money($t['total']) . ') is less than the INR ' . Tax::money($s->paid) . ' already received on this invoice. Remove a payment under Payments & Reminders first.');
            }
            DB::table('sales')->where('id', $id)->update([
                'customer_id' => $customer->id, 'type' => $d['type'], 'pay_mode' => $d['pay_mode'], 'remark' => $d['remark'],
                'tax_mode' => $mode, 'taxable' => $t['taxable'], 'cgst' => $t['cg'], 'sgst' => $t['sg'], 'igst' => $t['ig'], 'total' => $t['total'],
            ]);
            if ((int) $s->customer_id !== (int) $customer->id) {
                $codes = DB::table('sale_lines')->where('sale_id', $id)->whereNotNull('code')->pluck('code')->all();
                if ($codes) {
                    DB::table('devices')->whereIn('code', $codes)->update(['customer_id' => $customer->id]);
                    foreach ($codes as $c) {
                        $hist[] = ['code' => $c, 'at' => $now, 'text' => 'Invoice ' . $s->no . ' changed to ' . $customer->name, 'user_id' => $userId];
                    }
                }
                $changes[] = 'customer changed';
            }
            foreach (array_chunk($hist, 500) as $chunk) {
                DB::table('device_history')->insert($chunk);
            }
            if ($s->type !== $d['type']) {
                $changes[] = 'type ' . $s->type . ' to ' . $d['type'];
            }
            Audit::log('edit', 'sale invoice', $s->no, ($changes ? implode('; ', $changes) : 'details') . ' · total now ' . $t['total']);
        });
    }

    /* Delete the invoice and put its items back in stock. */
    public static function delete(int $id, ?int $userId): void
    {
        DB::transaction(function () use ($id, $userId) {
            $s = DB::table('sales as s')->join('customers as c', 'c.id', '=', 's.customer_id')->where('s.id', $id)->lockForUpdate()->first(['s.id', 's.no', 's.total', 'c.name']);
            if (!$s) {
                throw new RuntimeException('That invoice was not found.');
            }
            $lines = DB::table('sale_lines')->where('sale_id', $id)->get();
            $codes = $lines->pluck('code')->filter()->values()->all();
            if ($codes) {
                DB::table('devices')->whereIn('code', $codes)->lockForUpdate()->pluck('code');
            }
            if ($m = self::blocker($id, true)) {
                throw new RuntimeException($m);
            }
            if ($codes) {
                DB::table('devices')->whereIn('code', $codes)->update(['status' => 'in_stock', 'customer_id' => null]);
                $now = now();
                $rows = array_map(fn ($c) => ['code' => $c, 'at' => $now, 'text' => 'Sale cancelled · invoice ' . $s->no . ' deleted', 'user_id' => $userId], $codes);
                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::table('device_history')->insert($chunk);
                }
            }
            $unstocked = Stock::unstocked(array_column(array_filter($lines->all(), fn ($l) => !$l->code), 'item_id'));
            foreach ($lines as $l) {
                if (!$l->code && !isset($unstocked[(int) $l->item_id])) {
                    DB::statement('INSERT INTO item_qty (item_id, qty) VALUES (?, ?) ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)', [$l->item_id, $l->qty]);
                }
            }
            DcCopy::purge('sales', $id);
            DB::table('sales')->where('id', $id)->delete();   // the lines go with it
            Audit::log('delete', 'sale invoice', $s->no, 'Customer ' . $s->name . ' · total ' . $s->total . ' · ' . count($codes) . ' pieces back in stock');
        });
    }
}
