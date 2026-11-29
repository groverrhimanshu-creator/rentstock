<?php

namespace App\Http\Controllers;

use App\Support\Barcodes;
use App\Support\Moves;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/* Return: items come back from a customer. Good ones go to stock, damaged ones go to repair. */
class ReturnController extends Controller
{
    public function index(Request $request)
    {
        $n = \App\Support\Pager::size($request->query('n'));
        $q = trim((string) $request->query('q', ''));
        $query = DB::table('returns as r')->join('customers as c', 'c.id', '=', 'r.customer_id')
            ->select('r.id', 'r.no', 'r.created_at', 'r.reason', 'r.dc_file', 'c.name as customer')
            ->selectRaw('(select count(*) from return_lines l where l.return_id = r.id) + (select coalesce(sum(q.qty), 0) from rental_qty_returns q where q.return_id = r.id) as items');
        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($w) use ($like) {
                $w->where('r.no', 'like', $like)->orWhere('c.name', 'like', $like)->orWhere('r.reason', 'like', $like);
            });
        }
        $rows = $query->orderByDesc('r.id')->paginate($n)->withQueryString();
        return view('return.index', compact('rows', 'q', 'n'));
    }

    public function show(int $id)
    {
        $r = DB::table('returns as r')->join('customers as c', 'c.id', '=', 'r.customer_id')->where('r.id', $id)
            ->first(['r.*', 'c.name as cname', 'c.address', 'c.city', 'c.state', 'c.state_code', 'c.gstin', 'c.phone']);
        abort_unless($r, 404);
        $lines = DB::table('return_lines as l')->join('devices as d', 'd.code', '=', 'l.code')->join('items as i', 'i.id', '=', 'd.item_id')->where('l.return_id', $id)
            ->orderBy('l.code')->get(['l.code', 'l.cond', 'l.reason', 'l.note', 'd.config', 'd.brand_tag', 'd.status', 'i.name as model']);
        $qlines = DB::table('rental_qty_returns as q')->join('rental_lines as l', 'l.id', '=', 'q.rental_line_id')->join('items as i', 'i.id', '=', 'l.item_id')->where('q.return_id', $id)->orderBy('q.id')->get(['q.qty', 'q.cond', 'q.reason', 'q.note', 'i.name as model']);
        $company = DB::table('company_profile')->where('id', 1)->first();
        $user = $r->user_id ? (string) DB::table('users')->where('id', $r->user_id)->value('name') : '';
        return view('return.show', ['r' => $r, 'qlines' => $qlines, 'lines' => $lines, 'company' => $company, 'prefix' => Barcodes::prefix(), 'user' => $user]);
    }

    public function create()
    {
        return view('return.form', [
            'customers' => DB::table('customers as c')->orderBy('c.name')
                ->get(['c.id', 'c.name', DB::raw("(select count(*) from devices d where d.customer_id = c.id and d.status = 'rented') as on_rent")]),
            'reasons' => Moves::REASONS,
            'prefix' => Barcodes::prefix(),
        ]);
    }

    /* The items on rent with a customer (JSON for the form). */
    public function items(Request $request)
    {
        return response()->json(['rows' => Moves::onRent((int) $request->query('customer_id')), 'qrows' => Moves::onRentQty((int) $request->query('customer_id'))]);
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
        $items = [];
        foreach ((array) $request->input('items', []) as $code => $x) {
            $code = (int) $code;
            if (!$code) {
                continue;
            }
            $reason = trim((string) ($x['reason'] ?? ''));
            $items[] = [
                'code' => $code,
                'cond' => ($x['cond'] ?? '') === 'Damaged' ? 'Damaged' : 'Good',
                'reason' => in_array($reason, Moves::REASONS, true) ? $reason : Moves::REASONS[0],
                'note' => mb_substr(trim((string) ($x['note'] ?? '')), 0, 255),
            ];
        }
        $qitems = [];
        foreach ((array) $request->input('qitems', []) as $lid => $x) {
            $qty = (string) ($x['qty'] ?? '');
            if ($qty === '' || $qty === '0') {
                continue;
            }
            if (!ctype_digit($qty)) {
                return $fail('Enter a whole number for the quantity returned.');
            }
            $reason = trim((string) ($x['reason'] ?? ''));
            $qitems[] = ['line' => (int) $lid, 'qty' => (int) $qty, 'cond' => ($x['cond'] ?? '') === 'Damaged' ? 'Damaged' : 'Good',
                'reason' => in_array($reason, Moves::REASONS, true) ? $reason : Moves::REASONS[0], 'note' => mb_substr(trim((string) ($x['note'] ?? '')), 0, 255)];
        }
        if (!$items && !$qitems) {
            return $fail('Tick at least one item, or enter a quantity for an item without a barcode.');
        }
        foreach ($qitems as $q) {
            if ($q['cond'] === 'Damaged' && $q['note'] === '') {
                return $fail('Please write a note for each Damaged/Faulty item without a barcode.');
            }
        }
        // A Damaged/Faulty item needs a note saying what is wrong with it.
        $noNote = array_values(array_filter($items, fn ($i) => $i['cond'] === 'Damaged' && $i['note'] === ''));
        if ($noNote) {
            return $fail('Please write a note for each Damaged/Faulty item: ' . implode(', ', array_map(fn ($i) => \App\Support\Barcodes::text($i['code']), array_slice($noNote, 0, 5))) . (count($noNote) > 5 ? ' and more' : '') . '.');
        }
        if (count($items) > 500) {
            return $fail('One return can have 500 items at most. Split it into two returns.');
        }
        try {
            $id = Moves::createReturn(['customer_id' => $customerId, 'items' => $items, 'qitems' => $qitems, 'notes' => ''], $request->user()->id);
        } catch (RuntimeException $e) {
            return $fail($e->getMessage());
        }
        $no = DB::table('returns')->where('id', $id)->value('no');
        \App\Support\DcCopy::attach($request, 'returns', $id);
        return redirect()->route('return.index')->with('ok', 'Return ' . $no . ' saved. ' . (count($items) + array_sum(array_column($qitems, 'qty'))) . ' items back in the system.');
    }

    private function editData(int $id): array
    {
        $r = DB::table('returns as r')->join('customers as c', 'c.id', '=', 'r.customer_id')->where('r.id', $id)->first(['r.*', 'c.name as cname']);
        abort_unless($r, 404);
        $lines = DB::table('return_lines as l')->join('devices as d', 'd.code', '=', 'l.code')->join('items as i', 'i.id', '=', 'd.item_id')->where('l.return_id', $id)
            ->orderBy('l.code')->get(['l.code', 'l.cond', 'l.reason', 'l.note', 'd.config', 'd.status', 'i.name as model']);
        $qlines = DB::table('rental_qty_returns as q')->join('rental_lines as l', 'l.id', '=', 'q.rental_line_id')->join('items as i', 'i.id', '=', 'l.item_id')->where('q.return_id', $id)->orderBy('q.id')
            ->get(['q.id', 'q.qty', 'q.cond', 'q.reason', 'q.note', 'l.qty as line_qty', 'l.qty_back', 'i.name as model']);
        return ['r' => $r, 'lines' => $lines, 'qlines' => $qlines, 'reasons' => Moves::REASONS, 'prefix' => Barcodes::prefix()];
    }

    public function edit(int $id)
    {
        return view('return.edit', $this->editData($id));
    }

    public function update(Request $request, int $id)
    {
        abort_unless(DB::table('returns')->where('id', $id)->exists(), 404);
        $fail = fn (string $m) => back()->withInput()->withErrors(['form' => $m]);
        $clean = function ($x) {
            $reason = trim((string) ($x['reason'] ?? ''));
            return ['cond' => ($x['cond'] ?? '') === 'Damaged' ? 'Damaged' : 'Good', 'reason' => in_array($reason, Moves::REASONS, true) ? $reason : Moves::REASONS[0],
                'note' => mb_substr(trim((string) ($x['note'] ?? '')), 0, 255)];
        };
        $items = [];
        foreach ((array) $request->input('items', []) as $code => $x) {
            $items[(int) $code] = $clean($x);
        }
        $qitems = [];
        foreach ((array) $request->input('qitems', []) as $qid => $x) {
            $qty = (string) ($x['qty'] ?? '');
            if (!ctype_digit($qty) || (int) $qty < 1) {
                return $fail('Enter a whole number (1 or more) for the quantity returned.');
            }
            $qitems[(int) $qid] = ['qty' => (int) $qty] + $clean($x);
        }
        try {
            Moves::updateReturn($id, ['items' => $items, 'qitems' => $qitems, 'notes' => trim((string) $request->input('notes', ''))], $request->user()->id);
        } catch (RuntimeException $e) {
            return $fail($e->getMessage());
        }
        return redirect()->route('return.show', $id)->with('ok', 'Return ' . DB::table('returns')->where('id', $id)->value('no') . ' updated.');
    }

    public function destroy(Request $request, int $id)
    {
        $no = (string) DB::table('returns')->where('id', $id)->value('no');
        abort_unless($no !== '', 404);
        try {
            Moves::deleteReturn($id, $request->user()->id);
        } catch (RuntimeException $e) {
            return redirect()->route('return.index')->with('bad', $e->getMessage());
        }
        return redirect()->route('return.index')->with('ok', 'Return ' . $no . ' deleted. Its items are back on rent with the customer.');
    }
}
