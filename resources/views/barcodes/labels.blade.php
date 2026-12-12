<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title> </title>
<style>
:root{--pw:{{ $cols * $w + ($cols - 1) * $gap }}mm;--w:{{ $w }}mm;--h:{{ $h }}mm;--gap:{{ $gap }}mm;--s:{{ round(min($w / 50, $h / 25), 2) }};--dx:0mm;--dy:0mm}
body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#f1f2f5}
.bar{position:sticky;top:0;z-index:2;background:#fff;border-bottom:1px solid #ddd;padding:10px 14px;display:flex;gap:10px 14px;align-items:center;flex-wrap:wrap;font-size:13px}
.bar button{padding:7px 16px;border:0;border-radius:4px;background:#F28C0F;color:#fff;cursor:pointer;font-size:13px}
.bar button.g{background:#fff;color:#0A7EC2;border:1px solid #cfd6e4}
.bar a{color:#0A7EC2}
.bar label{display:flex;flex-direction:column;font-size:11px;color:#555;gap:2px}
.bar input{width:64px;padding:4px 6px;border:1px solid #cfd6e4;border-radius:4px;font-size:13px}
.bar .help{flex-basis:100%;color:#555;font-size:12px}
.sheet{padding:14px}
.row{display:flex;gap:var(--gap);width:var(--pw);margin-bottom:10px;position:relative;left:var(--dx);top:var(--dy);justify-content:flex-start}
.lab.blank{visibility:hidden}
.lab{background:#fff;color:#000;border:1px dashed #999;box-sizing:border-box;width:var(--w);height:var(--h);padding:calc(.8mm * var(--s)) calc(1.2mm * var(--s));text-align:center;overflow:hidden;display:flex;flex-direction:column;justify-content:center;align-items:center;flex:none}
.lab svg{display:block;width:calc(var(--w) - 4mm) !important;height:calc(8mm * var(--s)) !important}
.lab .t1{font:bold calc(8pt * var(--s)) Arial,sans-serif;letter-spacing:.04em;line-height:1.1;white-space:nowrap}
.lab .t2{font:bold calc(10pt * var(--s)) 'Courier New',monospace;line-height:1.1;letter-spacing:.02em;margin-top:.3mm}
.lab .t3{font:calc(7pt * var(--s)) Arial,sans-serif;line-height:1.1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%}
.lab .t4{font:calc(7pt * var(--s)) Arial,sans-serif;line-height:1.12;max-width:100%;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;word-break:break-word}
.lab .t5{font:bold calc(7.5pt * var(--s)) Arial,sans-serif;line-height:1.12;max-width:100%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
#pool{display:none}
#testrow{display:none;gap:var(--gap);left:var(--dx);top:var(--dy);position:relative;width:max-content}
.tl{box-sizing:border-box;width:var(--w);height:var(--h);border:.4mm solid #000;display:flex;align-items:center;justify-content:center;text-align:center;font:bold 7pt Arial,sans-serif;background:linear-gradient(#000,#000) center/100% .15mm no-repeat,linear-gradient(#000,#000) center/.15mm 100% no-repeat;flex:none}
.tl span{background:#fff;padding:0 1mm}
body.testmode #sheet{display:none}
body.testmode #testrow{display:flex}
@media print{#testrow{margin:0}body{background:#fff}.bar{display:none}.sheet{padding:0}.row{margin:0;page-break-after:always;break-after:page}.row:last-child{page-break-after:auto;break-after:auto}.lab{border:0}}
</style>
<style id="pagecss">@page{size:{{ $cols * $w + ($cols - 1) * $gap }}mm {{ $h }}mm;margin:0}</style></head><body>
<div class="bar">
    @if ($saved)<b style="color:#1E7A46">Saved.</b>@endif
    <button type="button" id="pdfbtn" style="background:#1B5E20;color:#fff">Print as PDF (recommended)</button>
    <button onclick="window.print()">Print {{ count($labels) }} {{ count($labels) === 1 ? 'label' : 'labels' }}</button>
    <label>Labels across<input id="o-cols" type="number" min="1" max="4" step="1" value="{{ $cols }}"></label>
    <label>Label width (mm)<input id="o-w" type="number" min="20" max="120" step="0.5" value="{{ $w }}"></label>
    <label>Label height (mm)<input id="o-h" type="number" min="15" max="100" step="0.5" value="{{ $h }}"></label>
    <label>Content size (%)<input id="o-z" type="number" min="50" max="200" step="5" value="100"></label>
    <label>Tall sticker (PDF)<select id="o-turn" style="padding:4px 6px;border:1px solid #cfd6e4;border-radius:4px;font-size:13px"><option value="0">No - wide sticker</option><option value="1">Yes - print along the long side</option></select></label>
    <label>Turn page (PDF)<select id="o-rot" style="padding:4px 6px;border:1px solid #cfd6e4;border-radius:4px;font-size:13px"><option value="0">0 (normal)</option><option value="90">90 degrees</option><option value="180">180 degrees</option><option value="270">270 degrees</option></select></label>
    <label>Gap between (mm)<input id="o-gap" type="number" min="0" max="20" step="0.5" value="{{ $gap }}"></label>
    <label>Move right (mm)<input id="o-dx" type="number" min="-20" max="20" step="0.5" value="0"></label>
    <label>Move down (mm)<input id="o-dy" type="number" min="-20" max="20" step="0.5" value="0"></label>
    <button type="button" class="g" id="o-reset">Reset</button>
    <button type="button" class="g" id="o-test">Test print (outlines)</button>
    @if ($back)<a href="{{ $back }}">Back</a>@else<a href="javascript:window.close()">Close</a>@endif
    <div class="help" style="background:#FFF4E0;border:1px solid #F28C0F;border-radius:4px;padding:6px 10px;color:#5a3a00"><b>Before you print:</b> in the print window open <b>More settings</b>, switch <b>Headers and footers OFF</b> (this removes the date, the page title and the web link from the label), set <b>Margins: None</b> and <b>Scale: 100%</b>. Your browser remembers this for the next time.</div>
    <div class="help"><b>Not sitting right?</b> Press "Test print" and print it on one row of the roll: each box should sit exactly inside one label, and the cross should hit the middle. Change width, height, gap and Move right/down until it does, then print the real labels. Match these to your label roll (measure one label and the gap). Settings are remembered on this computer. In the print window choose your label printer, set the paper size to <b id="o-page"></b> mm, margins None, scale 100%.</div>
</div>
<div class="sheet"><div id="testrow"></div><div id="sheet"></div></div>
<div id="pool">
@foreach ($labels as $l)
    @php($text = $prefix . $l->code)
    <div class="lab">@if ($title !== '')<div class="t1">{{ $title }}</div>@endif{!! \App\Support\Code128::svg($text, round($w - 6, 1), round(6.6 * min($w / 50, $h / 25), 1)) !!}<div class="t2">{{ $text }}</div>@if ($l->brand_tag !== '')<div class="t3">Sr.No : {{ $l->brand_tag }}</div>@endif @if ($l->config !== '')<div class="t4">{{ $l->config }}</div>@endif<div class="t5">{{ $l->model }}</div></div>
@endforeach
</div>
<form id="pdfform" method="post" action="{{ route('barcodes.labels.pdf') }}" target="_blank" hidden>@csrf
@foreach ($labels as $l)<input type="hidden" name="codes[]" value="{{ $l->code }}">@endforeach
@foreach (['cols','w','h','gap','dx','dy','z','rot','turn'] as $k)<input type="hidden" name="{{ $k }}" id="pf-{{ $k }}">@endforeach</form>
<script>
(function () { ['rot', 'turn'].forEach(function (k) { var r = document.getElementById('o-' + k); try { r.value = localStorage.getItem('rs_label_' + k) || '0'; } catch (e) {} r.addEventListener('change', function () { try { localStorage.setItem('rs_label_' + k, r.value); } catch (e) {} }); }); })();
document.getElementById('pdfbtn').addEventListener('click', function () {
    ['cols','w','h','gap','dx','dy','z','rot','turn'].forEach(function (k) { document.getElementById('pf-' + k).value = document.getElementById('o-' + k).value; });
    document.getElementById('pdfform').submit();
});
</script>
<script>
(function () {
    var KEY = 'rs_label_v3', D = { cols: {{ $cols }}, w: {{ $w }}, h: {{ $h }}, gap: {{ $gap }}, dx: 0, dy: 0, z: 100 };
    var ids = ['cols', 'w', 'h', 'gap', 'dx', 'dy', 'z'], v = {};
    function load() { var s = {}; try { s = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) {} ids.forEach(function (k) { v[k] = typeof s[k] === 'number' ? s[k] : D[k]; }); }
    function save() { try { localStorage.setItem(KEY, JSON.stringify(v)); } catch (e) {} }
    function num(x, d, lo, hi) { x = parseFloat(x); if (isNaN(x)) { x = d; } return Math.min(hi, Math.max(lo, x)); }
    function apply() {
        v.cols = Math.round(num(v.cols, D.cols, 1, 4)); v.w = num(v.w, D.w, 20, 120); v.h = num(v.h, D.h, 15, 100); v.gap = num(v.gap, D.gap, 0, 20); v.dx = num(v.dx, 0, -20, 20); v.dy = num(v.dy, 0, -20, 20); v.z = num(v.z, 100, 50, 200);
        var r = document.documentElement.style;
        r.setProperty('--pw', (Math.round((v.cols * v.w + (v.cols - 1) * v.gap) * 10) / 10) + 'mm'); r.setProperty('--w', v.w + 'mm'); r.setProperty('--h', v.h + 'mm'); r.setProperty('--gap', v.gap + 'mm'); r.setProperty('--dx', v.dx + 'mm'); r.setProperty('--dy', v.dy + 'mm');
        r.setProperty('--s', Math.round(Math.min(v.w / 50, v.h / 25) * v.z) / 100);
        var pw = Math.round((v.cols * v.w + (v.cols - 1) * v.gap) * 10) / 10;
        document.getElementById('pagecss').textContent = '@page{size:' + pw + 'mm ' + v.h + 'mm;margin:0}';
        document.getElementById('o-page').textContent = pw + ' x ' + v.h;
        ids.forEach(function (k) { var e = document.getElementById('o-' + k); if (e !== document.activeElement) { e.value = v[k]; } });
        // arrange the labels in rows of "cols" labels; every row is one printed page
        var sheet = document.getElementById('sheet'), labs = document.querySelectorAll('#pool .lab'), row;
        var tr = document.getElementById('testrow'); tr.innerHTML = '';
        for (var c = 1; c <= v.cols; c++) { var b = document.createElement('div'); b.className = 'tl'; b.innerHTML = '<span>' + c + ': ' + v.w + ' x ' + v.h + ' mm</span>'; tr.appendChild(b); }
        sheet.innerHTML = '';
        labs.forEach(function (l, i) {
            if (i % v.cols === 0) { row = document.createElement('div'); row.className = 'row'; sheet.appendChild(row); }
            row.appendChild(l.cloneNode(true));
        });
        // the last row is filled up with empty stickers, so a single label stays on the FIRST sticker of the row instead of drifting to the middle
        if (labs.length && labs.length % v.cols) { for (var e = labs.length % v.cols; e < v.cols; e++) { var bl = document.createElement('div'); bl.className = 'lab blank'; row.appendChild(bl); } }
    }
    document.getElementById('o-test').addEventListener('click', function () { document.body.classList.add('testmode'); window.print(); });
    window.addEventListener('afterprint', function () { document.body.classList.remove('testmode'); });
    ids.forEach(function (k) { document.getElementById('o-' + k).addEventListener('input', function (e) { v[k] = e.target.value; apply(); save(); }); });
    document.getElementById('o-reset').addEventListener('click', function () { v = {}; ids.forEach(function (k) { v[k] = D[k]; }); try { localStorage.removeItem(KEY); } catch (e) {} apply(); });
    load(); apply();
})();
</script>
</body></html>
