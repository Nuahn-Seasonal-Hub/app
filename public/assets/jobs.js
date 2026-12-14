/* Open jobs board helpers: counter-bid panel, price stepper, "not for me" hide (local only).
   Offers, acceptance and withdrawals are real form posts to actions/marketplace.php. */
(function () {
  function money(n) { return '$' + n.toFixed(2); }
  function upd(card) {
    if (!card) return;
    var inp = card.querySelector('[data-oj-price]'); if (!inp) return;
    var v = parseFloat(inp.value) || 0, pct = +card.dataset.pct || 0, b = +card.dataset.budget || 0;
    var cpay = card.querySelector('[data-oj-cpay]');
    if (cpay) cpay.textContent = money(v * (100 - pct) / 100);
    var d = Math.round((v - b) * 100) / 100, el = card.querySelector('[data-oj-vs]');
    if (el) {
      el.textContent = d === 0 ? 'matches the client target' : (d > 0 ? money(d) + ' above the client target: may be less likely to win' : money(-d) + ' below the client target: more likely to win');
    }
  }
  document.addEventListener('click', function (e) {
    var card = e.target.closest('[data-oj]'); if (!card) return;
    var t = e.target.closest('button'); if (!t) return;
    if (t.hasAttribute('data-oj-counter')) {
      var f = card.querySelector('[data-oj-form]');
      if (f) { f.hidden = !f.hidden; t.setAttribute('aria-expanded', String(!f.hidden)); }
      upd(card);
    } else if (t.hasAttribute('data-oj-cancel')) {
      var f2 = card.querySelector('[data-oj-form]');
      var c2 = card.querySelector('[data-oj-counter]');
      if (f2) f2.hidden = true;
      if (c2) c2.setAttribute('aria-expanded', 'false');
    } else if (t.hasAttribute('data-oj-step')) {
      var i = card.querySelector('[data-oj-price]');
      if (i) { i.value = Math.max(10, (parseFloat(i.value) || 0) + (+t.dataset.ojStep || 0)); upd(card); }
    } else if (t.hasAttribute('data-oj-skip')) {
      card.classList.add('is-skipped'); card.hidden = true; document.dispatchEvent(new CustomEvent('oj:skip'));
    }
  });
  document.addEventListener('input', function (e) { if (e.target.matches('[data-oj-price]')) upd(e.target.closest('[data-oj]')); });
})();
