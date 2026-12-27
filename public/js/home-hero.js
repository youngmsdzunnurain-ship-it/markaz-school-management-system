/* MARKAZ homepage hero: sliding school images and an optional video that opens on click.
   Configuration: assets/hero-slides.json (interval in ms, slide list, optional YouTube id).
   If the file cannot load, the original single photo stays in place. */
(function () {
  'use strict';
  var frame = document.querySelector('.hero .building-frame');
  if (!frame) return;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  fetch('assets/hero-slides.json', { cache: 'no-cache' })
    .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
    .then(function (cfg) {
      if (cfg && cfg.slides && cfg.slides.length > 1) buildSlider(cfg);
      if (cfg && cfg.video && cfg.video.youtubeId) buildVideoButton(cfg.video.youtubeId);
    })
    .catch(function () { /* keep the original single image */ });

  function buildSlider(cfg) {
    var old = frame.querySelector('img');
    var slider = document.createElement('div');
    slider.className = 'hero-slider';
    slider.setAttribute('aria-roledescription', 'carousel');
    cfg.slides.forEach(function (s, i) {
      var img = document.createElement('img');
      img.src = s.src; img.alt = s.alt || ''; img.decoding = 'async';
      if (i > 0) img.loading = 'lazy';
      img.className = 'hero-slide' + (i === 0 ? ' is-active' : '');
      slider.appendChild(img);
    });
    if (old) old.replaceWith(slider); else frame.prepend(slider);
    if (reduce) return;
    var slides = slider.querySelectorAll('.hero-slide');
    var idx = 0, timer = null, ms = Math.max(2000, cfg.interval || 4000);
    function show(n) {
      slides[idx].classList.remove('is-active');
      idx = (n + slides.length) % slides.length;
      slides[idx].classList.add('is-active');
    }
    function start() { stop(); timer = setInterval(function () { show(idx + 1); }, ms); }
    function stop() { if (timer) clearInterval(timer); timer = null; }
    slider.addEventListener('mouseenter', stop);
    slider.addEventListener('mouseleave', start);
    document.addEventListener('visibilitychange', function () { document.hidden ? stop() : start(); });
    start();
  }

  function buildVideoButton(id) {
    var actions = document.querySelector('.hero .hero-actions');
    if (!actions) return;
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'button button-secondary hero-video-button';
    btn.innerHTML = '<span aria-hidden="true">&#9654;</span> Watch our school';
    btn.addEventListener('click', function () {
      var dlg = document.createElement('dialog');
      dlg.className = 'hero-video-dialog';
      dlg.innerHTML = '<iframe src="https://www.youtube-nocookie.com/embed/' + encodeURIComponent(id) +
        '?autoplay=1" title="MARKAZ school video" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>';
      var close = document.createElement('button');
      close.type = 'button'; close.className = 'hero-video-close'; close.textContent = 'Close';
      close.addEventListener('click', function () { dlg.close(); });
      dlg.prepend(close);
      dlg.addEventListener('close', function () { dlg.remove(); });
      document.body.appendChild(dlg);
      dlg.showModal();
    });
    actions.appendChild(btn);
  }
})();
