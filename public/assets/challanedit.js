/* Edit challan: add items from stock. The server checks everything again on save. */
(function () {
    var C = window.CHE, added = [], $ = function (id) { return document.getElementById(id); }, timer;
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function err(m) { var b = $('clienterr'); b.textContent = m || ''; b.hidden = !m; }
    function get(url) { return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
    function has(code) { return added.some(function (a) { return a.code === code; }); }
    function render() {
        $('addbox').hidden = !added.length;
        $('addbody').innerHTML = added.map(function (a, i) {
            return '<tr><td class="bc">' + esc(a.bc) + '</td><td>' + esc(a.model) + '</td><td><input class="cell" type="number" min="0" step="0.01" name="add[' + i + '][rent]" data-i="' + i + '" value="' + esc(a.rent) + '"><input type="hidden" name="add[' + i + '][code]" value="' + a.code + '"></td><td><button type="button" class="ab sm danger" data-del="' + i + '">Remove</button></td></tr>';
        }).join('');
    }
    function add(r) { if (has(r.code)) { err('Already added.'); return false; } added.push({ code: r.code, bc: r.bc, model: r.model, rent: r.rent }); err(''); render(); return true; }
    function suggest() {
        var q = $('addq').value.trim(), box = $('sug');
        if (q.length < 2) { box.innerHTML = ''; return; }
        get(C.stockUrl + '?limit=8&q=' + encodeURIComponent(q) + '&exclude=' + added.map(function (a) { return a.code; }).join(',')).then(function (r) {
            if ($('addq').value.trim() !== q) { return; }
            box.__rows = r.rows;
            box.innerHTML = '<div class="sug">' + (r.rows.length ? r.rows.map(function (x) {
                return '<div class="sugrow" data-add="' + x.code + '"><span class="bc">' + esc(x.bc) + '</span><span class="sgt">' + esc(x.model) + ' · ' + esc(x.config) + '</span><button type="button" class="ab sm solid">Add</button></div>';
            }).join('') + (r.total > 8 ? '<div class="sugmore">' + (r.total - 8) + ' more. Keep typing to narrow it down.</div>' : '') : '<div class="sugmore">Nothing in stock matches "' + esc(q) + '".</div>') + '</div>';
        });
    }
    function done() { $('addq').value = ''; $('sug').innerHTML = ''; $('addq').focus(); }
    $('addq').addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(suggest, 200); });
    $('addq').addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') { return; }
        e.preventDefault();
        var q = $('addq').value.trim();
        if (!q) { return; }
        get(C.stockUrl + '?code=' + encodeURIComponent(q)).then(function (r) {
            if (r.found) {
                if (r.status !== 'in_stock') { err(r.row.bc + ' is ' + r.status_label.toLowerCase() + ', not in stock.'); return; }
                if (add(r.row)) { done(); }
            } else { suggest(); }
        });
    });
    $('sug').addEventListener('click', function (e) {
        var row = e.target.closest('[data-add]');
        if (!row) { return; }
        var r = ($('sug').__rows || []).filter(function (x) { return String(x.code) === row.getAttribute('data-add'); })[0];
        if (r && add(r)) { done(); }
    });
    $('addbody').addEventListener('input', function (e) { var i = e.target.getAttribute('data-i'); if (i != null) { added[i].rent = e.target.value; } });
    $('addbody').addEventListener('click', function (e) { var i = e.target.getAttribute('data-del'); if (i != null) { added.splice(+i, 1); render(); } });

    /* items without a barcode: pick the item, quantity and rent, then Add */
    var qadded = [];
    function qrender() {
        var box = $('qbox'); if (!box) { return; }
        box.hidden = !qadded.length;
        $('qbody').innerHTML = qadded.map(function (a, i) {
            return '<tr><td>' + esc(a.name) + '<input type="hidden" name="qadd[' + i + '][item_id]" value="' + a.id + '"></td><td class="num"><input class="cell" type="number" min="1" step="1" name="qadd[' + i + '][qty]" data-q="' + i + '" value="' + esc(a.qty) + '"></td>' +
                '<td><input class="cell" type="number" min="0" step="0.01" name="qadd[' + i + '][rent]" data-r="' + i + '" value="' + esc(a.rent) + '"></td><td><button type="button" class="ab sm danger" data-qdel="' + i + '">Remove</button></td></tr>' +
                (a.serials && a.serials.length ? '<tr><td colspan="4"><small class="hint">Serial no: ' + esc(a.serials.join(', ')) + '</small><input type="hidden" name="qadd[' + i + '][serials]" value="' + esc(a.serials.join(', ')) + '"></td></tr>' : '');
        }).join('');
    }
    if ($('qaddbtn')) {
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
            qadded.forEach(function (a) { (a.serials || []).forEach(function (t) { used[a.id + '|' + t] = 1; }); });
            var m = findSerial(C.serials, text, used);
            if (!m) { return false; }
            var o = $('qitem').querySelector('option[value="' + m.id + '"]'), have = qadded.filter(function (a) { return String(a.id) === String(m.id); })[0];
            if (have) { have.qty = (+have.qty) + 1; have.serials = (have.serials || []).concat([m.serial]); }
            else { qadded.push({ id: m.id, name: o ? o.getAttribute('data-name') : '', qty: 1, rent: o ? (o.getAttribute('data-rent') || 0) : 0, serials: [m.serial] }); }
            err(''); qrender(); return true;
        }
        document.addEventListener('keydown', function (e) {
            var box = e.target;
            if (e.key === 'Enter' && box.tagName === 'INPUT' && box.type === 'text' && box.parentNode === $('qitem').parentNode && addSerial(box.value)) { e.preventDefault(); e.stopImmediatePropagation(); box.value = ''; $('qitem').value = ''; }
        }, true);

        /* "Add by serial number": a search field with a drop-down of the serial numbers in stock; Enter adds the piece. Needed when there are many pieces, so no box has to be ticked. */
        (function () {
            var inp = document.getElementById('qserin'), dl = document.getElementById('qserdl'), wrap = document.getElementById('qserwrap');
            if (!inp) { return; }
            function has() { var p = C.serials || {}; return Object.keys(p).some(function (k) { return (p[k] || []).length; }); }
            wrap.hidden = !has();
            function fill() {
                var q = inp.value.trim().toUpperCase(), used = (function () { var u = {}; qadded.forEach(function (a) { (a.serials || []).forEach(function (t) { u[a.id + '|' + t] = 1; }); }); return u; })(), out = [], p = C.serials || {};
                var cur = $('qitem').value;   // an item chosen above: only its serials; none chosen: nothing listed until something is typed
            if (!cur && !q) { dl.innerHTML = ''; return; }
            Object.keys(p).forEach(function (id) { if (cur && String(id) !== String(cur)) { return; } (p[id] || []).forEach(function (s) { if (!used[id + '|' + s] && (!q || String(s).toUpperCase().indexOf(q) !== -1) && out.length < 40) { out.push('<option value="' + esc(s) + '">' + esc(function (id) { var o = $('qitem').querySelector('option[value="' + id + '"]'); return o ? o.getAttribute('data-name') : ''; }(id)) + '</option>'); } }); });
                dl.innerHTML = out.join('');
            }
            inp.addEventListener('input', fill); inp.addEventListener('focus', fill);
        $('qitem').addEventListener('change', fill);
            inp.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter') { return; }
                e.preventDefault();
                var v = inp.value.trim();
                if (!v) { return; }
                if (addSerial(v)) { inp.value = ''; fill(); } else { err('This serial number is not in stock (or is already added).'); }
            });
        })();

        function showSer() {
            var id = $('qitem').value, list = (C.serials || {})[id] || [], used = {};
            qadded.forEach(function (a) { (a.serials || []).forEach(function (t) { if (String(a.id) === id) { used[t] = 1; } }); });
            list = list.filter(function (t) { return !used[t]; });
            $('qserlist').innerHTML = list.map(function (t) { return '<label style="white-space:nowrap"><input type="checkbox" value="' + esc(t) + '"> ' + esc(t) + '</label>'; }).join('');
            $('qserbox').hidden = !list.length || list.length > 5;
        }
        $('qitem').addEventListener('change', function () { var o = this.options[this.selectedIndex]; $('qrent').value = o && o.value ? (o.getAttribute('data-rent') || '') : ''; showSer(); });
        $('qitem').addEventListener('itempicked', function () {
            var id = $('qitem').value, n = qadded.length;
            if (!id || ((C.serials || {})[id] || []).length) { return; }
            $('qaddbtn').click();
            if (qadded.length > n) { var b = $('qitem').parentNode.querySelector('input[type=text]'); if (b) { b.value = ''; b.focus(); } }
        });
        $('qaddbtn').addEventListener('click', function () {
            var o = $('qitem').options[$('qitem').selectedIndex], q = Math.floor(Number($('qqty').value) || 0), r = $('qrent').value;
            if (!o || !o.value) { err('Select the item to add.'); return; }
            if (q < 1) { err('Enter a quantity of 1 or more.'); return; }
            if (r === '' || Number(r) < 0) { err('Enter the rent per month for one.'); return; }
            if (qadded.some(function (a) { return String(a.id) === o.value; })) { err('This item is already added. Change its quantity in the list.'); return; }
            var ser = [].slice.call(document.querySelectorAll('#qserlist input:checked')).map(function (x) { return x.value; });
            if (ser.length > q) { err('You ticked ' + ser.length + ' serial numbers for a quantity of ' + q + '.'); return; }
            qadded.push({ id: o.value, name: o.getAttribute('data-name'), qty: q, rent: r, serials: ser }); err(''); qrender();
            $('qitem').value = ''; $('qqty').value = 1; $('qrent').value = '';
        });
        $('qbody').addEventListener('input', function (e) { var i = e.target.getAttribute('data-q'), j = e.target.getAttribute('data-r'); if (i != null) { qadded[i].qty = e.target.value; } if (j != null) { qadded[j].rent = e.target.value; } });
        $('qbody').addEventListener('click', function (e) { var i = e.target.getAttribute('data-qdel'); if (i != null) { qadded.splice(+i, 1); qrender(); } });
    }
})();
