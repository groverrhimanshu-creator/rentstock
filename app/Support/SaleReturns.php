<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/* Sale return / credit note: sold items come back. Good pieces go to stock, damaged ones to repair. */
class SaleReturns
{
    /* What can be returned by a customer: barcoded pieces still sold to them, and quantity lines with something left. */
    public static function sold(int $customerId): array
    {
        $prefix = Barcodes::prefix();
        $mid = DB::table('sale_lines')->whereNotNull('code')->selectRaw('max(id) as mid')->groupBy('code');
        $pieces = DB::table('sale_lines as l')->joinSub($mid, 'm', 'm.mid', '=', 'l.id')->join('sales as s', 's.id', '=', 'l.sale_id')
            ->join('devices as d', 'd.code', '=', 'l.code')->join('items as i', 'i.id', '=', 'l.item_id')
            ->where('d.status', 'sold')->where('d.customer_id', $customerId)->orderBy('l.code')
            ->get(['l.id', 'l.code', 'l.price', 'd.config', 'i.name as model', 's.no as inv', 's.created_at'])
            ->map(fn ($x) => ['id' => (int) $x->id, 'bc' => $prefix . $x->code, 'model' => $x->model, 'config' => (string) $x->config, 'inv' => $x->inv, 'date' => substr((string) $x->created_at, 0, 10), 'price' => (float) $x->price])->all();
        $qty = DB::table('sale_lines as l')->join('sales as s', 's.id', '=', 'l.sale_id')->join('items as i', 'i.id', '=', 'l.item_id')
            ->where('s.customer_id', $customerId)->whereNull('l.code')->whereRaw('l.qty > l.qty_returned')->orderBy('l.id')
            ->get(['l.id', 'l.qty', 'l.qty_returned', 'l.price', 'i.name as model', 's.no as inv', 's.created_at'])
            ->map(fn ($x) => ['id' => (int) $x->id, 'model' => $x->model, 'left' => (int) $x->qty - (int) $x->qty_returned, 'inv' => $x->inv, 'date' => substr((string) $x->created_at, 0, 10), 'price' => (float) $x->price])->all();
        return ['pieces' => $pieces, 'qty' => $qty];
    }

    /* $d: customer_id, reason, notes, items => [['line' => sale_line id, 'qty' => int, 'cond' => Good|Damaged]] */
    public static function create(array $d, ?int $userId): int
    {
        return DB::transaction(function () use ($d, $userId) {
            $c = DB::table('customers')->where('id', $d['customer_id'])->first(['id', 'name', 'state_code']);
            if (!$c) {
                throw new RuntimeException('Please choose a customer.');
            }
            $ids = array_column($d['items'], 'line');
            $lines = DB::table('sale_lines as l')->join('sales as s', 's.id', '=', 'l.sale_id')->whereIn('l.id', $ids)->where('s.customer_id', $c->id)->lockForUpdate()
                ->get(['l.id', 'l.item_id', 'l.code', 'l.qty', 'l.qty_returned', 'l.price', 'l.gst_percent', 'l.hsn', 's.type', 's.no as inv'])->keyBy('id');
            $codes = $lines->pluck('code')->filter()->all();
            $devs = $codes ? DB::table('devices')->whereIn('code', $codes)->lockForUpdate()->get(['code', 'status', 'customer_id'])->keyBy('code') : collect();
            $calc = [];
            $work = [];
            $type = 'Bill of supply';
            foreach ($d['items'] as $it) {
                $l = $lines[$it['line']] ?? null;
                if (!$l) {
                    throw new RuntimeException('One of the items was not sold to this customer.');
                }
                if ($l->code) {
                    $dv = $devs[$l->code] ?? null;
                    if (!$dv || $dv->status !== 'sold' || (int) $dv->customer_id !== (int) $c->id) {
                        throw new RuntimeException(Barcodes::text((int) $l->code) . ' is not sold to this customer.');
                    }
                    $qty = 1;
                } else {
                    $qty = (int) $it['qty'];
                    if ($qty < 1 || $qty > (int) $l->qty - (int) $l->qty_returned) {
                        throw new RuntimeException('You are returning more than was sold for ' . (string) DB::table('items')->where('id', $l->item_id)->value('name') . '.');
                    }
                }
                if ($l->type === 'GST') {
                    $type = 'GST';
                }
                $calc[] = ['qty' => $qty, 'price' => (float) $l->price, 'gst' => (float) $l->gst_percent];
                $work[] = [$l, $qty, $it['cond']];
            }
            $company = (string) DB::table('company_profile')->where('id', 1)->value('state_code');
            $mode = Tax::mode((string) $c->state_code, $type, $company);
            $t = Tax::totals($calc, $mode);
            $no = Numbers::creditNote();
            $now = now();
            $rid = DB::table('sale_returns')->insertGetId([
                'no' => $no, 'customer_id' => $c->id, 'reason' => mb_substr((string) $d['reason'], 0, 255), 'notes' => mb_substr((string) ($d['notes'] ?? ''), 0, 255),
                'tax_mode' => $mode, 'taxable' => $t['taxable'], 'cgst' => $t['cg'], 'sgst' => $t['sg'], 'igst' => $t['ig'], 'total' => $t['total'], 'user_id' => $userId, 'created_at' => $now,
            ]);
            foreach ($work as [$l, $qty, $cond]) {
                $hid = null;
                if ($l->code) {
                    DB::table('devices')->where('code', $l->code)->update(['status' => $cond === 'Damaged' ? 'repair' : 'in_stock', 'customer_id' => null]);
                    $hid = (int) DB::table('device_history')->insertGetId(['code' => $l->code, 'at' => $now, 'user_id' => $userId,
                        'text' => 'Sale return from ' . $c->name . ' · credit note ' . $no . ' (invoice ' . $l->inv . ')' . ($cond === 'Damaged' ? ' · damaged, sent to repair' : '')]);
                } else {
                    DB::table('sale_lines')->where('id', $l->id)->update(['qty_returned' => (int) $l->qty_returned + $qty]);
                    if ($cond !== 'Damaged') {
                        Rentals::giveQty((int) $l->item_id, $qty);
                    }
                }
                DB::table('sale_return_lines')->insert(['sale_return_id' => $rid, 'sale_line_id' => $l->id, 'item_id' => $l->item_id, 'code' => $l->code, 'qty' => $qty,
                    'price' => $l->price, 'gst_percent' => $l->gst_percent, 'hsn' => $l->hsn, 'cond' => $cond, 'hist_id' => $hid]);
            }
            Audit::created('sale return', 'sale_returns', (int) $rid);
            return $rid;
        });
    }

    public static function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $r = DB::table('sale_returns')->where('id', $id)->lockForUpdate()->first(['id', 'no', 'customer_id']);
            if (!$r) {
                throw new RuntimeException('That sale return was not found.');
            }
            $lines = DB::table('sale_return_lines')->where('sale_return_id', $id)->get();
            foreach ($lines as $l) {
                if ($l->code) {
                    $st = DB::table('devices')->where('code', $l->code)->lockForUpdate()->value('status');
                    $moved = !$l->hist_id || DB::table('device_history')->where('code', $l->code)->where('id', '>', $l->hist_id)->exists();
                    if (!in_array($st, ['in_stock', 'repair'], true) || $moved) {
                        throw new RuntimeException('Credit note ' . $r->no . ' cannot be deleted. ' . Barcodes::text((int) $l->code) . ' has been rented, sold, repaired or changed since it came back.');
                    }
                }
            }
            foreach ($lines as $l) {
                if ($l->code) {
                    DB::table('devices')->where('code', $l->code)->update(['status' => 'sold', 'customer_id' => $r->customer_id]);
                    DB::table('device_history')->insert(['code' => $l->code, 'at' => now(), 'text' => 'Sale return cancelled · credit note ' . $r->no . ' deleted, sold again', 'user_id' => auth()->id()]);
                } else {
                    if ($l->cond !== 'Damaged') {
                        Rentals::takeQty((int) $l->item_id, (int) $l->qty);
                    }
                    DB::table('sale_lines')->where('id', $l->sale_line_id)->update(['qty_returned' => DB::raw('greatest(0, qty_returned - ' . (int) $l->qty . ')')]);
                }
            }
            DB::table('sale_returns')->where('id', $id)->delete();
            Audit::log('delete', 'sale return', $r->no, 'Credit note deleted');
        });
    }
}
