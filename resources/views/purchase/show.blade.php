@extends('layouts.app')
@section('title', 'Purchase ' . $p->no)
@section('content')
<div class="pg"><h2>Purchase {{ $p->no }}</h2><div class="rowx">
    @if (\App\Support\Perm::has('purchase.edit'))
        <a class="ab" href="{{ route('purchase.edit', $p->id) }}">Edit</a>
    @endif
    @if (\App\Support\Perm::has('purchase.delete'))
        @include('partials.delete-btn', ['action' => route('purchase.destroy', $p->id), 'what' => 'purchase', 'blocked' => $blocked, 'confirm' => 'Delete purchase ' . $p->no . '? Its barcoded items and quantities will be removed from stock. This cannot be undone.'])
    @endif
    @if ($blocked && \App\Support\Perm::isAdmin())
        <form class="js-delete" method="post" action="{{ route('purchase.destroy', $p->id) }}" style="margin:0" data-blocked="" data-confirm="ADMIN: delete purchase {{ $p->no }} anyway? Its items, their history and any upgrades made on them are removed, and parts used go back to stock. Items that are sold, on rent or in repair still block it. This cannot be undone.">@csrf @method('DELETE')<input type="hidden" name="force" value="1"><button class="ab danger">Delete anyway (Admin)</button></form>
    @endif
    @if ($barcoded > 0 && \App\Support\Perm::has('barcodes.view'))<a class="ab orange" href="{{ route('barcodes.purchase', $p->id) }}" target="_blank">Print barcodes</a>@endif
    @if ($p->invoice_file)<a class="ab" href="{{ route('purchase.invoice', $p->id) }}" target="_blank">Supplier invoice</a>@endif
    <a class="ab" href="{{ route('purchase.index') }}">Back</a></div></div>
<div class="msg ok">Stock updated: {{ $barcoded }} new barcoded items and {{ $qtyAdded }} quantity items added.</div>
<div class="paper">
    @include('partials.paper-head', ['title' => 'PURCHASE', 'sub' => 'No: ' . $p->no . '<br>Date: ' . \Carbon\Carbon::parse($p->created_at)->format('d/m/Y') . '<br>Supplier inv: ' . e($p->inv_no)])
    <div class="three">
        @include('partials.party', ['h' => 'Supplier', 'name' => $p->sname, 'address' => $p->address, 'city' => $p->city, 'state' => $p->state, 'code' => $p->state_code, 'gstin' => $p->gstin, 'phone' => $p->phone])
        <div><h5>Store</h5><p>{{ $p->store }}</p></div>
        <div><h5>Payment</h5><p>{{ $p->pay_mode }}@if ($p->remark)<br>Remark: {{ $p->remark }}@endif</p></div>
    </div>
    <table>
        <thead><tr><th>#</th><th>Item</th><th>HSN</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Amount</th>@if ($mode !== 'none')<th class="num">GST</th>@endif<th>New barcodes</th><th>Brand tags</th></tr></thead>
        <tbody>
            @foreach ($lines as $i => $l)
                <tr><td>{{ $i + 1 }}</td><td><b>{{ $l->name }}</b></td><td>{{ $l->hsn ?: $l->item_hsn }}</td><td class="num">{{ $l->qty }}</td><td class="num">{{ \App\Support\Tax::money($l->rate) }}</td><td class="num">{{ \App\Support\Tax::money($l->qty * $l->rate) }}</td>
                    @if ($mode !== 'none')<td class="num">{{ rtrim(rtrim(number_format((float) $l->gstp, 2, '.', ''), '0'), '.') }}%</td>@endif
                    <td><span class="codes">{{ isset($codes[$l->id]) ? $codes[$l->id]->map(fn ($c) => \App\Support\Barcodes::text($c->code))->implode(', ') : 'Quantity item' }}</span>@if (isset($codes[$l->id]) && count($codes[$l->id]) > 0) <a class="ab sm" href="{{ route('barcodes.purchase', ['id' => $p->id, 'line' => $l->id]) }}" target="_blank">Print</a>@endif</td>
                    <td>{{ isset($codes[$l->id]) ? $codes[$l->id]->pluck('brand_tag')->filter()->implode(', ') : ($l->brand_tags ?? '') }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <div class="bot">
        <div class="nt"><b>Amount in words</b><br>{{ \App\Support\Tax::words((float) $t['total']) }}</div>
        <div class="tt">
            <div><span>Taxable value</span><span>{{ \App\Support\Tax::money($t['taxable']) }}</span></div>
            @if ($mode === 'intra')<div><span>CGST</span><span>{{ \App\Support\Tax::money($t['cg']) }}</span></div><div><span>SGST</span><span>{{ \App\Support\Tax::money($t['sg']) }}</span></div>
            @elseif ($mode === 'inter')<div><span>IGST</span><span>{{ \App\Support\Tax::money($t['ig']) }}</span></div>@endif
            @if (abs($t['round']) > 0.004)<div><span>Round off</span><span>{{ ($t['round'] > 0 ? '+' : '') . \App\Support\Tax::money($t['round']) }}</span></div>@endif
            <div><b>Total</b><b>{{ \App\Support\Tax::money($t['total']) }}</b></div>
        </div>
    </div>
</div>
@endsection
