/* Item box of an internal task: type a name, barcode or serial and pick from the suggestions. */
(function () {
    var box = document.querySelector('input[name=item_ref]');
    if (!box) { return; }
    var loaded = false, url = box.getAttribute('data-url'), pop = null, list = [], hi = -1, timer = null;
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function close() { if (pop) { pop.remove(); pop = null; } hi = -1; }
    function draw() {
        if (!list.length) { if (!pop) { pop = document.createElement('div'); pop.style.cssText = 'position:fixed;z-index:9999;background:var(--a-card,#fff);border:1px solid var(--a-line,#ccd);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.18);font-size:13px;padding:8px 10px;opacity:.8'; document.body.appendChild(pop); } var r0 = box.getBoundingClientRect(); pop.style.left = r0.left + 'px'; pop.style.top = (r0.bottom + 2) + 'px'; pop.innerHTML = 'No item, barcode or serial matches. You can still type your own text.'; return; }
        if (!pop) {
            pop = document.createElement('div');
            pop.style.cssText = 'position:fixed;z-index:9999;background:var(--a-card,#fff);border:1px solid var(--a-line,#ccd);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.18);max-height:260px;overflow:auto;font-size:13px';
            document.body.appendChild(pop);
            pop.addEventListener('mousedown', function (e) { e.preventDefault(); });
            pop.addEventListener('click', function (e) { var r = e.target.closest('[data-i]'); if (r) { pick(+r.getAttribute('data-i')); } });
        }
        var r = box.getBoundingClientRect();
        pop.style.left = r.left + 'px'; pop.style.top = (r.bottom + 2) + 'px'; pop.style.minWidth = Math.max(r.width, 300) + 'px';
        pop.innerHTML = list.map(function (x, i) {
            return '<div data-i="' + i + '" style="padding:7px 10px;cursor:pointer;' + (i === hi ? 'background:rgba(10,126,194,.14)' : '') + '"><b>' + esc(x.t) + '</b>' + (x.s ? '<br><span style="opacity:.65;font-size:12px">' + esc(x.s) + '</span>' : '') + '</div>';
        }).join('');
    }
    function pick(i) { if (list[i]) { box.value = list[i].v; } close(); }
    function load() {
        var q = box.value.trim();
        if (!q) { list = []; close(); return; }
        loaded = true;
        fetch(url + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : []; }).then(function (d) { if (box.value.trim() === q) { list = d || []; hi = list.length ? 0 : -1; draw(); }  }).catch(function () {});
    }
    box.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 200); });
    box.addEventListener('focus', function () { if (box.value.trim()) { load(); } });
    box.addEventListener('keydown', function (e) {
        if (!pop) { return; }
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); hi = Math.max(0, Math.min(list.length - 1, hi + (e.key === 'ArrowDown' ? 1 : -1))); draw(); }
        else if (e.key === 'Enter') { if (hi >= 0) { e.preventDefault(); pick(hi); } }
        else if (e.key === 'Escape') { close(); }
    });
    box.addEventListener('blur', function () { setTimeout(close, 120); });
    window.addEventListener('scroll', function (e) { if (pop && !pop.contains(e.target)) { close(); } }, true);
})();
