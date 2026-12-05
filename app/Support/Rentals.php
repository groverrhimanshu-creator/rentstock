<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/* Rental challans and rental invoices: make, edit, delete. Every change to stock happens inside one database transaction. */
class Rentals
{
    /* Gives out the next number of a named counter. $first is used the first time. Safe when two people save at once. */
    public static function counter(string $name, int $first = 1): int
    {
        DB::statement('INSERT INTO counters (name, value) VALUES (?, LAST_INSERT_ID(?)) ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)', [$name, $first]);
        return (int) DB::selectOne('SELECT LAST_INSERT_ID() AS id')->id;
    }

    private static function companyState(): string
    {
        return (string) DB::table('company_profile')->where('id', 1)->value('state_code');
    }

    private static function addHistory(array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('device_history')->insert($chunk);
        }
    }

    /* Quantity items (no barcode): take from / give back to stock. Items that are not counted in stock are left alone. */
    public static function takeQty(int $itemId, int $qty): void
    {
        if ($qty <= 0 || isset(Stock::unstocked([$itemId])[$itemId])) {
            return;
        }
        $have = (float) DB::table('item_qty')->where('item_id', $itemId)->lockForUpdate()->value('qty');
        if ($have + 0.0001 < $qty) {
            throw new RuntimeException((string) DB::table('items')->where('id', $itemId)->value('name') . ': only ' . rtrim(rtrim(number_format($have, 2, '.', ''), '0'), '.') . ' in stock, ' . $qty . ' needed.');
        }
        DB::table('item_qty')->where('item_id', $itemId)->update(['qty' => DB::raw('qty - ' . (int) $qty)]);
    }

    public static function giveQty(int $itemId, int $qty): void
    {
        if ($qty <= 0 || isset(Stock::unstocked([$itemId])[$itemId])) {
            return;
        }
        DB::statement('INSERT INTO item_qty (item_id, qty) VALUES (?, ?) ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)', [$itemId, $qty]);
    }

    /* ---------------------------------------------------------------- challan */

    /*
     * $d: customer_id, type, pay_mode, remark, return_by ('Y-m-d' or null), lines => [['code' => int, 'rent' => float]]
     * The pieces must be in stock. They go on rent with the customer. Returns the new rental id.
     */
    public static function createChallan(array $d, ?int $userId): int
    {
        return DB::transaction(function () use ($d, $userId) {
            $customer = DB::table('customers')->where('id', $d['customer_id'])->first(['id', 'name']);
            if (!$customer) {
                throw new RuntimeException('Please choose a customer.');
            }
            $qlines = $d['qlines'] ?? [];
            if (!$d['lines'] && !$qlines) {
                throw new RuntimeException('Add at least one item.');
            }
            $codes = array_column($d['lines'], 'code');
            $devs = DB::table('devices')->whereIn('code', $codes)->lockForUpdate()->get(['code', 'item_id', 'status'])->keyBy('code');
            foreach ($d['lines'] as $l) {
                $dv = $devs[$l['code']] ?? null;
                if (!$dv) {
                    throw new RuntimeException('Barcode ' . Barcodes::text($l['code']) . ' is not in the system.');
                }
                if ($dv->status !== 'in_stock') {
                    throw new RuntimeException(Barcodes::text($l['code']) . ' is ' . strtolower(Stock::STATUS[$dv->status][0] ?? $dv->status) . ', not in stock.');
                }
            }
            $qitems = DB::table('items')->whereIn('id', array_column($qlines, 'item_id'))->where('tracked', 0)->get(['id', 'hsn', 'gst_percent'])->keyBy('id');
            foreach ($qlines as $q) {
                if (!isset($qitems[$q['item_id']])) {
                    throw new RuntimeException('One of the items without a barcode was not found.');
                }
            }
            $items = DB::table('items')->whereIn('id', $devs->pluck('item_id')->unique()->all())->get(['id', 'hsn', 'gst_percent'])->keyBy('id');

            $no = Numbers::challan();
            $now = now();
            $rid = DB::table('rentals')->insertGetId([
                'kind' => 'challan', 'no' => $no, 'customer_id' => $customer->id, 'type' => $d['type'], 'pay_mode' => $d['pay_mode'],
                'remark' => $d['remark'], 'return_by' => $d['return_by'] ?: null, 'user_id' => $userId, 'created_at' => $now,
            ]);
            $lines = [];
            $hist = [];
            foreach ($d['lines'] as $l) {
                $it = $items[$devs[$l['code']]->item_id];
                $lines[] = [
                    'rental_id' => $rid, 'code' => $l['code'], 'item_id' => $it->id, 'rent' => $l['rent'],
                    'gst_percent' => $it->gst_percent, 'hsn' => config('rentstock.rent_sac', '997315'), 'from_at' => $now,
                ];
                $hist[] = ['code' => $l['code'], 'at' => $now, 'text' => 'Rented to ' . $customer->name . ' · challan ' . $no, 'user_id' => $userId];
            }
            foreach ($qlines as $q) {
                Sales::checkSerials((int) $q['item_id'], (int) $q['qty'], $q['serials'] ?? []);
                self::takeQty((int) $q['item_id'], (int) $q['qty']);
                $lines[] = [
                    'rental_id' => $rid, 'code' => null, 'item_id' => $q['item_id'], 'qty' => (int) $q['qty'], 'rent' => $q['rent'], 'serials' => !empty($q['serials']) ? implode(', ', $q['serials']) : null,
                    'gst_percent' => $qitems[$q['item_id']]->gst_percent, 'hsn' => config('rentstock.rent_sac', '997315'), 'from_at' => $now,
                ];
            }
            foreach (array_chunk($lines, 500) as $chunk) {
                DB::table('rental_lines')->insert($chunk);
            }
            if ($codes) {
                DB::table('devices')->whereIn('code', $codes)->update([
                    'status' => 'rented', 'customer_id' => $customer->id, 'rented_at' => $now, 'return_by' => $d['return_by'] ?: null, 'rent_no' => $no,
                ]);
            }
            self::addHistory($hist);
            Audit::created('rental challan', 'rentals', (int) $rid);
            return $rid;
        });
    }

    /* Why a challan cannot be deleted, or null when it can. */
    public static function challanDeleteBlocker(int $id): ?string
    {
        $r = DB::table('rentals')->where('id', $id)->where('kind', 'challan')->first(['id', 'no', 'customer_id']);
        if (!$r) {
            return 'That challan was not found.';
        }
        if (DB::table('rental_lines')->where('rental_id', $id)->whereNotNull('returned_at')->exists()) {
            return 'Challan ' . $r->no . ' cannot be deleted. Some of its items have already come back or were replaced.';
        }
        if (DB::table('rental_lines')->where('rental_id', $id)->where('qty_back', '>', 0)->exists()) {
            return 'Challan ' . $r->no . ' cannot be deleted. Some of its items without a barcode have already come back.';
        }
        $out = DB::table('rental_lines as l')->join('devices as d', 'd.code', '=', 'l.code')->where('l.rental_id', $id)
            ->where(function ($w) use ($r) {
                $w->where('d.status', '!=', 'rented')->orWhere('d.customer_id', '!=', $r->customer_id)->orWhereNull('d.customer_id')->orWhere('d.rent_no', '!=', $r->no)->orWhereNull('d.rent_no');
            })->count();
        if ($out) {
            return 'Challan ' . $r->no . ' cannot be deleted. ' . $out . ' of its items are no longer on rent with this customer on this challan.';
        }
        $first = DB::table('rental_lines')->where('rental_id', $id)->min('from_at');
        $billed = DB::table('rentals')->where('kind', 'invoice')->where('customer_id', $r->customer_id)
            ->whereDate('period_to', '>=', substr((string) $first, 0, 10))->orderBy('id')->value('no');
        if ($billed) {
            return 'Challan ' . $r->no . ' cannot be deleted. Rental invoice ' . $billed . ' already bills this customer for a period after these items went out. Delete that invoice first.';
        }
        return null;
    }

    /* Deletes the challan and puts its pieces back in stock. */
    public static function deleteChallan(int $id, ?int $userId): void
    {
        DB::transaction(function () use ($id, $userId) {
            $r = DB::table('rentals as r')->join('customers as c', 'c.id', '=', 'r.customer_id')->where('r.id', $id)->where('r.kind', 'challan')->lockForUpdate()->first(['r.id', 'r.no', 'c.name']);
            if (!$r) {
                throw new RuntimeException('That challan was not found.');
            }
            $codes = DB::table('rental_lines')->where('rental_id', $id)->whereNotNull('code')->pluck('code')->all();
            if ($codes) {
                DB::table('devices')->whereIn('code', $codes)->lockForUpdate()->pluck('code');
            }
            if ($m = self::challanDeleteBlocker($id)) {
                throw new RuntimeException($m);
            }
            foreach (DB::table('rental_lines')->where('rental_id', $id)->whereNull('code')->get(['item_id', 'qty']) as $ql) {
                self::giveQty((int) $ql->item_id, (int) $ql->qty);   // items without a barcode go back into stock
            }
            if ($codes) {
                DB::table('devices')->whereIn('code', $codes)->update(['status' => 'in_stock', 'customer_id' => null, 'rented_at' => null, 'return_by' => null, 'rent_no' => null]);
                $now = now();
                self::addHistory(array_map(fn ($c) => ['code' => $c, 'at' => $now, 'text' => 'Rental cancelled · challan ' . $r->no . ' deleted', 'user_id' => $userId], $codes));
            }
            DcCopy::purge('rentals', $id);
            DB::table('rentals')->where('id', $id)->delete();   // the lines go with it
            Audit::log('delete', 'rental challan', $r->no, 'Customer ' . $r->name . ' · ' . count($codes) . ' pieces back in stock');
        });
    }

    /* Why one line of a challan cannot be taken off it, or null when it can. */
    public static function lineRemoveBlocker(object $r, object $l): ?string
    {
        if ($l->code === null) {
            // an item without a barcode can be taken off (and added again) while nothing of it has come back or been billed
            $nm = (string) DB::table('items')->where('id', $l->item_id)->value('name');
            if ((int) $l->qty_back > 0) {
                return $nm . ' has already come back (partly or fully), so it cannot be taken off. Use the Return screen.';
            }
            if (DB::table('rental_lines')->where('src_line_id', $l->id)->exists()) {
                return $nm . ' is already billed on an invoice. Delete that invoice first.';
            }
            return null;
        }
        $bc = Barcodes::text((int) $l->code);
        if ($l->returned_at !== null || $l->open_replacement_id !== null || $l->close_replacement_id !== null) {
            return $bc . ' has already come back or was part of a replacement, so it cannot be taken off this challan.';
        }
        $d = DB::table('devices')->where('code', $l->code)->first(['status', 'customer_id', 'rent_no']);
        if (!$d || $d->status !== 'rented' || (int) $d->customer_id !== (int) $r->customer_id || $d->rent_no !== $r->no) {
            return $bc . ' is no longer on rent with this customer on this challan.';
        }
        $billed = DB::table('rentals')->where('kind', 'invoice')->where('customer_id', $r->customer_id)->whereDate('period_to', '>=', substr((string) $l->from_at, 0, 10))->orderBy('id')->value('no');
        if ($billed) {
            return $bc . ' cannot be taken off. Rental invoice ' . $billed . ' already bills this customer for a period after it went out. Delete that invoice first.';
        }
        return null;
    }

    /*
     * Edit: type, payment mode, remark, expected return date and the rent of each line. $d['rents'] is [line id => rent].
     * Optional: $d['remove'] = [line id, ...] takes pieces off the challan (they go back into stock),
     *           $d['add'] = [['code' => int, 'rent' => float], ...] puts pieces from stock on the challan (they go out now, on the challan's customer).
     */
    public static function updateChallan(int $id, array $d, ?int $userId): void
    {
        DB::transaction(function () use ($id, $d, $userId) {
            $r = DB::table('rentals')->where('id', $id)->where('kind', 'challan')->lockForUpdate()->first();
            if (!$r) {
                throw new RuntimeException('That challan was not found.');
            }
            $changes = [];
            $now = now();
            $customer = (string) DB::table('customers')->where('id', $r->customer_id)->value('name');

            // Take pieces off the challan.
            $remove = array_values(array_unique(array_map('intval', $d['remove'] ?? [])));
            if ($remove) {
                $lines = DB::table('rental_lines')->where('rental_id', $id)->whereIn('id', $remove)->lockForUpdate()->get();
                DB::table('devices')->whereIn('code', $lines->pluck('code')->all())->lockForUpdate()->pluck('code');
                foreach ($lines as $l) {
                    if ($m = self::lineRemoveBlocker($r, $l)) {
                        throw new RuntimeException($m);
                    }
                }
                foreach ($lines as $l) {
                    if ($l->code === null) {
                        self::giveQty((int) $l->item_id, (int) $l->qty);
                        DB::table('rental_lines')->where('id', $l->id)->delete();
                        unset($d['rents'][$l->id]);
                        $changes[] = 'removed ' . (string) DB::table('items')->where('id', $l->item_id)->value('name') . ' x' . $l->qty . ' (no barcode)';
                        continue;
                    }
                    DB::table('rental_lines')->where('id', $l->id)->delete();
                    DB::table('devices')->where('code', $l->code)->update(['status' => 'in_stock', 'customer_id' => null, 'rented_at' => null, 'return_by' => null, 'rent_no' => null]);
                    self::addHistory([['code' => $l->code, 'at' => $now, 'text' => 'Taken off challan ' . $r->no . ' (edited), back in stock', 'user_id' => $userId]]);
                    unset($d['rents'][$l->id]);
                    $changes[] = 'removed ' . Barcodes::text((int) $l->code);
                }
            }

            // Put pieces from stock on the challan.
            $add = $d['add'] ?? [];
            if ($add) {
                $codes = array_column($add, 'code');
                if (count($codes) !== count(array_unique($codes))) {
                    throw new RuntimeException('The same barcode is added twice.');
                }
                $devs = DB::table('devices')->whereIn('code', $codes)->lockForUpdate()->get(['code', 'item_id', 'status'])->keyBy('code');
                $items = DB::table('items')->whereIn('id', $devs->pluck('item_id')->unique()->all())->get(['id', 'gst_percent'])->keyBy('id');
                foreach ($add as $a) {
                    $dv = $devs[$a['code']] ?? null;
                    if (!$dv) {
                        throw new RuntimeException('Barcode ' . Barcodes::text($a['code']) . ' is not in the system.');
                    }
                    if ($dv->status !== 'in_stock') {
                        throw new RuntimeException(Barcodes::text($a['code']) . ' is ' . strtolower(Stock::STATUS[$dv->status][0] ?? $dv->status) . ', not in stock.');
                    }
                    DB::table('rental_lines')->insert([
                        'rental_id' => $id, 'code' => $a['code'], 'item_id' => $dv->item_id, 'rent' => $a['rent'],
                        'gst_percent' => $items[$dv->item_id]->gst_percent, 'hsn' => config('rentstock.rent_sac', '997315'), 'from_at' => $now,
                    ]);
                    DB::table('devices')->where('code', $a['code'])->update(['status' => 'rented', 'customer_id' => $r->customer_id, 'rented_at' => $now, 'return_by' => $d['return_by'] ?: null, 'rent_no' => $r->no]);
                    self::addHistory([['code' => $a['code'], 'at' => $now, 'text' => 'Rented to ' . $customer . ' · challan ' . $r->no . ' (added when the challan was edited)', 'user_id' => $userId]]);
                    $changes[] = 'added ' . Barcodes::text((int) $a['code']);
                }
            }
            // Items without a barcode put on the challan (they leave the quantity stock now).
            $qadd = $d['qadd'] ?? [];
            if ($qadd) {
                $qitems = DB::table('items')->whereIn('id', array_column($qadd, 'item_id'))->where('tracked', 0)->get(['id', 'name', 'gst_percent'])->keyBy('id');
                foreach ($qadd as $q) {
                    $it = $qitems[$q['item_id']] ?? null;
                    if (!$it) {
                        throw new RuntimeException('One of the items without a barcode was not found.');
                    }
                    Sales::checkSerials((int) $q['item_id'], (int) $q['qty'], $q['serials'] ?? []);
                    self::takeQty((int) $q['item_id'], (int) $q['qty']);
                    DB::table('rental_lines')->insert([
                        'rental_id' => $id, 'code' => null, 'item_id' => $q['item_id'], 'qty' => (int) $q['qty'], 'rent' => $q['rent'], 'serials' => !empty($q['serials']) ? implode(', ', $q['serials']) : null,
                        'gst_percent' => $it->gst_percent, 'hsn' => config('rentstock.rent_sac', '997315'), 'from_at' => $now,
                    ]);
                    $changes[] = 'added ' . $it->name . ' x' . $q['qty'] . ' (no barcode)';
                }
            }
            if (!DB::table('rental_lines')->where('rental_id', $id)->exists()) {
                throw new RuntimeException('A challan needs at least one item. To cancel the whole challan, delete it instead.');
            }
            foreach (DB::table('rental_lines')->where('rental_id', $id)->get(['id', 'rent']) as $l) {
                if (array_key_exists($l->id, $d['rents']) && abs($d['rents'][$l->id] - (float) $l->rent) > 0.0001) {
                    DB::table('rental_lines')->where('id', $l->id)->update(['rent' => $d['rents'][$l->id]]);
                    $changes[] = 'line ' . $l->id . ' rent ' . $l->rent . ' to ' . $d['rents'][$l->id];
                }
            }
            DB::table('rentals')->where('id', $id)->update(['type' => $d['type'], 'pay_mode' => $d['pay_mode'], 'remark' => $d['remark'], 'return_by' => $d['return_by'] ?: null]);
            if (($r->return_by ?: null) !== ($d['return_by'] ?: null)) {
                // pieces still out on this challan follow the new expected return date
                $codes = DB::table('rental_lines')->where('rental_id', $id)->whereNull('returned_at')->whereNotNull('code')->pluck('code')->all();
                if ($codes) {
                    DB::table('devices')->whereIn('code', $codes)->where('rent_no', $r->no)->update(['return_by' => $d['return_by'] ?: null]);
                }
                $changes[] = 'return date ' . ($r->return_by ?: 'none') . ' to ' . ($d['return_by'] ?: 'none');
            }
            if ($r->type !== $d['type']) {
                $changes[] = 'type ' . $r->type . ' to ' . $d['type'];
            }
            Audit::log('edit', 'rental challan', $r->no, $changes ? implode('; ', $changes) : 'details');
        });
    }

    /* ---------------------------------------------------------------- rental invoice */

    /*
     * What to bill a customer for a period: one row per piece that was out at least one day (see RentMath::billLines for $full).
     * Each row: code, bc, item_id, name, cat, days, P, rate, price.
     */
    public static function billLines(int $customerId, string $from, string $to, bool $full = true, bool $includeReturned = true): array
    {
        $segs = DB::table('rental_lines as l')->join('rentals as r', 'r.id', '=', 'l.rental_id')
            ->where('r.kind', 'challan')->where('r.customer_id', $customerId)
            ->orderBy('r.id')->orderBy('l.id')->get(['l.code', 'l.item_id', 'l.rent', 'l.from_at', 'l.returned_at', 'l.open_replacement_id'])
            ->map(fn ($x) => ['code' => (int) $x->code, 'item_id' => (int) $x->item_id, 'rate' => (float) $x->rent, 'from' => (string) $x->from_at, 'returned' => $x->returned_at, 'repl' => $x->open_replacement_id !== null])->all();
        // Pieces that come to ₹0 (rent not set, or nothing to charge) are not listed on the invoice.
        $rows = array_values(array_filter(RentMath::billLines($segs, $from, $to, $full), fn ($x) => (float) $x['price'] > 0));
        if (!$rows) {
            return [];
        }
        $items = DB::table('items as i')->leftJoin('categories as c', 'c.id', '=', 'i.category_id')
            ->whereIn('i.id', array_unique(array_column($rows, 'item_id')))->get(['i.id', 'i.name', 'c.name as cat'])->keyBy('id');
        $prefix = Barcodes::prefix();
        $lastRet = [];   // the day a piece last came back, when it is no longer with the customer
        foreach ($segs as $sg) {
            $lastRet[$sg['code']] = $sg['returned'] ? substr((string) $sg['returned'], 0, 10) : null;
        }
        foreach ($rows as &$x) {
            $x['returned'] = $lastRet[$x['code']] ?? null;
            $x['_keep'] = $includeReturned || $x['returned'] === null;
            $it = $items[$x['item_id']];
            $x['bc'] = $prefix . $x['code'];
            $x['name'] = $it->name;
            $x['cat'] = (string) ($it->cat ?? '');
        }
        unset($x);
        $rows = array_values(array_filter($rows, fn ($x) => $x['_keep']));
        foreach ($rows as &$y) {
            unset($y['_keep']);
        }
        unset($y);
        return $rows;
    }

    /*
     * Items without a barcode (by quantity) that are out on rent, for a billing period. One row per challan line:
     * ['qline', 'item_id', 'name', 'cat', 'qty' (units billed), 'days' (average days out per unit), 'P', 'rate' (per unit per month), 'price' (each, for the period), 'returned' (units back)].
     * Same rules as RentMath::billLines: months = period / 30.44 days (at least 1); $full charges from the first day of the period.
     * $includeReturned = false: units that came back are left out (only what is still with the customer is billed).
     */
    public static function qtyBill(int $customerId, string $from, string $to, bool $full = true, bool $includeReturned = true): array
    {
        $f = RentMath::dayNo($from);
        $t = RentMath::dayNo($to);
        if ($t < $f) {
            return [];
        }
        $P = $t - $f + 1;
        $months = max(1, (int) round($P / 30.4375));
        $lines = DB::table('rental_lines as l')->join('rentals as r', 'r.id', '=', 'l.rental_id')->join('items as i', 'i.id', '=', 'l.item_id')->leftJoin('categories as ct', 'ct.id', '=', 'i.category_id')
            ->where('r.kind', 'challan')->where('r.customer_id', $customerId)->where('l.line_kind', 'rent')->whereNull('l.code')
            ->orderBy('l.id')->get(['l.id', 'l.item_id', 'l.qty', 'l.qty_back', 'l.rent', 'l.from_at', 'i.name', 'ct.name as cat']);
        $rets = DB::table('rental_qty_returns')->whereIn('rental_line_id', $lines->pluck('id')->all() ?: [0])->orderBy('id')->get(['rental_line_id', 'qty', 'created_at'])->groupBy('rental_line_id');
        $out = [];
        foreach ($lines as $l) {
            $segStart = RentMath::dayNo((string) $l->from_at);
            if ($segStart > $t) {
                continue;
            }
            $start = $full ? $f : max($segStart, $f);
            $unitDays = 0;
            $units = 0;
            $back = 0;
            foreach ($rets[$l->id] ?? [] as $rt) {
                $back += (int) $rt->qty;
                if ($includeReturned) {
                    $end = min(RentMath::dayNo((string) $rt->created_at) + 1, $t + 1);
                    $unitDays += max(0, $end - $start) * (int) $rt->qty;
                    $units += (int) $rt->qty;
                }
            }
            $left = max(0, (int) $l->qty - $back);
            $unitDays += max(0, $t + 1 - $start) * $left;
            $units += $left;
            if ($units <= 0 || $unitDays <= 0) {
                continue;
            }
            $rate = (float) $l->rent;
            $price = Tax::r2($rate * $months * ($unitDays / $units) / $P);
            if ($price <= 0) {
                continue;
            }
            $out[] = ['qline' => (int) $l->id, 'item_id' => (int) $l->item_id, 'name' => $l->name, 'cat' => (string) ($l->cat ?? ''), 'qty' => $units, 'days' => (int) round($unitDays / $units),
                'P' => $P, 'rate' => $rate, 'price' => $price, 'returned' => $back];
        }
        return $out;
    }

    /* The first rental invoice that already bills one of $codes for dates inside the period, or null. */
    public static function overlapping(int $customerId, array $codes, string $from, string $to): ?string
    {
        if (!$codes) {
            return null;
        }
        return DB::table('rentals as r')->join('rental_lines as l', 'l.rental_id', '=', 'r.id')
            ->where('r.kind', 'invoice')->where('l.line_kind', 'rent')->where('r.customer_id', $customerId)->whereIn('l.code', $codes)
            ->whereDate('r.period_from', '<=', $to)->whereDate('r.period_to', '>=', $from)->orderBy('r.id')->value('r.no');
    }

    /*
     * $d: customer_id, type, pay_mode, remark, period_from, period_to ('Y-m-d'), full (bool), prices => [code => amount],
     *     sale_lines => [['code' => int|null, 'item_id' => int, 'qty' => int, 'price' => float]]   (items sold on the same invoice)
     * The days and rent are worked out again here. Only the pieces named in prices are billed, at the amount given.
     * Sold items leave stock exactly as in a normal sale.
     */
    public static function createInvoice(array $d, ?int $userId): int
    {
        return DB::transaction(function () use ($d, $userId) {
            $customer = DB::table('customers')->where('id', $d['customer_id'])->lockForUpdate()->first(['id', 'name', 'state_code']);
            if (!$customer) {
                throw new RuntimeException('Please choose a customer.');
            }
            $rows = array_values(array_filter(self::billLines($customer->id, $d['period_from'], $d['period_to'], !empty($d['full'])), fn ($x) => isset($d['prices'][$x['code']])));
            $qprices = $d['qprices'] ?? [];
            $qrows = $qprices ? array_values(array_filter(self::qtyBill($customer->id, $d['period_from'], $d['period_to'], !empty($d['full']), !empty($d['incl'])), fn ($x) => isset($qprices[$x['qline']]))) : [];
            if (!$rows && !$qrows) {
                throw new RuntimeException('Nothing to bill. No items were on rent with this customer in that period.');
            }
            if ($rows && ($no = self::overlapping($customer->id, array_column($rows, 'code'), $d['period_from'], $d['period_to']))) {
                throw new RuntimeException('Rental invoice ' . $no . ' already bills this customer for some of these items in these dates. Remove those items from the list, or ask the Admin to delete that invoice first.');
            }
            if ($qrows) {
                $dup = DB::table('rentals as r')->join('rental_lines as l', 'l.rental_id', '=', 'r.id')->where('r.kind', 'invoice')->where('r.customer_id', $customer->id)
                    ->whereIn('l.src_line_id', array_column($qrows, 'qline'))->whereDate('r.period_from', '<=', $d['period_to'])->whereDate('r.period_to', '>=', $d['period_from'])->orderBy('r.id')->value('r.no');
                if ($dup) {
                    throw new RuntimeException('Rental invoice ' . $dup . ' already bills this customer for some of the items without a barcode in these dates. Remove them from the list, or ask the Admin to delete that invoice first.');
                }
            }
            $sale = $d['sale_lines'] ?? [];
            if ($sale) {
                Sales::checkLines($sale);
            }
            $mode = Tax::mode((string) $customer->state_code, $d['type'], self::companyState());
            $ids = array_unique(array_merge(array_column($rows, 'item_id'), array_column($qrows, 'item_id'), array_column($sale, 'item_id')));
            $items = DB::table('items')->whereIn('id', $ids)->get(['id', 'hsn', 'gst_percent'])->keyBy('id');
            $calc = [];
            foreach ($rows as $x) {
                $calc[] = ['qty' => 1, 'price' => $d['prices'][$x['code']], 'gst' => (float) $items[$x['item_id']]->gst_percent];
            }
            foreach ($qrows as $x) {
                $calc[] = ['qty' => $x['qty'], 'price' => $qprices[$x['qline']], 'gst' => (float) $items[$x['item_id']]->gst_percent];
            }
            foreach ($sale as $l) {
                $calc[] = ['qty' => $l['qty'], 'price' => $l['price'], 'gst' => (float) $items[$l['item_id']]->gst_percent];
            }
            $t = Tax::totals($calc, $mode);

            $no = Sales::nextNo();
            $rid = DB::table('rentals')->insertGetId([
                'kind' => 'invoice', 'no' => $no, 'customer_id' => $customer->id, 'type' => $d['type'], 'pay_mode' => $d['pay_mode'], 'remark' => $d['remark'],
                'period_from' => $d['period_from'], 'period_to' => $d['period_to'], 'tax_mode' => $mode,
                'taxable' => $t['taxable'], 'cgst' => $t['cg'], 'sgst' => $t['sg'], 'igst' => $t['ig'], 'total' => $t['total'],
                'user_id' => $userId, 'created_at' => now(),
            ]);
            $lines = [];
            foreach ($rows as $x) {
                $it = $items[$x['item_id']];
                $lines[] = [
                    'rental_id' => $rid, 'line_kind' => 'rent', 'qty' => 1, 'code' => $x['code'], 'item_id' => $x['item_id'], 'rent' => $x['rate'], 'price' => $d['prices'][$x['code']],
                    'days' => $x['days'], 'period_days' => $x['P'], 'gst_percent' => $it->gst_percent, 'hsn' => config('rentstock.rent_sac', '997315'),
                ];
            }
            foreach ($qrows as $x) {
                $it = $items[$x['item_id']];
                $lines[] = [
                    'rental_id' => $rid, 'line_kind' => 'rent', 'qty' => $x['qty'], 'code' => null, 'item_id' => $x['item_id'], 'rent' => $x['rate'], 'price' => $qprices[$x['qline']],
                    'days' => $x['days'], 'period_days' => $x['P'], 'gst_percent' => $it->gst_percent, 'hsn' => config('rentstock.rent_sac', '997315'), 'src_line_id' => $x['qline'],
                ];
            }
            foreach ($sale as $l) {
                $it = $items[$l['item_id']];
                $lines[] = [
                    'rental_id' => $rid, 'line_kind' => 'sale', 'qty' => $l['qty'], 'code' => $l['code'] ?: null, 'item_id' => $l['item_id'], 'rent' => 0, 'price' => $l['price'],
                    'days' => null, 'period_days' => null, 'gst_percent' => $it->gst_percent, 'hsn' => $it->hsn,
                ];
            }
            foreach (array_chunk($lines, 500) as $chunk) {
                DB::table('rental_lines')->insert($chunk);
            }
            if ($sale) {
                Sales::takeLines($sale, $customer, $no, $userId);
            }
            Audit::created('rental invoice', 'rentals', (int) $rid);
            return $rid;
        });
    }

    /* Why a rental invoice cannot be edited or deleted, or null when it can. */
    public static function invoiceBlocker(int $id, bool $forDelete): ?string
    {
        $r = DB::table('rentals')->where('id', $id)->where('kind', 'invoice')->first(['id', 'no', 'paid', 'customer_id']);
        if (!$r) {
            return 'That invoice was not found.';
        }
        if ((float) $r->paid > 0) {
            return 'This invoice cannot be ' . ($forDelete ? 'deleted' : 'edited') . '. A payment of INR ' . Tax::money($r->paid) . ' is already recorded against it.';
        }
        if ($forDelete) {
            $moved = DB::table('rental_lines as l')->join('devices as d', 'd.code', '=', 'l.code')->where('l.rental_id', $id)->where('l.line_kind', 'sale')
                ->where(function ($w) use ($r) {
                    $w->where('d.status', '!=', 'sold')->orWhere('d.customer_id', '!=', $r->customer_id);
                })->count();
            if ($moved) {
                return 'This invoice cannot be deleted. ' . $moved . ' of its sold items are no longer shown as sold to this customer (they may have moved on since).';
            }
        }
        return null;
    }

    /* Edit: type, payment mode, remark and the amount of each line. $d['prices'] is [line id => amount]. */
    public static function updateInvoice(int $id, array $d, ?int $userId): void
    {
        DB::transaction(function () use ($id, $d) {
            $r = DB::table('rentals as r')->join('customers as c', 'c.id', '=', 'r.customer_id')->where('r.id', $id)->where('r.kind', 'invoice')->lockForUpdate()->first(['r.*', 'c.state_code']);
            if (!$r) {
                throw new RuntimeException('That invoice was not found.');
            }
            if ($m = self::invoiceBlocker($id, false)) {
                throw new RuntimeException($m);
            }
            $mode = Tax::mode((string) $r->state_code, $d['type'], self::companyState());
            $calc = [];
            $changes = [];
            foreach (DB::table('rental_lines')->where('rental_id', $id)->get() as $l) {
                $price = array_key_exists($l->id, $d['prices']) ? $d['prices'][$l->id] : (float) $l->price;
                if (abs($price - (float) $l->price) > 0.0001) {
                    DB::table('rental_lines')->where('id', $l->id)->update(['price' => $price]);
                    $changes[] = 'line ' . $l->id . ' amount ' . $l->price . ' to ' . $price;
                }
                $calc[] = ['qty' => (int) $l->qty, 'price' => $price, 'gst' => (float) $l->gst_percent];
            }
            $t = Tax::totals($calc, $mode);
            DB::table('rentals')->where('id', $id)->update([
                'type' => $d['type'], 'pay_mode' => $d['pay_mode'], 'remark' => $d['remark'], 'tax_mode' => $mode,
                'taxable' => $t['taxable'], 'cgst' => $t['cg'], 'sgst' => $t['sg'], 'igst' => $t['ig'], 'total' => $t['total'],
            ]);
            if ($r->type !== $d['type']) {
                $changes[] = 'type ' . $r->type . ' to ' . $d['type'];
            }
            Audit::log('edit', 'rental invoice', $r->no, ($changes ? implode('; ', $changes) : 'details') . ' · total now ' . $t['total']);
        });
    }

    /* Deletes a rental invoice. Rent lines do not touch stock. Items that were sold on it go back into stock. */
    public static function deleteInvoice(int $id, ?int $userId = null): void
    {
        DB::transaction(function () use ($id, $userId) {
            $r = DB::table('rentals as r')->join('customers as c', 'c.id', '=', 'r.customer_id')->where('r.id', $id)->where('r.kind', 'invoice')->lockForUpdate()->first(['r.id', 'r.no', 'r.total', 'c.name']);
            if (!$r) {
                throw new RuntimeException('That invoice was not found.');
            }
            $sold = DB::table('rental_lines')->where('rental_id', $id)->where('line_kind', 'sale')->get();
            $codes = $sold->pluck('code')->filter()->values()->all();
            if ($codes) {
                DB::table('devices')->whereIn('code', $codes)->lockForUpdate()->pluck('code');
            }
            if ($m = self::invoiceBlocker($id, true)) {
                throw new RuntimeException($m);
            }
            if ($codes) {
                DB::table('devices')->whereIn('code', $codes)->update(['status' => 'in_stock', 'customer_id' => null]);
                $now = now();
                self::addHistory(array_map(fn ($c) => ['code' => $c, 'at' => $now, 'text' => 'Sale cancelled · invoice ' . $r->no . ' deleted', 'user_id' => $userId], $codes));
            }
            $unstocked = Stock::unstocked(array_column(array_filter($sold->all(), fn ($l) => !$l->code), 'item_id'));
            foreach ($sold as $l) {
                if (!$l->code && !isset($unstocked[(int) $l->item_id])) {
                    DB::statement('INSERT INTO item_qty (item_id, qty) VALUES (?, ?) ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)', [$l->item_id, $l->qty]);
                }
            }
            DcCopy::purge('rentals', $id);
            DB::table('rentals')->where('id', $id)->delete();   // the lines go with it
            Audit::log('delete', 'rental invoice', $r->no, 'Customer ' . $r->name . ' · total ' . $r->total . ($sold->count() ? ' · ' . $sold->count() . ' sold lines back in stock' : ''));
        });
    }
}
