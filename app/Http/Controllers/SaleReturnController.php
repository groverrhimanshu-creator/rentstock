<?php

namespace App\Http\Controllers;

use App\Support\Barcodes;
use App\Support\SaleReturns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/* Sale return: items sold to a customer come back and a credit note is made. */
class SaleReturnController extends Controller
{
    public function index(Request $request)
    {
        $n = \App\Support\Pager::size($request->query('n'));
        $q = trim((string) $request->query('q', ''));
        $query = DB::table('sale_returns as r')->join('customers as c', 'c.id', '=', 'r.customer_id')
            ->select('r.id', 'r.no', 'r.created_at', 'r.reason', 'r.total', 'c.name as customer')
            ->selectRaw('(select coalesce(sum(l.qty), 0) from sale_return_lines l where l.sale_return_id = r.id) as items');
        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(fn ($w) => $w->where('r.no', 'like', $like)->orWhere('c.name', 'like', $like)->orWhere('r.reason', 'like', $like));
        }
        $rows = $query->orderByDesc('r.id')->paginate($n)->withQueryString();
        return view('salereturn.index', compact('rows', 'q', 'n'));
    }

    public function show(int $id)
    {
        $r = DB::table('sale_returns as r')->join('customers as c', 'c.id', '=', 'r.customer_id')->where('r.id', $id)
            ->first(['r.*', 'c.name as cname', 'c.address', 'c.city', 'c.state', 'c.state_code', 'c.gstin', 'c.phone']);
        abort_unless($r, 404);
        $lines = DB::table('sale_return_lines as l')->join('items as i', 'i.id', '=', 'l.item_id')->where('l.sale_return_id', $id)->orderBy('l.id')
            ->get(['l.*', 'i.name as model']);
        return view('salereturn.show', ['r' => $r, 'lines' => $lines, 'company' => DB::table('company_profile')->where('id', 1)->first(), 'prefix' => Barcodes::prefix(),
            'user' => $r->user_id ? (string) DB::table('users')->where('id', $r->user_id)->value('name') : '']);
    }

    public function create()
    {
        return view('salereturn.form', ['customers' => DB::table('customers')->orderBy('name')->get(['id', 'name']), 'itemsUrl' => route('salereturn.items')]);
    }

    public function items(Request $request)
    {
        return response()->json(SaleReturns::sold((int) $request->query('customer_id')));
    }

    public function store(Request $request)
    {
        $fail = fn (string $m) => back()->withInput()->withErrors(['form' => $m]);
        $customerId = (int) $request->input('customer_id');
        if (!$customerId) {
            return $fail('Please choose a customer.');
        }
        $items = [];
        foreach ((array) $request->input('items', []) as $lid => $x) {
            if (empty($x['on'])) {
                continue;
            }
            $qty = (string) ($x['qty'] ?? '1');
            if (!ctype_digit($qty) || (int) $qty < 1) {
                return $fail('Enter a whole number for the quantity returned.');
            }
            $items[] = ['line' => (int) $lid, 'qty' => (int) $qty, 'cond' => ($x['cond'] ?? '') === 'Damaged' ? 'Damaged' : 'Good'];
        }
        if (!$items) {
            return $fail('Tick at least one item that is coming back.');
        }
        $reason = mb_substr(trim((string) $request->input('reason', '')), 0, 255);
        if ($reason === '') {
            return $fail('Please enter the reason for the return.');
        }
        try {
            $id = SaleReturns::create(['customer_id' => $customerId, 'reason' => $reason, 'notes' => trim((string) $request->input('notes', '')), 'items' => $items], $request->user()->id);
        } catch (RuntimeException $e) {
            return $fail($e->getMessage());
        }
        return redirect()->route('salereturn.show', $id)->with('ok', 'Credit note ' . DB::table('sale_returns')->where('id', $id)->value('no') . ' saved.');
    }

    public function destroy(int $id)
    {
        $no = (string) DB::table('sale_returns')->where('id', $id)->value('no');
        abort_unless($no !== '', 404);
        try {
            SaleReturns::delete($id);
        } catch (RuntimeException $e) {
            return redirect()->route('salereturn.index')->with('bad', $e->getMessage());
        }
        return redirect()->route('salereturn.index')->with('ok', 'Credit note ' . $no . ' deleted. The items are marked as sold again.');
    }
}
