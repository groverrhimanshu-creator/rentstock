/* New sale: scan or pick barcoded pieces, add quantity items, edit prices, see the totals. The server checks everything again on save. */
(function () {
    var C = window.SALE, lines = [], rentRows = [], mode = 'sale', $ = function (id) { return document.getElementById(id); };
    function money(n) { return (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function r2(x) { return Math.round(x * 100 + 1e-9) / 100; }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function err(m) { var b = $('clienterr'); b.textContent = m || ''; b.hidden = !m; }
    function has(code) { return lines.some(function (l) { return l.code === code; }); }
    function codes() { return lines.filter(function (l) { return l.code; }).map(function (l) { return l.code; }); }
    function get(url) { return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }

    function addDevice(d) {
        if (has(d.code)) { err('Already added.'); return false; }
        lines.push({ code: d.code, bc: d.bc, item_id: d.item_id, name: d.model, qty: 1, price: d.price });
        err(''); render(); return true;
    }

    /* ---- selected items and totals ---- */
    /* Rent rows of the same category and price are shown as one row with a quantity. */
    function rentGroups() {
        var order = [], map = {};
        rentRows.forEach(function (x) {
            if (!map[x.g]) { map[x.g] = { g: x.g, cat: x.cat || x.name, models: [], codes: [], price: x.price, n: 0 }; order.push(map[x.g]); }
            var g = map[x.g]; g.n += (x.qty || 1); g.codes.push(x.q ? 'No barcode × ' + x.qty + (x.ret ? ' (' + x.ret + ' came back)' : '') : (x.ret ? x.bc + ' (returned ' + x.ret.split('-').reverse().join('/') + ', ' + x.days + ' of ' + x.P + ' days)' : x.bc));
            if (g.models.indexOf(x.name) < 0) { g.models.push(x.name); }
        });
        return order;
    }
    function hsnOf(l) { return ((C.items[l.item_id] || {}).hsn) || ''; }
    function render() {
        var tb = $('sel-body'), box = $('hidden'), ri = mode === 'rentinv', groups = ri ? rentGroups() : [], rows = '';
        var total = lines.length + rentRows.length;
        $('sel-count').textContent = total;
        $('clear').hidden = !total;
        $('relist').hidden = !ri; if (!ri) { $('usedates').hidden = true; }
        $('sel-empty').textContent = ri ? ($('customer').value ? 'No items in the list. Use "List items on rent again" to bring them back.' : '') : 'No items selected yet.';
        $('sel-empty').hidden = total > 0 || (ri && !$('customer').value);
        $('sel-table').hidden = !total;
        var anyRet = ri && rentRows.some(function (x) { return x.ret; }), rn = $('ret-note');
        if (!rn) { rn = document.createElement('p'); rn.id = 'ret-note'; rn.className = 'hint'; $('sel-table').parentNode.insertBefore(rn, $('sel-table').nextSibling); }
        rn.hidden = !anyRet; rn.textContent = anyRet ? 'Pieces marked "returned" came back inside this billing period. They are billed only for the days they were out, and are no longer with the customer.' : '';
        $('sel-head').innerHTML = '<tr><th>Barcode</th><th>Item</th><th>HSN/SAC</th><th class="num">Qty</th><th>' + (ri ? 'Price (each)' : 'Price') + '</th><th></th></tr>';
        if (ri && groups.length) {
            if (lines.length) { rows += '<tr class="sec"><td colspan="6"><b>Rent</b></td></tr>'; }
            groups.forEach(function (g) {
                rows += '<tr><td class="bc" style="font-size:11px;max-width:220px;word-break:break-word">' + esc(g.codes.join(', ')) + '</td><td><b>' + esc(g.cat) + ' Rent</b><br><small>' + esc(g.models.join(', ')) + '</small></td><td>' + esc(C.rentSac) + '</td><td class="num">' + g.n + '</td>' +
                    '<td><input class="cell" type="number" min="0" step="0.01" data-g="' + esc(g.g) + '" value="' + esc(g.price) + '"></td>' +
                    '<td><button type="button" class="ab sm danger" data-delg="' + esc(g.g) + '">Remove</button></td></tr>';
            });
            if (lines.length) { rows += '<tr class="sec"><td colspan="6"><b>Sold on this invoice</b></td></tr>'; }
        }
        lines.forEach(function (l, i) {
            rows += '<tr><td class="bc">' + (l.code ? esc(l.bc) : '-') + '</td><td>' + esc(l.name) + '</td><td>' + esc(hsnOf(l)) + '</td><td class="num">' + l.qty + '</td>' +
                '<td><input class="cell" type="number" min="0" step="0.01" name="lines[' + i + '][price]" data-i="' + i + '" value="' + esc(l.price) + '"></td>' +
                '<td><button type="button" class="ab sm danger" data-del="' + i + '">Remove</button></td></tr>';
        });
        tb.innerHTML = rows;
        box.innerHTML = lines.map(function (l, i) {
            return (l.code ? '<input type="hidden" name="lines[' + i + '][code]" value="' + l.code + '">' : '') +
                '<input type="hidden" name="lines[' + i + '][item_id]" value="' + l.item_id + '"><input type="hidden" name="lines[' + i + '][qty]" value="' + l.qty + '">' +
                (!l.code && l.serials && l.serials.length ? '<input type="hidden" name="lines[' + i + '][serials]" value="' + esc(l.serials.join(', ')) + '">' : '');
        }).join('') + (ri ? rentRows.map(function (x, i) {
            return x.q ? '<input type="hidden" name="qrent[' + i + '][id]" value="' + x.qline + '"><input type="hidden" name="qrent[' + i + '][price]" value="' + esc(x.price) + '">'
                : '<input type="hidden" name="rent[' + i + '][code]" value="' + x.code + '"><input type="hidden" name="rent[' + i + '][price]" value="' + esc(x.price) + '">';
        }).join('') : '');
        totals(); syncTicks();
    }
    function totals() {
        var sel = $('customer'), opt = sel.options[sel.selectedIndex], type = $('type').value;
        var mode2 = !sel.value ? 'none' : (type !== 'GST' ? 'none' : (opt.getAttribute('data-state') === C.companyState ? 'intra' : 'inter'));
        var taxable = 0, cg = 0, sg = 0, ig = 0;
        lines.concat(mode === 'rentinv' ? rentRows.map(function (x) { return { item_id: x.item_id, qty: x.qty || 1, price: x.price }; }) : []).forEach(function (l) {
            var t = r2(l.qty * (Number(l.price) || 0)), g = (C.items[l.item_id] || {}).gst || 0;
            taxable += t;
            if (mode2 === 'intra') { cg += r2(t * g / 200); sg += r2(t * g / 200); } else if (mode2 === 'inter') { ig += r2(t * g / 100); }
        });
        taxable = r2(taxable); cg = r2(cg); sg = r2(sg); ig = r2(ig);
        $('r-cg').hidden = $('r-sg').hidden = mode2 !== 'intra';
        $('r-ig').hidden = mode2 !== 'inter';
        $('t-taxable').textContent = money(taxable); $('t-cg').textContent = money(cg); $('t-sg').textContent = money(sg); $('t-ig').textContent = money(ig);
        var exact = r2(taxable + cg + sg + ig), whole = Math.ceil(exact - 1e-9);   // rounded UP to the next whole rupee
        $('t-ro').textContent = money(r2(whole - exact));
        $('t-total').textContent = money(whole);
    }

    $('sel-body').addEventListener('input', function (e) {
        var i = e.target.getAttribute('data-i'), g = e.target.getAttribute('data-g');
        if (i != null) { lines[i].price = e.target.value; }
        if (g != null) { rentRows.forEach(function (x) { if (x.g === g) { x.price = e.target.value; } }); box_sync(); }
        totals();
    });
    /* keep the hidden rent prices in step with what is typed, without redrawing the table (the cursor would jump) */
    function box_sync() {
        var inputs = $('hidden').querySelectorAll('input[name$="[price]"]');
        rentRows.forEach(function (x, i) { if (inputs[i]) { inputs[i].value = x.price; } });
    }
    $('sel-body').addEventListener('click', function (e) {
        var i = e.target.getAttribute('data-del'), g = e.target.getAttribute('data-delg');
        if (i != null) { lines.splice(+i, 1); err(''); render(); }
        if (g != null) { rentRows = rentRows.filter(function (x) { return x.g !== g; }); err(''); render(); }
    });
    $('clear').addEventListener('click', function () { lines = []; rentRows = []; err(''); render(); });
    $('customer').addEventListener('change', totals);
    $('type').addEventListener('change', totals);

    /* ---- scan or type ---- */

    /* ---- several at once: barcodes and/or names separated by commas ---- */
    function terms(s) { return s.split(/[,;\n]+/).map(function (t) { return t.trim(); }).filter(Boolean); }
    var codeRe = new RegExp('^(' + C.prefix.replace(/[^A-Za-z0-9]/g, '') + ')?\\s*[0-9]{4,9}$', 'i');
    function fetchTerm(t, skip) {
        if (codeRe.test(t)) {
            return get(C.stockUrl + '?code=' + encodeURIComponent(t)).then(function (r) {
                if (!r.found) { return { rows: [], miss: t.toUpperCase() + ' is not in the system' }; }
                if (r.status !== 'in_stock') { return { rows: [], miss: r.row.bc + ' is ' + r.status_label.toLowerCase() }; }
                return { rows: has(r.row.code) ? [] : [r.row] };
            });
        }
        return get(C.stockUrl + '?limit=40&q=' + encodeURIComponent(t) + '&exclude=' + skip).then(function (r) {
            return { rows: r.rows, miss: r.rows.length ? '' : 'Nothing in stock matches "' + t + '"', more: r.total > r.rows.length ? r.total - r.rows.length : 0 };
        });
    }
    function fetchMany(ts) {
        var skip = codes().join(',');
        return Promise.all(ts.map(function (t) { return fetchTerm(t, skip); })).then(function (res) {
            var seen = {}, rows = [], miss = [], more = 0;
            res.forEach(function (x) {
                x.rows.forEach(function (r) { if (!seen[r.code]) { seen[r.code] = 1; rows.push(r); } });
                if (x.miss) { miss.push(x.miss); }
                more += x.more || 0;
            });
            return { rows: rows, miss: miss, more: more };
        });
    }
    function showMany(r, box) {
        var h = '<div class="sug">';
        if (r.rows.length) { h += '<div class="sugrow sugall" data-addall="1"><span class="sgt"><b>Add all ' + r.rows.length + ' items</b></span><button type="button" class="ab sm solid">Add all</button></div>'; }
        h += r.rows.map(function (x) {
            return '<div class="sugrow" data-add="' + x.code + '"><span class="bc">' + esc(x.bc) + '</span><span class="sgt">' + esc(x.model) + ' · ' + esc(x.config) + '</span><button type="button" class="ab sm solid">Add</button></div>';
        }).join('');
        if (r.more) { h += '<div class="sugmore">' + r.more + ' more match. Make the name more specific to see them.</div>'; }
        h += r.miss.map(function (m) { return '<div class="sugmore">' + esc(m) + '</div>'; }).join('');
        box.innerHTML = h + '</div>';
        box.__rows = r.rows;
    }
    function addAll(rows) {
        var n = 0;
        rows.forEach(function (x) { if (!has(x.code)) { lines.push({ code: x.code, bc: x.bc, item_id: x.item_id, name: x.model, qty: 1, price: x.price }); n++; } });
        err(''); render();
        return n;
    }

    var timer;
    function suggest() {
        var q = $('scan').value.trim(), box = $('sug');
        if (q.length < 2) { box.innerHTML = ''; return; }
        var ts = terms(q);
        if (ts.length > 1) { fetchMany(ts).then(function (r) { if ($('scan').value.trim() === q) { showMany(r, box); } }); return; }
        get(C.stockUrl + '?limit=8&q=' + encodeURIComponent(q) + '&exclude=' + codes().join(',')).then(function (r) {
            if ($('scan').value.trim() !== q) { return; }
            box.innerHTML = '<div class="sug">' + (r.rows.length ? r.rows.map(function (x) {
                return '<div class="sugrow" data-add="' + x.code + '"><span class="bc">' + esc(x.bc) + '</span><span class="sgt">' + esc(x.model) + ' · ' + esc(x.config) + '</span><button type="button" class="ab sm solid">Add</button></div>';
            }).join('') + (r.total > 8 ? '<div class="sugmore">' + (r.total - 8) + ' more. Keep typing to narrow it down.</div>' : '') : '<div class="sugmore">Nothing in stock matches "' + esc(q) + '".</div>') + '</div>';
            box.__rows = r.rows;
        });
    }
    $('scan').addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(suggest, 200); });
    $('scan').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); scanAdd(); } });
    $('scanbtn').addEventListener('click', scanAdd);
    $('sug').addEventListener('click', function (e) {
        if (e.target.closest('[data-addall]')) { if (addAll($('sug').__rows || [])) { $('scan').value = ''; $('sug').innerHTML = ''; $('scan').focus(); } return; }
        var r0 = e.target.closest('[data-add]');   // anywhere on the row
        if (!r0) { return; }
        var c = r0.getAttribute('data-add');
        var row = ($('sug').__rows || []).filter(function (x) { return String(x.code) === c; })[0];
        if (row && addDevice(row)) { $('scan').value = ''; $('sug').innerHTML = ''; $('scan').focus(); }
    });
    function scanAdd() {
        var q = $('scan').value.trim();
        if (!q) { err('Type a full barcode, or pick an item from the suggestions.'); return; }
        if (addSerial(q)) { $('scan').value = ''; $('sug').innerHTML = ''; $('scan').focus(); return; }
        var ts = terms(q);
        if (ts.length > 1) {   // several barcodes: add them now. Names: show what matches so the right ones can be picked.
            fetchMany(ts).then(function (r) {
                if (ts.every(function (t) { return codeRe.test(t); })) {
                    addAll(r.rows); $('scan').value = ''; $('sug').innerHTML = ''; $('scan').focus();
                    err(r.miss.length ? r.miss.join('. ') + '.' : '');
                } else { showMany(r, $('sug')); }
            });
            return;
        }
        var looksLikeCode = new RegExp('^(' + C.prefix.replace(/[^A-Za-z0-9]/g, '') + ')?\\s*[0-9]{4,9}$', 'i').test(q);
        if (looksLikeCode) {
            get(C.stockUrl + '?code=' + encodeURIComponent(q)).then(function (r) {
                if (!r.found) { err('Barcode ' + q.toUpperCase() + ' is not in the system.'); return; }
                if (r.status !== 'in_stock') { err(r.row.bc + ' is ' + r.status_label.toLowerCase() + ', not in stock.'); return; }
                if (addDevice(r.row)) { $('scan').value = ''; $('sug').innerHTML = ''; $('scan').focus(); }
            });
            return;
        }
        get(C.stockUrl + '?limit=2&q=' + encodeURIComponent(q) + '&exclude=' + codes().join(',')).then(function (r) {
            if (q.length >= 2 && r.total === 1 && addDevice(r.rows[0])) { $('scan').value = ''; $('sug').innerHTML = ''; $('scan').focus(); }
            else { err('Type a full barcode, or pick an item from the suggestions.'); }
        });
    }

    /* ---- tick list ---- */
    var shown = [];
    function loadStock() {
        get(C.stockUrl + '?limit=40&item=' + encodeURIComponent($('stockitem').value)).then(function (r) {
            shown = r.rows;
            $('stock-body').innerHTML = r.rows.length ? r.rows.map(function (x) {
                return '<tr><td><input type="checkbox" data-tg="' + x.code + '"' + (has(x.code) ? ' checked' : '') + '></td><td class="bc">' + esc(x.bc) + '</td><td>' + esc(x.model) + '</td><td>' + esc(x.config) + '</td><td class="num">' + money(x.price) + '</td></tr>';
            }).join('') : '<tr><td colspan="5" class="empty">Nothing in stock.</td></tr>';
            $('stock-more').textContent = r.total > 40 ? 'Showing the first 40 of ' + r.total + '. Choose an item above or type in the search box to narrow it down.' : '';
            syncTicks();
        });
    }
    function syncTicks() {
        var all = shown.length > 0 && shown.every(function (x) { return has(x.code); });
        $('tickall').textContent = all ? 'Untick all shown' : 'Tick all shown';
        document.querySelectorAll('[data-tg]').forEach(function (cb) { cb.checked = has(+cb.getAttribute('data-tg')); });
    }
    $('stockitem').addEventListener('change', loadStock);
    $('stock-body').addEventListener('change', function (e) {
        var c = e.target.getAttribute('data-tg');
        if (c == null) { return; }
        var x = shown.filter(function (r) { return String(r.code) === c; })[0];
        if (e.target.checked) { addDevice(x); } else { lines = lines.filter(function (l) { return String(l.code) !== c; }); render(); }
    });
    $('tickall').addEventListener('click', function () {
        var all = shown.length > 0 && shown.every(function (x) { return has(x.code); });
        if (all) { var s = shown.map(function (x) { return x.code; }); lines = lines.filter(function (l) { return s.indexOf(l.code) < 0; }); }
        else { shown.forEach(function (x) { if (!has(x.code)) { lines.push({ code: x.code, bc: x.bc, item_id: x.item_id, name: x.model, qty: 1, price: x.price }); } }); }
        err(''); render();
    });

    /* ---- quantity items ---- */
    $('qadd').addEventListener('click', function () {
        var opt = $('qitem').options[$('qitem').selectedIndex];
        var id = $('qitem').value, n = parseInt($('qqty').value, 10), left = Number(opt.getAttribute('data-left')) || 0, unl = opt.getAttribute('data-unl') === '1';
        if (!id) { err('Choose a quantity item first.'); return; }
        if (!(n >= 1)) { err('Quantity must be a whole number of 1 or more.'); return; }
        var have = lines.filter(function (l) { return !l.code && String(l.item_id) === id; })[0];
        if (!unl && (have ? have.qty : 0) + n > left) { err('Only ' + left + ' left in stock.'); return; }
        var ser = [].slice.call(document.querySelectorAll('#qserlist input:checked')).map(function (x) { return x.value; });
        if (ser.length > n) { err('You ticked ' + ser.length + ' serial numbers for a quantity of ' + n + '.'); return; }
        if (have) { have.qty += n; have.serials = (have.serials || []).concat(ser); if (have.serials.length > have.qty) { err('More serial numbers than the quantity.'); have.qty -= n; have.serials = have.serials.slice(0, have.serials.length - ser.length); return; } }
        else { lines.push({ code: null, bc: '', item_id: +id, name: C.items[id].name, qty: n, price: C.items[id].price, serials: ser }); }
        err(''); showSerials(); render();
    });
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
    /* a serial number typed or scanned (full, or enough of it to be only one piece) and Enter adds that piece at once */
    function addSerial(text) {
        var used = {};
        lines.forEach(function (l) { (l.serials || []).forEach(function (t) { used[l.item_id + '|' + t] = 1; }); });
        var m = findSerial(C.serials, text, used);
        if (!m) { return false; }
        var opt = $('qitem').querySelector('option[value="' + m.id + '"]'), left = opt ? Number(opt.getAttribute('data-left')) || 0 : 0, unl = opt ? opt.getAttribute('data-unl') === '1' : true;
        var have = lines.filter(function (l) { return !l.code && String(l.item_id) === String(m.id); })[0];
        if (!unl && (have ? have.qty : 0) + 1 > left) { err('Only ' + left + ' left in stock.'); return true; }
        if (have) { have.qty += 1; have.serials = (have.serials || []).concat([m.serial]); }
        else { lines.push({ code: null, bc: '', item_id: +m.id, name: C.items[m.id].name, qty: 1, price: C.items[m.id].price, serials: [m.serial] }); }
        err(''); showSerials(); render(); return true;
    }
    document.addEventListener('keydown', function (e) {
        var box = e.target;
        if (e.key === 'Enter' && box.tagName === 'INPUT' && box.type === 'text' && box.parentNode === $('qitem').parentNode && addSerial(box.value)) { e.preventDefault(); e.stopImmediatePropagation(); box.value = ''; $('qitem').value = ''; }
    }, true);
    /* serial numbers of the chosen no-barcode item that are still in stock, less those already on this invoice */

    /* "Add by serial number": a search field with a drop-down of the serial numbers in stock; Enter adds the piece. Needed when there are many pieces, so no box has to be ticked. */
    (function () {
        var inp = document.getElementById('qserin'), dl = document.getElementById('qserdl'), wrap = document.getElementById('qserwrap');
        if (!inp) { return; }
        function has() { var p = C.serials || {}; return Object.keys(p).some(function (k) { return (p[k] || []).length; }); }
        wrap.hidden = !has();
        function fill() {
            var q = inp.value.trim().toUpperCase(), used = (function () { var u = {}; lines.forEach(function (l) { (l.serials || []).forEach(function (t) { u[l.item_id + '|' + t] = 1; }); }); return u; })(), out = [], p = C.serials || {};
            var cur = $('qitem').value;   // an item chosen above: only its serials; none chosen: nothing listed until something is typed
            if (!cur && !q) { dl.innerHTML = ''; return; }
            Object.keys(p).forEach(function (id) { if (cur && String(id) !== String(cur)) { return; } (p[id] || []).forEach(function (s) { if (!used[id + '|' + s] && (!q || String(s).toUpperCase().indexOf(q) !== -1) && out.length < 40) { out.push('<option value="' + esc(s) + '">' + esc(function (id) { return (C.items[id] || {}).name || ''; }(id)) + '</option>'); } }); });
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
    function showSerials() {
        var id = $('qitem').value, list = (C.serials || {})[id] || [], used = {}, box = $('qserbox'), out = $('qserlist');
        lines.forEach(function (l) { (l.serials || []).forEach(function (t) { if (String(l.item_id) === id) { used[t] = 1; } }); });
        list = list.filter(function (t) { return !used[t]; });
        out.innerHTML = list.map(function (t) { return '<label style="white-space:nowrap"><input type="checkbox" value="' + esc(t) + '"> ' + esc(t) + '</label>'; }).join('');
        box.hidden = !list.length || list.length > 5;   // many pieces: use the serial search field instead of ticking
    }
    $('qitem').addEventListener('change', showSerials);
    /* choosing an item in the search box adds it (quantity 1, or the quantity typed) at once; items that have serial numbers wait so the pieces can be ticked */
    $('qitem').addEventListener('itempicked', function () {
        var id = $('qitem').value, before = lines.reduce(function (a, l) { return a + (l.qty || 0); }, 0);
        if (!id || ((C.serials || {})[id] || []).length) { return; }
        $('qadd').click();
        if (lines.reduce(function (a, l) { return a + (l.qty || 0); }, 0) > before) { $('qitem').value = ''; $('qqty').value = 1; showSerials(); var b = $('qitem').parentNode.querySelector('input[type=text]'); if (b) { b.value = ''; b.focus(); } }
    });

    /* ---- Sale / Rental invoice ---- */
    var oldPrices = {};
    function setMode(m, keep) {
        mode = m;
        var ri = m === 'rentinv';
        document.querySelectorAll('.rentonly').forEach(function (x) { x.hidden = !ri; });
        $('pick-rent').hidden = !ri;
        $('pick-sale').hidden = false;
        $('sale-h').textContent = ri ? 'Sell items on this invoice' : 'Add items';
        $('sale-sub').hidden = !ri;
        $('ptitle').firstChild.nodeValue = ri ? 'New rental invoice' : 'New sale';
        $('psub').textContent = ri ? 'Items on rent with the customer are listed automatically. You can also sell items on the same invoice.' : 'Items are sold. An invoice is created.';
        $('save-btn').textContent = ri ? 'Save and create rental invoice' : 'Save and create invoice';
        $('save-note').textContent = ri ? 'Saving creates one invoice. Rented items stay with the customer. Any items you added to sell leave stock.' : 'Saving removes these items from stock and creates the invoice in your format.';
        $('rent-hint').hidden = !ri || !!$('customer').value;
        if (!keep) { lines = []; rentRows = []; err(''); }
        if (ri) { if (!keep && $('customer').value) { setPeriod(); } else { loadBill(); } } else { rentRows = []; render(); }
    }
    /* Bill from / Bill to start with the dates that fit the customer. They can still be changed. */
    function setPeriod() {
        var cid = $('customer').value;
        if (!cid) { loadBill(); return; }
        get(C.periodUrl + '?customer_id=' + encodeURIComponent(cid)).then(function (r) {
            if (mode !== 'rentinv' || $('customer').value !== cid) { return; }
            if (r.from) { $('pfrom').value = r.from; }
            if (r.to) { $('pto').value = r.to; }
            loadBill();
        });
    }
    var sug = null;
    function loadBill() {
        var cid = $('customer').value, from = $('pfrom').value, to = $('pto').value;
        $('rent-hint').hidden = !!cid;
        if (!cid || !from || !to) { rentRows = []; render(); return; }
        get(C.billUrl + '?customer_id=' + encodeURIComponent(cid) + '&from=' + encodeURIComponent(from) + '&to=' + encodeURIComponent(to) + '&full=' + ($('full').checked ? '1' : '0') + '&incl=' + ($('incl').checked ? '1' : '0')).then(function (r) {
            if (mode !== 'rentinv' || $('customer').value !== cid) { return; }
            $('usedates').hidden = true; sug = null;
            if (r.error) { rentRows = []; err(r.error); render(); return; }
            var qr = r.qrows || [];
            err(r.rows.length || qr.length ? '' : (r.note || ''));
            if (!r.rows.length && !qr.length && r.suggest) { sug = r.suggest; $('usedates').hidden = false; }
            rentRows = r.rows.map(function (x) {
                return { code: x.code, bc: x.bc, ret: x.returned || '', days: x.days, P: x.P, item_id: x.item_id, name: x.name, cat: x.cat, g: (x.cat || x.name) + '|' + x.price, price: oldPrices[x.code] != null ? oldPrices[x.code] : x.price };
            });
            rentRows = rentRows.concat(qr.map(function (q) {
                return { q: true, qline: q.qline, code: 0, bc: 'No barcode', qty: q.qty, ret: q.returned ? String(q.returned) : '', days: q.days, P: q.P, item_id: q.item_id, name: q.name, cat: q.cat, g: 'Q|' + q.qline, price: q.price };
            }));
            oldPrices = {};
            render();
        });
    }
    $('mode').addEventListener('change', function () { setMode(this.value, false); });
    $('pfrom').addEventListener('change', function () { if (mode === 'rentinv') { loadBill(); } });
    $('pto').addEventListener('change', function () { if (mode === 'rentinv') { loadBill(); } });
    $('full').addEventListener('change', function () { if (mode === 'rentinv') { loadBill(); } });
    $('incl').addEventListener('change', function () { if (mode === 'rentinv') { loadBill(); } });
    $('customer').addEventListener('change', function () {
        /* a customer set up for rental: the invoice type becomes "rental invoice" by itself (it can still be changed) */
        var o = this.options[this.selectedIndex], pm = $('pay_mode');
        if (o && pm && o.getAttribute('data-pay')) { pm.value = o.getAttribute('data-pay'); }
        if (o && $('type') && o.getAttribute('data-type')) { $('type').value = o.getAttribute('data-type'); $('type').dispatchEvent(new Event('change')); }   // the customer's invoice type (GST / Bill of supply)   // the customer's payment method (can still be changed)
        if (mode !== 'rentinv' && !lines.length && o && o.getAttribute('data-purpose') === 'Rental') { $('mode').value = 'rentinv'; setMode('rentinv', false); return; }
        if (mode === 'rentinv') { setPeriod(); }
    });
    $('relist').addEventListener('click', loadBill);
    $('usedates').addEventListener('click', function () { if (sug) { $('pfrom').value = sug.from; $('pto').value = sug.to; loadBill(); } });

    $('sf').addEventListener('submit', function (e) {
        if (!$('customer').value) { e.preventDefault(); err('Please choose a customer.'); return; }
        if (mode === 'rentinv' && (!$('pfrom').value || !$('pto').value)) { e.preventDefault(); err('Choose the "Bill from" and "Bill to" dates.'); return; }
        if (mode === 'rentinv' && !rentRows.length) { e.preventDefault(); err('There are no rented items to bill. To invoice only items you sell, choose Sale at the top.'); return; }
        if (mode !== 'rentinv' && !lines.length) { e.preventDefault(); err('Add at least one item.'); }
    });

    (C.lines || []).forEach(function (l) {
        var it = C.items[l.item_id];
        if (!it) { return; }
        lines.push({ code: l.code ? +l.code : null, bc: l.code ? C.prefix + l.code : '', item_id: +l.item_id, name: it.name, qty: +l.qty || 1, price: l.price, serials: l.serials ? String(l.serials).split(/\s*[,;]+\s*/).filter(Boolean) : [] });
    });
    if (C.mode === 'rentinv') { (C.rent || []).forEach(function (l) { if (l.code) { oldPrices[+l.code] = l.price; } }); setMode('rentinv', true); } else { render(); }
    loadStock();
})();
