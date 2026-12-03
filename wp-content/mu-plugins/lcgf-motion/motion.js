/* LCGF — movimento leggero, senza librerie */
(function () {
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* Barra di avanzamento */
  var bar = document.querySelector('.lcgf-progress span'), ticking = false;
  function prog() {
    ticking = false;
    var h = document.documentElement.scrollHeight - innerHeight;
    if (bar) bar.style.transform = 'scaleX(' + (h > 0 ? Math.min(1, scrollY / h) : 0) + ')';
  }
  addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(prog); } }, { passive: true });
  prog();

  if (reduce) return;

  /* Comparsa allo scorrimento: solo elementi sotto la piega al caricamento */
  if ('IntersectionObserver' in window) {
    var SEL = [
      '.lcgf-section-head', '.lcgf-split-content', '.lcgf-split-visual',
      '.lcgf-ct-card', '.lcgf-ct-quote', '.lcgf-cert-card', '.lcgf-usp-item', '.lcgf-t-card',
      '.lcgf-faq details', '.lcgf-newsletter', '.lcgf-certs-grid + p',
      '.section .container > div[style*="grid"] > div', '.lcgf-pdp-gallery', '.lcgf-pdp-info',
      '.lcgf-ev-card', 'article.lcgf-event', '.lcgf-footer-col'
    ].join(',');
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) {
        if (e.isIntersecting) {
          var t = e.target;
          t.classList.add('is-in'); io.unobserve(t);
          setTimeout(function () { t.style.transitionDelay = ''; }, 1200); // hover poi immediato
        }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    var fold = innerHeight * 0.92;
    document.querySelectorAll(SEL).forEach(function (el) {
      if (el.getBoundingClientRect().top < fold) return; // già in vista: non nascondere
      var i = Array.prototype.indexOf.call(el.parentNode.children, el);
      el.classList.add('lcgf-rv');
      if (el.matches('.lcgf-split-content')) el.classList.add('lcgf-rv-l');
      if (el.matches('.lcgf-split-visual')) el.classList.add('lcgf-rv-r');
      el.style.transitionDelay = (Math.min(Math.max(i, 0), 5) * 80) + 'ms';
      io.observe(el);
    });
    // Sicurezza: se qualcosa resta nascosto (es. stampa), lo mostra
    addEventListener('beforeprint', function () { document.querySelectorAll('.lcgf-rv').forEach(function (el) { el.classList.add('is-in'); }); });
  }

  /* Parallasse della hero (solo mouse) */
  var vis = document.querySelector('.lcgf-hero-visual');
  if (vis && matchMedia('(pointer: fine)').matches) {
    var hero = vis.closest('.lcgf-hero') || document.body;
    hero.addEventListener('mousemove', function (e) {
      var r = hero.getBoundingClientRect();
      var x = (e.clientX - r.left) / r.width - 0.5, y = (e.clientY - r.top) / r.height - 0.5;
      vis.style.transform = 'translate3d(' + (x * 18).toFixed(1) + 'px,' + (y * 14).toFixed(1) + 'px,0) rotate(' + (x * 2).toFixed(2) + 'deg)';
    });
    hero.addEventListener('mouseleave', function () { vis.style.transform = ''; });
  }

  /* Contatori animati (13+, 0%, 20+) */
  var stats = document.querySelectorAll('.lcgf-hero-stat strong');
  stats.forEach(function (el) {
    var m = el.textContent.trim().match(/^(\d+)(.*)$/);
    if (!m) return;
    var end = parseInt(m[1], 10), suf = m[2], t0 = null, dur = 1400;
    if (end === 0) return;
    el.textContent = '0' + suf;
    function step(t) {
      if (!t0) t0 = t;
      var p = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - p, 3);
      el.textContent = Math.round(end * e) + suf;
      if (p < 1) requestAnimationFrame(step);
    }
    setTimeout(function () { requestAnimationFrame(step); }, 450);
  });
})();
