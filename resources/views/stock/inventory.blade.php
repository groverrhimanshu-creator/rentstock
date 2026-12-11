@extends('layouts.app')
@section('title', 'Inventory')
@section('content')
<div class="pg"><h2>Inventory<small>Every barcoded item and its status</small></h2></div>
@if ($view === '')
<div class="cd">
    @if ($itemId > 0)<p class="hint">Showing only <b>{{ $itemName }}</b>. <a href="{{ route('stock.inventory') }}">Show all models</a> · <a href="{{ route('stock.check') }}">Back to stock check</a></p>@endif
    <div class="tabsx">
        @foreach (['' => 'All', 'in_stock' => 'In stock', 'rented' => 'On rent', 'repair' => 'In repair', 'sold' => 'Sold', 'dead' => 'Dead'] as $k => $label)
            <a href="{{ route('stock.inventory', array_filter(['status' => $k, 'n' => $n, 'q' => $q, 'item' => $itemId])) }}" aria-selected="{{ $status === $k ? 'true' : 'false' }}">{{ $label }}</a>
        @endforeach
    </div>
    <form data-list method="get" action="{{ route('stock.inventory') }}" class="lt">
        <input type="hidden" name="status" value="{{ $status }}">@if ($itemId > 0)<input type="hidden" name="item" value="{{ $itemId }}">@endif
        <label class="f"><span>Show</span><select name="n">@foreach (\App\Support\Pager::SIZES as $o)<option value="{{ $o }}" @selected($n === $o)>{{ $o }}</option>@endforeach</select></label>
        <div class="sr"><label class="f"><span>Search</span><input name="q" value="{{ $q }}" placeholder="Type to search" autocomplete="off"></label></div>
    </form>
    @php($prefix = \App\Support\Barcodes::prefix())
    @if ($status === 'repair' && \App\Support\Perm::has('stock.repair'))
        <form id="repform" method="post" action="{{ route('stock.repaired') }}">@csrf</form>
        <div class="rowx" style="margin:8px 0;align-items:flex-end;flex-wrap:wrap"><label class="f" style="min-width:240px"><span>Note (optional)</span><input form="repform" name="note" maxlength="200" placeholder="for example: repaired and tested"></label>
            <button form="repform" class="ab solid" onclick="return confirm('Put the ticked items back in stock?')">Repaired, put ticked items back in stock</button>
            <button form="repform" formaction="{{ route('stock.dead') }}" class="ab danger" onclick="return confirm('Mark the ticked items as DEAD? They will not be counted or offered anywhere.')">Mark ticked as dead</button>
            <button type="button" class="ab sm" onclick="document.querySelectorAll('input[name=\'codes[]\']').forEach(function(c){c.checked=true})">Tick all shown</button></div>
    @endif
    <div class="tw"><table class="t">
        <thead><tr>@if ($status === 'repair' && \App\Support\Perm::has('stock.repair'))<th></th>@endif<th>Barcode</th><th>Model</th><th>Brand tag</th><th>Config</th><th>Status</th><th>With</th></tr></thead>
        <tbody>
            @forelse ($rows as $r)
                <tr class="clk" data-href="{{ route('stock.device', $r->code) }}">
                    @if ($status === 'repair')<td onclick="event.stopPropagation()"><input type="checkbox" form="repform" name="codes[]" value="{{ $r->code }}"></td>@endif
                    <td class="bc">{{ $prefix . $r->code }}</td><td>{{ $r->model }}</td><td>{{ $r->brand_tag }}</td><td>{{ $r->config }}</td>
                    <td>{!! \App\Support\Stock::pill($r->status) !!}</td><td>{{ $r->customer ?? '' }}</td>
                </tr>
            @empty
                <tr><td class="empty" colspan="{{ $status === 'repair' ? 7 : 6 }}">Nothing to show</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @include('partials.pager')
</div>
@endif
@if ($view === 'qtyrent')
<div class="cd"><h3>Items on rent without barcode<small style="margin-left:8px"><a href="{{ route('stock.inventory') }}">Show inventory</a></small></h3>
    <div class="tw"><table class="t">
        <thead><tr><th>Item</th><th>Customer</th><th>Challan</th><th>Rented on</th><th class="num">Qty out</th><th>Serial numbers</th></tr></thead>
        <tbody>
            @forelse ($qtyRent as $r)
                <tr><td>{{ $r->name }}</td><td>{{ $r->customer }}</td><td>{{ $r->challan }}</td><td>{{ \Carbon\Carbon::parse($r->from_at)->format('d/m/Y') }}</td><td class="num">{{ $r->out_qty }}</td><td>{{ trim(implode(', ', array_filter(preg_split('/[\s,;]+/', (string) ($r->serials ?? ''))))) ?: '-' }}</td></tr>
            @empty
                <tr><td class="empty" colspan="6">Nothing to show</td></tr>
            @endforelse
        </tbody>
    </table></div>
</div>
@endif
@if ($view === 'qty' || ($view === '' && $status === '' && $itemId === 0))
<div class="cd"><h3>Items kept by quantity (no barcode)@if ($view)<small style="margin-left:8px"><a href="{{ route('stock.inventory') }}">Show inventory</a></small>@endif</h3>
    <div class="tw"><table class="t">
        <thead><tr><th>Item</th><th>Category</th><th class="num">In stock</th><th>Serial numbers</th></tr></thead>
        <tbody>
            @forelse ($qtyRows as $r)
                <tr><td>{{ $r->name }}</td><td>{{ $r->category }}</td><td class="num">{{ $r->qty }}</td><td style="max-width:480px;word-break:break-word">{{ implode(', ', $pool[(int) $r->id] ?? []) ?: '-' }}</td></tr>
            @empty
                <tr><td class="empty" colspan="4">Nothing to show</td></tr>
            @endforelse
        </tbody>
    </table></div>
</div>
@endif
@endsection
