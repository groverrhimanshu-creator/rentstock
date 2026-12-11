@extends('layouts.app')
@section('title', 'Edit invoice')
@section('content')
<div class="pg"><h2>Edit invoice {{ $s->no }}<small>Change items, quantities, serial numbers and prices</small></h2><a class="ab" href="{{ route('sale.show', $s->id) }}">Back</a></div>
@if ($errors->any())<div class="msg bad">{{ $errors->first() }}</div>@endif
<form id="sef" method="post" action="{{ route('sale.update', $s->id) }}" autocomplete="off">
    @csrf @method('PUT')
    <div class="cd"><h3>Customer</h3>
        <div class="fg">
            <label class="f"><span>Customer</span><select name="customer_id">@foreach ($customers as $c)<option value="{{ $c->id }}" @selected((string) old('customer_id', $s->customer_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></label>
            <label class="f"><span>Type</span><select name="type">@foreach (['GST', 'Bill of supply'] as $o)<option @selected(old('type', $s->type) === $o)>{{ $o }}</option>@endforeach</select></label>
            <label class="f"><span>Payment mode</span><select name="pay_mode">@foreach (['Cash', 'Cheque/Online', 'Credit'] as $o)<option @selected(old('pay_mode', $s->pay_mode) === $o)>{{ $o }}</option>@endforeach</select></label>
            <label class="f"><span>Remark</span><input name="remark" value="{{ old('remark', $s->remark) }}" maxlength="255"></label>
        </div>
    </div>
    <div class="cd"><h3>Items</h3>
        <div class="tw"><table class="t">
            <thead><tr><th>Barcode</th><th>Item</th><th>Qty</th><th>Serial numbers</th><th>Price</th><th>Remove</th></tr></thead>
            <tbody>
                @foreach ($lines as $l)
                    <tr><td class="bc">{{ $l->code ? \App\Support\Barcodes::text($l->code) : '-' }}</td><td>{{ $l->name }}</td>
                        <td>@if ($l->code){{ $l->qty }}@else<input class="cell" style="width:80px" type="number" min="1" step="1" name="qtys[{{ $l->id }}]" value="{{ old('qtys.' . $l->id, $l->qty) }}">@endif</td>
                        <td>@if ($l->code)-@else<input class="cell" style="min-width:220px" name="serials[{{ $l->id }}]" value="{{ old('serials.' . $l->id, trim(implode(', ', array_filter(preg_split('/[\s,;]+/', (string) $l->serials))))) }}" placeholder="one per piece, separated by commas">@endif</td>
                        <td><input class="cell" type="number" min="0" step="0.01" name="prices[{{ $l->id }}]" value="{{ old('prices.' . $l->id, $l->price) }}"></td>
                        <td><label><input type="checkbox" name="remove[]" value="{{ $l->id }}" @checked(in_array($l->id, array_map('intval', (array) old('remove', [])), true))> Remove</label></td></tr>
                @endforeach
            </tbody>
        </table></div>
        <p class="hint">A removed item (or a smaller quantity) goes back into stock. The GST and total are worked out again when you save.</p>
    </div>
    <div class="cd"><h3>Add items</h3>
        <p class="hint">Type or scan a barcode, <b>or</b> choose an item without barcode with its quantity (and serial numbers if you have them). Leave unused rows empty.</p>
        <div class="tw"><table class="t" id="addt">
            <thead><tr><th>Barcode</th><th>or Item (no barcode)</th><th>Qty</th><th>Serial numbers</th><th>Price</th></tr></thead>
            <tbody id="addb"></tbody>
        </table></div>
        <div class="rowx"><button type="button" class="ab sm" id="addrow">+ Add another row</button></div>
        <template id="addtpl"><tr>
            <td><input class="cell" name="add[__N__][bc]" placeholder="KPI600001" autocomplete="off"></td>
            <td><select name="add[__N__][item_id]"><option value="">-</option>@foreach ($qtyItems as $qi)<option value="{{ $qi->id }}">{{ $qi->name }}</option>@endforeach</select></td>
            <td><input class="cell" style="width:80px" type="number" min="1" step="1" name="add[__N__][qty]" value="1"></td>
            <td><input class="cell" style="min-width:200px" name="add[__N__][serials]" placeholder="optional"></td>
            <td><input class="cell" type="number" min="0" step="0.01" name="add[__N__][price]"></td>
        </tr></template>
        <div class="rowx" style="margin-top:12px"><button class="ab solid">Save</button><a class="ab" href="{{ route('sale.show', $s->id) }}">Cancel</a></div>
    </div>
</form>
<script>(function () {
  var n = 0, body = document.getElementById('addb'), tpl = document.getElementById('addtpl');
  function row() { var h = tpl.innerHTML.replace(/__N__/g, n++); var t = document.createElement('tbody'); t.innerHTML = h; body.appendChild(t.firstElementChild); }
  for (var i = 0; i < 3; i++) { row(); }
  document.getElementById('addrow').addEventListener('click', row);
  document.getElementById('sef').addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.name.indexOf('add[') === 0 && e.target.name.slice(-4) === '[bc]') { e.preventDefault(); var p = e.target.closest('tr').querySelector('[name$="[price]"]'); if (p) { p.focus(); } } });
})();</script>
@endsection
