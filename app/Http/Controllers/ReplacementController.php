<?php

namespace App\Http\Controllers;

use App\Support\Barcodes;
use App\Support\Moves;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/* Replacement: a faulty item comes back and a working one goes out in its place. */
class ReplacementController extends Controller
{
    public function index(Request $request)
    {
        $n = \App\Support\Pager::size($request->query('n'));
        $q = trim((string) $request->query('q', ''));
        $prefix = Barcodes::prefix();
        $query = DB::table('replacements as r')->join('customers as c', 'c.id', '=', 'r.customer_id')
            ->select('r.id', 'r.created_at', 'r.kind', 'r.old_code', 'r.new_code', 'r.cn', 'r.fault', 'r.reason', 'r.dc_file', 'c.name as customer');
        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($w) use ($like, $prefix) {
                $w->where('c.name', 'like', $like)->orWhereRaw('concat(?, r.old_code) like ?', [$prefix, $like])->orWhereRaw('concat(?, r.new_code) like ?', [$prefix, $like])
                    ->orWhere('r.kind', 'like', $like)->orWhere('r.cn', 'like', $like)->orWhere('r.reason', 'like', $like)->orWhere('r.fault', 'like', $like);
            });
        }
        $rows = $query->orderByDesc('r.id')->paginate($n)->withQueryString();
        return view('replacement.index', compact('rows', 'q', 'n', 'prefix'));
    }

    public function show(int $id)
    {
        $r = DB::table('replacements as r')->join('customers as c', 'c.id', '=', 'r.customer_id')->where('r.id', $id)
            ->first(['r.*', 'c.name as cname', 'c.address', 'c.city', 'c.state', 'c.state_code', 'c.gstin', 'c.phone']);
        abort_unless($r, 404);
        $dev = fn ($code) => DB::table('devices as d')->join('items as i', 'i.id', '=', 'd.item_id')->leftJoin('categories as ct', 'ct.id', '=', 'i.category_id')
            ->where('d.code', $code)->first(['d.code', 'd.config', 'd.brand_tag', 'd.status', 'i.name as model', 'ct.name as cat']);
        $old = $dev($r->old_code);
        $new = $dev($r->new_code);
        $company = DB::table('company_profile')->where('id', 1)->first();
        $user = $r->user_id ? (string) DB::table('users')->where('id', $r->user_id)->value('name') : '';
        return view('replacement.show', ['r' => $r, 'old' => $old, 'new' => $new, 'company' => $company, 'prefix' => Barcodes::prefix(), 'user' => $user]);
    }

    public function edit(int $id)
    {
        $r = DB::table('replacements as r')->join('customers as c', 'c.id', '=', 'r.customer_id')->where('r.id', $id)->first(['r.*', 'c.name as cname']);
        abort_unless($r, 404);
        return view('replacement.edit', ['r' => $r, 'faults' => Moves::FAULTS, 'prefix' => Barcodes::prefix()]);
    }

    /* Only the reason and the Damaged/Faulty condition can be corrected here. The items themselves are fixed: delete the replacement and make a new one to change them. */
    public function update(Request $request, int $id)
    {
        $r = DB::table('replacements')->where('id', $id)->first();
        abort_unless($r, 404);
        $reason = mb_substr(trim((string) $request->input('reason', '')), 0, 255);
        if ($reason === '') {
            return back()->withInput()->withErrors(['form' => 'Please enter the reason.']);
        }
        $upd = ['reason' => $reason];
        if ($r->kind !== Moves::KIND_UPGRADE) {
            $fault = (string) $request->input('fault', '');
            if (!in_array($fault, Moves::FAULTS, true)) {
                return back()->withInput()->withErrors(['form' => 'Please choose Damaged or Faulty.']);
            }
            $upd['fault'] = $fault;
        }
        DB::table('replacements')->where('id', $id)->update($upd);
        \App\Support\Audit::log('update', 'replacement', (string) $id, 'Replacement edited · ' . $reason);
        return redirect()->route('replacement.show', $id)->with('ok', 'Replacement updated.');
    }

    public function create()
    {
        return view('replacement.form', [
            'customers' => DB::table('customers')->orderBy('name')->get(['id', 'name']),
            'kinds' => [Moves::KIND_RENTAL, Moves::KIND_SALE, Moves::KIND_UPGRADE],
            'prefix' => Barcodes::prefix(),
            'dataUrl' => route('replacement.data'),
            'stockUrl' => route('sale.stock'),
        ]);
    }

    /*
     * JSON for the form. kind and customer_id give the items that can come back (faulty list).
     * old (a barcode number) gives the replacement choices: same model first, then the same category. Nothing outside that category is offered.
     */
    public function data(Request $request)
    {
        $prefix = Barcodes::prefix();
        $sold = $request->query('kind') === Moves::KIND_SALE;
        $cid = (int) $request->query('customer_id');
        $out = ['olds' => [], 'info' => null, 'same' => [], 'cat' => [], 'catTotal' => 0];
        if ($cid) {
            $out['olds'] = DB::table('devices as d')->join('items as i', 'i.id', '=', 'd.item_id')->where('d.customer_id', $cid)->where('d.status', $sold ? 'sold' : 'rented')
                ->orderBy('d.code')->limit(5000)->get(['d.code', 'i.name as model'])
                ->map(fn ($r) => ['code' => (int) $r->code, 'label' => $prefix . $r->code . ' · ' . $r->model])->all();
        }
        $old = (int) $request->query('old');
        if ($cid && $old) {
            $od = DB::table('devices as d')->join('items as i', 'i.id', '=', 'd.item_id')->leftJoin('categories as c', 'c.id', '=', 'i.category_id')
                ->where('d.code', $old)->where('d.customer_id', $cid)->where('d.status', $sold ? 'sold' : 'rented')->first(['d.item_id', 'i.name', 'i.category_id', 'c.name as cat']);
            if ($od) {
                $out['info'] = ['model' => $od->name, 'cat' => (string) ($od->cat ?? ''), 'category_id' => (int) ($od->category_id ?? 0)];
                $shape = fn ($r) => ['code' => (int) $r->code, 'label' => $prefix . $r->code . ' · ' . $r->model . ' · ' . $r->config];
                $base = DB::table('devices as d')->join('items as i', 'i.id', '=', 'd.item_id')->where('d.status', 'in_stock')->orderBy('d.code');
                $out['same'] = (clone $base)->where('d.item_id', $od->item_id)->limit(3000)->get(['d.code', 'd.config', 'i.name as model'])->map($shape)->all();
                if ($od->category_id) {
                    $cq = (clone $base)->where('d.item_id', '!=', $od->item_id)->where('i.category_id', $od->category_id);
                    $out['catTotal'] = (clone $cq)->count();
                    $out['cat'] = $cq->limit(3000)->get(['d.code', 'd.config', 'i.name as model'])->map($shape)->all();
                }
            }
        }
        return response()->json($out);
    }

    public function store(Request $request)
    {
        $fail = fn (string $m) => back()->withInput()->withErrors(['form' => $m]);
        if (\App\Support\DcCopy::bad($request)) {
            return $fail(\App\Support\DcCopy::MSG);
        }
        $customerId = (int) $request->input('customer_id');
        if (!$customerId || !DB::table('customers')->where('id', $customerId)->exists()) {
            return $fail('Please choose a customer.');
        }
        $kind = in_array($request->input('kind'), [Moves::KIND_SALE, Moves::KIND_UPGRADE], true) ? $request->input('kind') : Moves::KIND_RENTAL;
        $upg = $kind === Moves::KIND_UPGRADE;
        $reason = mb_substr(trim((string) $request->input('reason', '')), 0, 255);
        if ($reason === '') {
            return $fail($upg ? 'Please enter the reason for the upgrade (for example: upgraded to i7).' : 'Please enter the reason for the replacement.');
        }
        $pairs = [];
        $seen = [];
        foreach ((array) $request->input('rows', []) as $i => $row) {
            $old = (int) ($row['old_code'] ?? 0);
            $new = (int) ($row['new_code'] ?? 0);
            if (!$old && !$new) {
                continue;   // an empty row is ignored
            }
            if (!$old || !$new) {
                return $fail('Row ' . ($i + 1) . ': choose the item coming back and the item to give.');
            }
            if (isset($seen[$old]) || isset($seen[$new])) {
                return $fail('Row ' . ($i + 1) . ': an item is used twice.');
            }
            $seen[$old] = $seen[$new] = true;
            $fault = (string) ($row['fault'] ?? '');
            if (!$upg && !in_array($fault, Moves::FAULTS, true)) {
                return $fail('Row ' . ($i + 1) . ': choose whether the item is Damaged or Faulty.');
            }
            $pairs[] = [$old, $new, $upg ? '' : $fault];
        }
        if (!$pairs) {
            return $fail('Choose the item coming back and the item to give.');
        }
        if (count($pairs) > 50) {
            return $fail('One replacement can have 50 items at most.');
        }
        $ids = [];
        $cns = [];
        try {
            DB::transaction(function () use ($pairs, $kind, $customerId, $reason, $request, &$ids, &$cns) {
                foreach ($pairs as [$old, $new, $fault]) {
                    $rid = Moves::createReplacement(['kind' => $kind, 'customer_id' => $customerId, 'old_code' => $old, 'new_code' => $new, 'reason' => $reason, 'fault' => $fault], $request->user()->id);
                    $ids[] = (int) $rid;
                    $cn = DB::table('replacements')->where('id', $rid)->value('cn');
                    if ($cn) {
                        $cns[] = $cn;
                    }
                }
            });
        } catch (RuntimeException $e) {
            return $fail($e->getMessage());
        }
        if ($request->hasFile('dc_file')) {
            foreach ($ids as $rid) {
                \App\Support\DcCopy::attach($request, 'replacements', $rid);   // the same signed copy is kept on every row
            }
        }
        $msg = ($upg ? 'Upgrade swap saved' : 'Replacement saved') . (count($ids) > 1 ? ' (' . count($ids) . ' items).' : '.') . ($cns ? ' Credit note ' . implode(', ', $cns) . ' created.' : '');
        return redirect()->route('replacement.index')->with('ok', $msg);
    }

    public function destroy(Request $request, int $id)
    {
        abort_unless(DB::table('replacements')->where('id', $id)->exists(), 404);
        try {
            Moves::deleteReplacement($id, $request->user()->id);
        } catch (RuntimeException $e) {
            return redirect()->route('replacement.index')->with('bad', $e->getMessage());
        }
        return redirect()->route('replacement.index')->with('ok', 'Replacement deleted. Both items are back where they were.');
    }
}
