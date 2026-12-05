@extends('layouts.app')
@section('title', 'New sale return')
@section('content')
<div class="pg"><h2>New sale return<small>Tick the items that came back from the customer</small></h2><a class="ab" href="{{ route('salereturn.index') }}">Back</a></div>
@if ($errors->any())<div class="msg bad">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('salereturn.store') }}" autocomplete="off">
    @csrf
    <div class="cd"><h3>Customer</h3>
        <div class="fg">
            <label class="f"><span>Customer</span><select name="customer_id" id="customer"><option value="">Select</option>@foreach ($customers as $c)<option value="{{ $c->id }}" @selected((string) old('customer_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></label>
            <label class="f"><span>Reason</span><input name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="Why is it coming back?"></label>
        </div>
    </div>
    <div class="cd" id="box" hidden>
        <h3>Items sold to this customer</h3>
        <div class="rowx" style="margin-bottom:10px"><input id="scan" data-camscan="Scan each returned item" class="ctl" placeholder="Scan or type the returned barcode / item name, then Enter" style="flex:1;max-width:380px" autocomplete="off"><button type="button" class="ab" id="scanbtn">Tick</button><button type="button" class="ab" id="selall">Tick all</button><button type="button" class="ab" id="selnone">Clear</button></div>
        <div class="msg bad" id="scanerr" hidden></div>
        <div class="tw" style="max-height:480px;overflow:auto"><table class="t"><thead><tr><th></th><th>Barcode</th><th>Item</th><th>Invoice</th><th class="num">Rate</th><th>Qty back</th><th>Condition</th></tr></thead><tbody id="rows"></tbody></table></div>
        <label class="f" style="margin-top:10px"><span>Notes</span><input name="notes" maxlength="255" value="{{ old('notes') }}"></label>
        <p class="hint">Good items go back to stock. Damaged/Faulty items go to repair. The credit note uses the rate they were sold at.</p>
        <div class="rowx"><button class="ab solid">Save sale return</button></div>
    </div>
</form>
<script>
(function () {
    var url = {!! json_encode($itemsUrl) !!}, c = document.getElementById('customer'), box = document.getElementById('box'), body = document.getElementById('rows');
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (x) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[x]; }); }
    function cond(id) { return '<select class="ctl" style="min-width:130px" name="items[' + id + '][cond]"><option value="Good">Good</option><option value="Damaged">Damaged/Faulty</option></select>'; }
    function load() {
        if (!c.value) { box.hidden = true; return; }
        fetch(url + '?customer_id=' + encodeURIComponent(c.value), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
            var h = '';
            d.pieces.forEach(function (x) {
                h += '<tr><td><input type="checkbox" name="items[' + x.id + '][on]" value="1"></td><td class="bc">' + esc(x.bc) + '</td><td>' + esc(x.model) + '<br><small>' + esc(x.config) + '</small></td><td>' + esc(x.inv) + '</td><td class="num">' + x.price.toFixed(2) + '</td><td>1</td><td>' + cond(x.id) + '</td></tr>';
            });
            d.qty.forEach(function (x) {
                h += '<tr><td><input type="checkbox" name="items[' + x.id + '][on]" value="1"></td><td>(no barcode)</td><td>' + esc(x.model) + '</td><td>' + esc(x.inv) + '</td><td class="num">' + x.price.toFixed(2) + '</td><td><input class="ctl" type="number" min="1" max="' + x.left + '" value="' + x.left + '" name="items[' + x.id + '][qty]" style="width:90px"> <small>of ' + x.left + '</small></td><td>' + cond(x.id) + '</td></tr>';
            });
            body.innerHTML = h || '<tr><td colspan="7" class="empty">Nothing sold to this customer can be returned.</td></tr>';
            box.hidden = false;
        });
    }
    c.addEventListener('change', load);
    load();
    /* scan or type a barcode (with or without the prefix) or part of an item name, press Enter: the matching row is ticked */
    var scan = document.getElementById('scan'), er = document.getElementById('scanerr');
    function boxes() { return [].slice.call(body.querySelectorAll('input[type=checkbox]')); }
    function tick() {
        var q = scan.value.trim().toUpperCase().replace(/\s+/g, ' '), digits = q.replace(/\s+/g, '').replace(/^\D+/, ''), hit = null, many = [];
        if (!q) { return; }
        boxes().forEach(function (cb) {
            var tr = cb.closest('tr'), bc = (tr.querySelector('.bc') || {}).textContent || '', bd = bc.replace(/\D/g, ''), txt = tr.textContent.toUpperCase();
            if (bc && (bc.toUpperCase() === q.replace(/\s+/g, '') || (/^\d{4,9}$/.test(digits) && bd === digits))) { hit = cb; }
            else if (txt.indexOf(q) !== -1) { many.push(cb); }
        });
        var t = hit || (many.filter(function (x) { return !x.checked; })[0] || many[0] || null);
        if (!t) { er.textContent = 'Nothing sold to this customer matches "' + scan.value.trim() + '".'; er.hidden = false; return; }
        er.hidden = true; t.checked = true; t.closest('tr').scrollIntoView({ block: 'nearest' }); scan.value = ''; scan.focus();
    }
    document.getElementById('scanbtn').addEventListener('click', tick);
    scan.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); tick(); } });
    document.getElementById('selall').addEventListener('click', function () { boxes().forEach(function (b) { b.checked = true; }); });
    document.getElementById('selnone').addEventListener('click', function () { boxes().forEach(function (b) { b.checked = false; }); });
})();
</script>
@endsection
