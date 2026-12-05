@extends('layouts.app')
@section('title', 'New rental challan')
@section('content')
<div class="pg"><h2>New rental challan<small>Items go out on rent. A delivery challan is created.</small></h2><a class="ab" href="{{ route('rental.index') }}">Back</a></div>
@if ($errors->any())<div class="msg bad">{{ $errors->first() }}</div>@endif
<div class="msg bad" id="clienterr" hidden></div>
<form id="rf" method="post" action="{{ route('rental.store') }}" autocomplete="off" enctype="multipart/form-data">
    @csrf
    <div class="cd"><h3>Customer</h3>
        <div class="fg">
            <label class="f"><span>Customer</span><select name="customer_id" id="customer"><option value="">Select</option>@foreach ($customers as $c)<option value="{{ $c->id }}" data-type="{{ $c->bill_type ?: 'GST' }}" data-dur="{{ $c->duration === 'Long term' ? 'long' : ($c->duration === 'Short term' ? 'short' : '') }}" @selected((string) old('customer_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></label>
            <label class="f"><span>Expected duration</span><select name="duration" id="duration" required><option value="">Select</option><option value="short" @selected(old('duration') === 'short')>Short term</option><option value="long" @selected(old('duration') === 'long')>Long term</option></select></label>
            <label class="f" id="retbox" hidden><span>Expected return date</span><input type="date" name="return_by" id="retdate" value="{{ old('return_by', $returnBy) }}"></label>
            <label class="f"><span>Type</span><select name="type" id="rtype">@foreach (['GST', 'Bill of supply'] as $o)<option @selected(old('type', 'GST') === $o)>{{ $o }}</option>@endforeach</select></label>
            <label class="f"><span>Payment mode</span><select name="pay_mode">@foreach (['Cash', 'Cheque/Online', 'Credit'] as $o)<option @selected(old('pay_mode', 'Cash') === $o)>{{ $o }}</option>@endforeach</select></label>
            <label class="f"><span>Remark</span><input name="remark" value="{{ old('remark') }}" maxlength="255"></label>
            @include('partials.dc-field')
        </div>
    </div>
    <div class="cd"><h3>Add items</h3>
        <div class="f sugwrap"><span>Scan or type a barcode</span>
            <div class="rowx"><input id="scan" data-camscan="Scan each item to add it to this challan" placeholder="Scan, or type {{ $prefix }}6000… or a name such as HP screen. Separate several with commas" style="flex:1" autocomplete="off"><button type="button" class="ab" id="scanbtn">Add</button></div>
            <div id="sug"></div>
        </div>
        <div class="f" style="display:none"><span></span>
            <div class="rowx">
                <select id="stockitem" style="flex:2;max-width:380px"><option value="">All items ({{ $stockItems->sum('n') }} in stock)</option>@foreach ($stockItems as $i)<option value="{{ $i->id }}">{{ $i->name }} · {{ $i->n }} in stock</option>@endforeach</select>
                <button type="button" class="ab sm" id="tickall">Tick all shown</button>
            </div>
        </div>
        <div class="tw" style="display:none"><table class="t"><thead><tr><th></th><th>Barcode</th><th>Item</th><th>Config</th><th class="num">Rent / month</th></tr></thead><tbody id="stock-body"></tbody></table></div>
        <p class="hint" id="stock-more" style="display:none"></p>
    </div>
    <div class="cd"><h3>Items without a barcode (by quantity)</h3>
        <div class="fg">
            <label class="f"><span>Item</span><select id="q-item"><option value="">Select</option>@foreach ($qtyItems as $q)<option value="{{ $q->id }}" data-rent="{{ $q->rent_per_month }}" data-max="{{ $q->qty }}">{{ $q->name }}{{ $q->qty !== null ? ' · ' . rtrim(rtrim(number_format((float) $q->qty, 2, '.', ''), '0'), '.') . ' in stock' : '' }}</option>@endforeach</select></label>
            <label class="f"><span>Quantity</span><input type="number" id="q-qty" min="1" step="1" value="1"></label>
            <label class="f"><span>Rent / month (each)</span><input type="number" id="q-rent" min="0" step="0.01" value="0"></label>
            <div style="align-self:end"><button type="button" class="ab solid" id="q-add">Add</button></div>
        </div>
<div class="f" id="qserwrap" hidden style="margin-top:10px"><span>Add by serial number</span><input id="qserin" list="qserdl" class="ctl" style="width:100%" placeholder="Scan or type a serial number, then Enter" autocomplete="off"><datalist id="qserdl"></datalist></div>
<div id="q-serbox" hidden style="margin-top:8px"><small class="hint">Serial numbers in stock for this item. Tick the pieces you are giving (optional, not more than the quantity).</small>
            <div id="q-serlist" style="display:flex;flex-wrap:wrap;gap:6px 14px;margin-top:4px;max-height:120px;overflow:auto"></div></div>
        <div class="tw" id="q-table" hidden style="margin-top:8px"><table class="t"><thead><tr><th>Item</th><th class="num">Qty</th><th>Rent / month (each)</th><th></th></tr></thead><tbody id="q-body"></tbody></table></div>
        <p class="hint">These items have no barcode. They leave stock now, appear on the challan, and are billed on the rental invoice. Bring them back on the Return screen.</p>
    </div>
    <div class="cd">
        <div class="rowx" style="justify-content:space-between;margin-bottom:10px"><h3 style="margin:0">Selected items (<span id="sel-count">0</span>)</h3><div class="rowx"><button type="button" class="ab sm danger" id="clear" hidden>Clear all</button></div></div>
        <div class="msg" id="sel-empty">No items selected yet.</div>
        <div class="tw" id="sel-table" hidden><table class="t"><thead><tr><th>Barcode</th><th>Item</th><th>HSN/SAC</th><th>Rent / month</th><th></th></tr></thead><tbody id="sel-body"></tbody></table></div>
        <div id="hidden"></div>
        <div class="msg info">Saving marks these items as on rent with this customer and creates the delivery challan. The customer sees them in their login.</div>
        <div class="rowx"><button class="ab solid">Save and create challan</button></div>
    </div>
</form>
@php
    $rdata = ['sac' => (string) config('rentstock.rent_sac', '997315'), 'prefix' => $prefix, 'serials' => $serialPool, 'stockUrl' => route('sale.stock'), 'lines' => old('lines') ? array_values(old('lines')) : []];
@endphp
<script>
(function () {
    var d = document.getElementById('duration'), b = document.getElementById('retbox'), i = document.getElementById('retdate');
    function sync() { var s = d.value === 'short'; b.hidden = !s; i.disabled = !s; i.required = s; }
    d.addEventListener('change', sync); sync();
})();
</script>
<script>
(function () {
    var rows = [], $ = function (id) { return document.getElementById(id); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function paint() {
        $('q-table').hidden = !rows.length;
        $('q-body').innerHTML = rows.map(function (r, i) {
            return '<tr><td>' + esc(r.name) + '<input type="hidden" name="qlines[' + i + '][item_id]" value="' + r.id + '"></td>' +
                '<td class="num"><input class="cell" type="number" min="1" step="1" name="qlines[' + i + '][qty]" data-i="' + i + '" data-f="qty" value="' + esc(r.qty) + '"></td>' +
                '<td><input class="cell" type="number" min="0" step="0.01" name="qlines[' + i + '][rent]" data-i="' + i + '" data-f="rent" value="' + esc(r.rent) + '"></td>' +
                '<td><button type="button" class="ab sm danger" data-del="' + i + '">Remove</button></td></tr>' +
                (r.serials && r.serials.length ? '<tr><td colspan="4"><small class="hint">Serial no: ' + esc(r.serials.join(', ')) + '</small><input type="hidden" name="qlines[' + i + '][serials]" value="' + esc(r.serials.join(', ')) + '"></td></tr>' : '');
        }).join('');
        showSer();
    }
    function showSer() {
        var id = $('q-item').value, list = ((window.RENT || {}).serials || {})[id] || [], used = {}, ids = String(id);
        rows.forEach(function (r) { (r.serials || []).forEach(function (t) { if (String(r.id) === ids) { used[t] = 1; } }); });
        list = list.filter(function (t) { return !used[t]; });
        $('q-serlist').innerHTML = list.map(function (t) { return '<label style="white-space:nowrap"><input type="checkbox" value="' + esc(t) + '"> ' + esc(t) + '</label>'; }).join('');
        $('q-serbox').hidden = !list.length || list.length > 5;
    }
    var sel = $('q-item');
    function findSerial(map, text, skip) {
        var q = String(text || '').trim().toUpperCase(), hit = [], exact = null;
        if (q.length < 4) { return null; }
        Object.keys(map || {}).forEach(function (id) {
            (map[id] || []).forEach(function (s) {
                if ((skip || {})[id + '|' + s]) { return; }
                var u = String(s).toUpperCase();
                if (u === q) { exact = { id: id, serial: s }; } else if (u.indexOf(q) !== -1) { hit.push({ id: id, serial: s }); }
            });
        });
        return exact || (hit.length === 1 ? hit[0] : null);
    }
    function addSerial(text) {
        var used = {};
        rows.forEach(function (r) { (r.serials || []).forEach(function (t) { used[r.id + '|' + t] = 1; }); });
        var m = findSerial((window.RENT || {}).serials, text, used), eb = $('clienterr');
        if (!m) { return false; }
        var o = sel.querySelector('option[value="' + m.id + '"]'), max = o ? o.getAttribute('data-max') : '', have = rows.filter(function (r) { return String(r.id) === String(m.id); })[0];
        if (max !== '' && max != null && (have ? +have.qty : 0) + 1 > parseFloat(max)) { eb.textContent = 'Only ' + max + ' in stock.'; eb.hidden = false; return true; }
        eb.hidden = true;
        if (have) { have.qty = (+have.qty) + 1; have.serials = (have.serials || []).concat([m.serial]); }
        else { rows.push({ id: m.id, name: o ? o.textContent.split(' · ')[0] : '', qty: 1, rent: o ? (o.getAttribute('data-rent') || 0) : 0, serials: [m.serial] }); }
        paint(); return true;
    }
    document.addEventListener('keydown', function (e) {
        var box = e.target;
        if (e.key === 'Enter' && box.tagName === 'INPUT' && box.type === 'text' && box.parentNode === sel.parentNode && addSerial(box.value)) { e.preventDefault(); e.stopImmediatePropagation(); box.value = ''; sel.value = ''; }
    }, true);

    /* "Add by serial number": a search field with a drop-down of the serial numbers in stock; Enter adds the piece. Needed when there are many pieces, so no box has to be ticked. */
    (function () {
        var inp = document.getElementById('qserin'), dl = document.getElementById('qserdl'), wrap = document.getElementById('qserwrap');
        if (!inp) { return; }
        function has() { var p = (window.RENT || {}).serials || {}; return Object.keys(p).some(function (k) { return (p[k] || []).length; }); }
        wrap.hidden = !has();
        function fill() {
            var q = inp.value.trim().toUpperCase(), used = (function () { var u = {}; rows.forEach(function (r) { (r.serials || []).forEach(function (t) { u[r.id + '|' + t] = 1; }); }); return u; })(), out = [], p = (window.RENT || {}).serials || {};
            var cur = sel.value;   // an item chosen above: only its serials; none chosen: nothing listed until something is typed
            if (!cur && !q) { dl.innerHTML = ''; return; }
            Object.keys(p).forEach(function (id) { if (cur && String(id) !== String(cur)) { return; } (p[id] || []).forEach(function (s) { if (!used[id + '|' + s] && (!q || String(s).toUpperCase().indexOf(q) !== -1) && out.length < 40) { out.push('<option value="' + esc(s) + '">' + esc(function (id) { var o = sel.querySelector('option[value="' + id + '"]'); return o ? o.textContent.split(' · ')[0] : ''; }(id)) + '</option>'); } }); });
            dl.innerHTML = out.join('');
        }
        inp.addEventListener('input', fill); inp.addEventListener('focus', fill);
        sel.addEventListener('change', fill);
        inp.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') { return; }
            e.preventDefault();
            var v = inp.value.trim();
            if (!v) { return; }
            if (addSerial(v)) { inp.value = ''; fill(); } else { (function (m) { var eb = $('clienterr'); eb.textContent = m; eb.hidden = false; })('This serial number is not in stock (or is already added).'); }
        });
    })();
    sel.addEventListener('change', showSer);
    /* choosing an item in the search box adds it at once, unless it has serial numbers to tick first */
    sel.addEventListener('itempicked', function () {
        var id = sel.value, n = rows.length;
        if (!id || (((window.RENT || {}).serials || {})[id] || []).length) { return; }
        $('q-add').click();
        if (rows.length > n) { var b = sel.parentNode.querySelector('input[type=text]'); if (b) { b.value = ''; b.focus(); } }
    });
    sel.addEventListener('change', function () { var o = sel.options[sel.selectedIndex]; if (o && o.value) { $('q-rent').value = o.getAttribute('data-rent') || 0; } });
    $('q-add').addEventListener('click', function () {
        var o = sel.options[sel.selectedIndex], q = parseInt($('q-qty').value, 10), eb = $('clienterr');
        function bad(m) { eb.textContent = m; eb.hidden = false; }
        if (!o || !o.value) { return bad('Choose the item without a barcode.'); }
        if (!(q >= 1)) { return bad('Enter the quantity.'); }
        var max = o.getAttribute('data-max');
        if (max !== '' && max != null && q > parseFloat(max)) { return bad('Only ' + max + ' of ' + o.textContent.split(' · ')[0] + ' in stock.'); }
        if (rows.some(function (r) { return String(r.id) === String(o.value); })) { return bad('This item is already added. Change its quantity in the list.'); }
        eb.hidden = true;
        var ser = [].slice.call(document.querySelectorAll('#q-serlist input:checked')).map(function (x) { return x.value; });
        if (ser.length > q) { return bad('You ticked ' + ser.length + ' serial numbers for a quantity of ' + q + '.'); }
        rows.push({ id: o.value, name: o.textContent.split(' · ')[0], qty: q, rent: $('q-rent').value || 0, serials: ser });
        sel.value = ''; $('q-qty').value = 1; $('q-rent').value = 0; paint();
    });
    $('q-body').addEventListener('input', function (e) { var i = e.target.getAttribute('data-i'); if (i != null) { rows[i][e.target.getAttribute('data-f')] = e.target.value; } });
    $('q-body').addEventListener('click', function (e) { var i = e.target.getAttribute('data-del'); if (i != null) { rows.splice(+i, 1); paint(); } });
    var oq = {!! json_encode(array_values((array) old('qlines', [])), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
    oq.forEach(function (r) { var o = sel.querySelector('option[value="' + r.item_id + '"]'); if (o) { rows.push({ id: r.item_id, name: o.textContent.split(' · ')[0], qty: r.qty, rent: r.rent, serials: r.serials ? String(r.serials).split(/\s*[,;]+\s*/).filter(Boolean) : [] }); } });
    paint();
})();
</script>
<script>window.RENT = {!! json_encode($rdata, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};</script>
<script src="{{ \App\Support\Assets::url('assets/itemsearch.js') }}"></script>
<script src="{{ \App\Support\Assets::url('assets/rental.js') }}"></script>
@endsection
