/* New return: choose the customer, tick the items that came back, set reason, condition and notes for each. */
(function () {
    var C = window.RET, rows = [], $ = function (id) { return document.getElementById(id); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function err(m) { var b = $('clienterr'); b.textContent = m || ''; b.hidden = !m; }
    function d(ymd) { return ymd ? ymd.split('-').reverse().join('/') : ''; }
    function get(url) { return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }

    var seq = 0;
    /* ticked items go to the top (the one ticked last first), so they are seen at once without scrolling a long list */
    function sorted() {
        var on = rows.filter(function (x) { return x.on; }).sort(function (a, b) { return (b.ord || 0) - (a.ord || 0); });
        return on.concat(rows.filter(function (x) { return !x.on; }));
    }
    function top() { var w = $('rows').closest('.tw'); if (w) { w.scrollTop = 0; } }
    function paint() {
        $('out-count').textContent = rows.length;
        $('rows').innerHTML = rows.length ? sorted().map(function (x) {
            var on = !!x.on, dis = on ? '' : ' disabled', n = 'items[' + x.code + ']';
            return '<tr><td><input type="checkbox" data-sel="' + x.code + '"' + (on ? ' checked' : '') + '></td><td class="bc">' + esc(x.bc) + '</td><td>' + esc(x.model) + '</td><td>' + d(x.rented_at) + '</td>' +
                '<td><select name="' + n + '[reason]" data-f="reason" data-c="' + x.code + '"' + dis + '>' + C.reasons.map(function (r) { return '<option' + (x.reason === r ? ' selected' : '') + '>' + esc(r) + '</option>'; }).join('') + '</select></td>' +
                '<td><select name="' + n + '[cond]" data-f="cond" data-c="' + x.code + '"' + dis + '><option value="Good">Good</option><option value="Damaged"' + (x.cond === 'Damaged' ? ' selected' : '') + '>Damaged/Faulty</option></select></td>' +
                '<td><input class="cellw" name="' + n + '[note]" data-f="note" data-c="' + x.code + '" value="' + esc(x.note) + '" placeholder="' + (x.cond === 'Damaged' ? 'Notes (required)' : 'Notes') + '" maxlength="255"' + dis + (on && x.cond === 'Damaged' && !String(x.note || '').trim() ? ' style="border-color:#B3261E"' : '') + '></td></tr>';
        }).join('') : '<tr><td colspan="7" class="empty">Nothing is on rent with this customer.</td></tr>';
        $('n').textContent = rows.filter(function (x) { return x.on; }).length;
    }
    var qrows = [];
    function paintQ() {
        $('qbox').hidden = !qrows.length;
        $('qrows').innerHTML = qrows.map(function (x) {
            var n = 'qitems[' + x.id + ']';
            return '<tr><td><b>' + esc(x.model) + '</b></td><td>' + esc(x.challan) + '</td><td>' + d(x.rented_at) + '</td><td class="num">' + x.out + '</td>' +
                '<td><input class="cell" type="number" min="0" max="' + x.out + '" step="1" name="' + n + '[qty]" data-q="' + x.id + '" value="' + (x.qty || 0) + '"></td>' +
                '<td><select name="' + n + '[reason]">' + C.reasons.map(function (r) { return '<option>' + esc(r) + '</option>'; }).join('') + '</select></td>' +
                '<td><select name="' + n + '[cond]" data-qc="' + x.id + '"><option value="Good">Good</option><option value="Damaged"' + (x.cond === 'Damaged' ? ' selected' : '') + '>Damaged/Faulty</option></select></td>' +
                '<td><input class="cellw" name="' + n + '[note]" maxlength="255" placeholder="Notes"></td></tr>';
        }).join('');
    }
    $('qrows').addEventListener('input', function (e) { var q = e.target.getAttribute('data-q'); if (q != null) { var r = qrows.filter(function (x) { return String(x.id) === q; })[0]; if (r) { r.qty = e.target.value; } } });
    $('qrows').addEventListener('change', function (e) { var q = e.target.getAttribute('data-qc'); if (q != null) { var r = qrows.filter(function (x) { return String(x.id) === q; })[0]; if (r) { r.cond = e.target.value; } } });
    function find(c) { return rows.filter(function (x) { return String(x.code) === String(c); })[0]; }
    $('rows').addEventListener('change', function (e) {
        var t = e.target, c = t.getAttribute('data-sel');
        if (c != null) { var r0 = find(c); r0.on = t.checked; r0.ord = t.checked ? ++seq : 0; paint(); top(); return; }
        var f = t.getAttribute('data-f');
        if (f) { find(t.getAttribute('data-c'))[f] = t.value; if (f === 'cond') { paint(); } }
    });
    $('rows').addEventListener('input', function (e) { var t = e.target; if (t.getAttribute('data-f') === 'note') { find(t.getAttribute('data-c')).note = t.value; } });
    $('selall').addEventListener('click', function () { rows.forEach(function (x) { if (!x.on) { x.on = true; x.ord = ++seq; } }); paint(); top(); });
    $('selnone').addEventListener('click', function () { rows.forEach(function (x) { x.on = false; x.ord = 0; }); paint(); top(); });
    function tick() {
        var q = $('scan').value.trim().toUpperCase().replace(/\s+/g, ''), p = C.prefix.toUpperCase();
        if (q.indexOf(p) === 0) { q = q.slice(p.length); }
        var x = /^\d{4,9}$/.test(q) ? find(q) : null;
        if (!x) { err('This barcode is not on rent with this customer.'); return; }
        err(''); if (!x.on) { x.on = true; x.ord = ++seq; } paint(); top(); $('scan').value = ''; $('scan').focus();
    }
    $('scanbtn').addEventListener('click', tick);
    $('scan').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); tick(); } });
    function load() {
        var cid = $('customer').value;
        $('box').hidden = !cid;
        if (!cid) { rows = []; qrows = []; paintQ(); return; }
        get(C.itemsUrl + '?customer_id=' + encodeURIComponent(cid)).then(function (r) {
            if ($('customer').value !== cid) { return; }
            rows = r.rows.map(function (x) { x.on = false; x.reason = C.reasons[0]; x.cond = 'Good'; x.note = ''; return x; });
            qrows = (r.qrows || []).map(function (x) { x.qty = 0; x.cond = 'Good'; return x; });
            err(''); paint(); paintQ();
        });
    }
    $('customer').addEventListener('change', load);
    $('tf').addEventListener('submit', function (e) {
        if (!$('customer').value) { e.preventDefault(); err('Please choose a customer.'); return; }
        var anyQ = qrows.some(function (x) { return parseInt(x.qty, 10) > 0; });
        if (!rows.some(function (x) { return x.on; }) && !anyQ) { e.preventDefault(); err('Tick at least one item, or enter a quantity for an item without a barcode.'); return; }
        var miss = rows.filter(function (x) { return x.on && x.cond === 'Damaged' && !String(x.note || '').trim(); });
        if (miss.length) {
            e.preventDefault();
            err('Please write a note for each Damaged/Faulty item: ' + miss.slice(0, 5).map(function (x) { return x.bc; }).join(', ') + (miss.length > 5 ? ' and more' : '') + '.');
            paint();
            var first = document.querySelector('input[data-f=note][data-c="' + miss[0].code + '"]'); if (first) { first.focus(); }
        }
    });
    load();
})();
