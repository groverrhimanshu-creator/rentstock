@extends('layouts.app')
@section('title', 'Credit note ' . $r->no)
@section('content')
<div class="pg"><h2>Credit note {{ $r->no }}<small>{{ \Carbon\Carbon::parse($r->created_at)->format('d/m/Y') }}</small></h2><div class="rowx">
    @if (\App\Support\Perm::has('salereturn.delete'))
        @include('partials.delete-btn', ['action' => route('salereturn.destroy', $r->id), 'what' => 'credit note', 'confirm' => 'Delete credit note ' . $r->no . '? The items are marked as sold to the customer again.'])
    @endif
    <a class="ab" href="{{ route('salereturn.index') }}">Back</a></div></div>
<div class="paper">
    @include('partials.paper-head', ['title' => 'CREDIT NOTE (SALE RETURN)', 'sub' => 'No: ' . e($r->no) . '<br>Date: ' . \Carbon\Carbon::parse($r->created_at)->format('d/m/Y')])
    <div class="three">
        @include('partials.party', ['h' => 'Customer', 'name' => $r->cname, 'address' => $r->address, 'city' => $r->city, 'state' => $r->state, 'code' => $r->state_code, 'gstin' => $r->gstin, 'phone' => $r->phone])
        <div><h5>Reason</h5><p>{{ $r->reason ?: '-' }}</p></div>
        <div><h5>Entered by</h5><p>{{ $user ?: '-' }}</p></div>
    </div>
    <table>
        <thead><tr><th>#</th><th>Item</th><th>Barcode</th><th>HSN</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">GST %</th><th class="num">Amount</th><th>Condition</th></tr></thead>
        <tbody>
            @foreach ($lines as $i => $l)
                <tr><td>{{ $i + 1 }}</td><td><b>{{ $l->model }}</b></td><td>{!! $l->code ? '<span class="bc">' . e($prefix . $l->code) . '</span>' : '-' !!}</td><td>{{ $l->hsn ?: '-' }}</td><td class="num">{{ $l->qty }}</td>
                    <td class="num">{{ \App\Support\Tax::money($l->price) }}</td><td class="num">{{ rtrim(rtrim(number_format((float) $l->gst_percent, 2), '0'), '.') }}</td><td class="num">{{ \App\Support\Tax::money($l->qty * $l->price) }}</td>
                    <td>{{ $l->cond === 'Damaged' ? 'Damaged/Faulty' : 'Good' }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <table style="margin-top:10px;max-width:320px;margin-left:auto">
        <tr><td>Taxable</td><td class="num">{{ \App\Support\Tax::money($r->taxable) }}</td></tr>
        @if ($r->tax_mode === 'intra')<tr><td>CGST</td><td class="num">{{ \App\Support\Tax::money($r->cgst) }}</td></tr><tr><td>SGST</td><td class="num">{{ \App\Support\Tax::money($r->sgst) }}</td></tr>@endif
        @if ($r->tax_mode === 'inter')<tr><td>IGST</td><td class="num">{{ \App\Support\Tax::money($r->igst) }}</td></tr>@endif
        <tr><td><b>Credit amount</b></td><td class="num"><b>{{ \App\Support\Tax::money($r->total) }}</b></td></tr>
    </table>
    @if ($r->notes)<p style="margin-top:10px"><b>Notes:</b> {{ $r->notes }}</p>@endif
</div>
@endsection
