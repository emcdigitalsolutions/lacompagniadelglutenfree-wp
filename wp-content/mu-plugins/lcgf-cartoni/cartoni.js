/* LCGF — vendita a cartoni: stepper, totale a fasce, aggiunta al carrello senza cambiare pagina */
(function () {
  var C = window.lcgfCt || {};
  var MAX = parseInt(C.max, 10) || 9;
  function fmt(v) { return v.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' €'; }
  function tier(q) { return q <= 3 ? 0 : (q <= 6 ? 1 : 2); }

  document.querySelectorAll('.lcgf-ct-box').forEach(function (box) {
    var form = box.querySelector('.lcgf-ct-form');
    if (!form) return;
    var cartons = JSON.parse(box.getAttribute('data-cartons') || '[]');
    var vat = parseFloat(box.getAttribute('data-vat')) || 0;
    var input = form.querySelector('input[name="qty"]');
    var net = form.querySelector('[data-net]'), gross = form.querySelector('[data-gross]');
    var btn = form.querySelector('.lcgf-ct-add'), msg = form.querySelector('.lcgf-ct-msg');

    function qty() { var q = parseInt(input.value, 10); return isNaN(q) ? 1 : Math.min(MAX, Math.max(1, q)); }
    function upd() {
      var q = qty(), t = tier(q), n = Math.round(cartons[t] * q * 100) / 100;
      net.textContent = fmt(n);
      gross.textContent = fmt(Math.round(cartons[t] * (1 + vat / 100) * 100) / 100 * q);
      box.querySelectorAll('tbody tr[data-tier]').forEach(function (tr) {
        tr.classList.toggle('is-active', parseInt(tr.getAttribute('data-tier'), 10) === t);
      });
    }
    form.querySelector('.lcgf-ct-minus').addEventListener('click', function () { input.value = Math.max(1, qty() - 1); upd(); });
    form.querySelector('.lcgf-ct-plus').addEventListener('click', function () { input.value = Math.min(MAX, qty() + 1); upd(); });
    input.addEventListener('input', upd);
    input.addEventListener('change', function () { input.value = qty(); upd(); });
    upd();

    if (!C.ajax || !window.fetch || !window.FormData) return; // fallback: invio classico del form
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (btn.disabled) return;
      btn.disabled = true; btn.textContent = C.adding; msg.textContent = ''; msg.classList.remove('is-error');
      var d = new FormData();
      d.append('product_id', btn.getAttribute('data-pid'));
      d.append('qty', qty());
      d.append('lang', C.lang || 'it');
      fetch(C.ajax, { method: 'POST', body: d, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j && j.success) {
            btn.textContent = C.added; btn.classList.add('is-done');
            var bar = document.getElementById('lcgfCtBar');
            if (bar) {
              bar.querySelector('[data-bar-label]').textContent = j.data.label;
              bar.querySelector('[data-bar-total]').textContent = j.data.total;
              var sh = bar.querySelector('[data-bar-ship]');
              if (sh) { sh.textContent = j.data.ship || ''; sh.classList.toggle('is-free', !!j.data.free); }
              bar.hidden = false;
              document.body.classList.add('lcgf-ct-bar-on');
              bar.classList.remove('is-pulse'); void bar.offsetWidth; bar.classList.add('is-pulse');
            }
            document.body.dispatchEvent(new Event('wc_fragment_refresh'));
            var icons = document.querySelectorAll('.lcgf-header .lcgf-icon-btn'), ic = icons[icons.length - 1];
            if (ic) { ic.classList.remove('lcgf-cart-bump'); void ic.offsetWidth; ic.classList.add('lcgf-cart-bump'); }
            setTimeout(function () { btn.textContent = C.add; btn.classList.remove('is-done'); btn.disabled = false; }, 1800);
          } else {
            msg.textContent = (j && j.data && j.data.msg) || C.err; msg.classList.add('is-error');
            btn.textContent = C.add; btn.disabled = false;
          }
        })
        .catch(function () { msg.textContent = C.err; msg.classList.add('is-error'); btn.textContent = C.add; btn.disabled = false; });
    });
  });

  var bar = document.getElementById('lcgfCtBar');
  if (bar && !bar.hidden) document.body.classList.add('lcgf-ct-bar-on');
})();
