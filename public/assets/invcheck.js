/* Purchase form: tells at once if this supplier invoice number is already entered for the same supplier (before Save). */
(function () {
  var inv = document.querySelector('input[name="inv_no"]'), sup = document.getElementById('supplier');
  if (!inv || !sup) { return; }
  var note = document.createElement('small');
  note.style.cssText = 'display:none;color:#b42318;font-weight:600;margin-top:4px';
  inv.parentNode.appendChild(note);
  var timer = null, seq = 0;
  function check() {
    var v = inv.value.trim(), s = sup.value;
    if (!v || !s) { note.style.display = 'none'; inv.setCustomValidity(''); return; }
    var n = ++seq;
    var u = (inv.dataset.url || '') + '?supplier=' + encodeURIComponent(s) + '&inv=' + encodeURIComponent(v) + '&except=' + encodeURIComponent(inv.dataset.except || 0);
    fetch(u, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        if (n !== seq || !j) { return; }
        if (j.dup) { note.textContent = j.msg; note.style.display = 'block'; inv.setCustomValidity(j.msg); }
        else { note.style.display = 'none'; inv.setCustomValidity(''); }
      }).catch(function () {});
  }
  function later() { clearTimeout(timer); timer = setTimeout(check, 350); }
  inv.addEventListener('input', later); inv.addEventListener('blur', check); sup.addEventListener('change', check);
  check();
})();
