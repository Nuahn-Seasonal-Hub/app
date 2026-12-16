/* Nuahn Seasonal Hub — Hero seasonal atmosphere, Canadian maple leaves & 3-day Weather HUD. */
(function () {
  'use strict';

  var d = document;
  var root = d.documentElement;
  var hero = d.querySelector('.nu-v4-hero');
  if (!hero) return;

  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  var SEASON_COPY = {
    winter: { label: 'WINTER', title2: 'Winter Care' },
    spring: { label: 'SPRING', title2: 'Spring Cleanup' },
    summer: { label: 'SUMMER', title2: 'Summer Care' },
    fall:   { label: 'FALL',   title2: 'Fall Prep' }
  };

  function syncHeroText(season) {
    var meta = SEASON_COPY[season] || SEASON_COPY.winter;
    var lbl = hero.querySelector('[data-hero-season-label]');
    var ttl = hero.querySelector('[data-hero-season-title]');
    if (lbl) lbl.textContent = meta.label;
    if (ttl) ttl.textContent = meta.title2;
  }

  /* ========================================================================
     1. Interactive 3-Day Weather HUD
     ======================================================================== */
  var WX_ICONS = {
    sun: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4.2" fill="currentColor" fill-opacity="0.18"/><path d="M12 2.5v2.2M12 19.3v2.2M4.93 4.93l1.56 1.56M17.51 17.51l1.56 1.56M2.5 12h2.2M19.3 12h2.2M4.93 19.07l1.56-1.56M17.51 6.49l1.56-1.56"/></svg>',
    partly: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v1.6M5.6 5.6l1.1 1.1M3 12h1.6M16.9 6.7l1.1-1.1"/><path d="M8.5 12.2a3.5 3.5 0 0 1 6.6-1.5"/><path d="M7.5 19h9.2a3.3 3.3 0 0 0 .4-6.58A4.6 4.6 0 0 0 8.3 11a3.5 3.5 0 0 0-.8 8Z" fill="currentColor" fill-opacity="0.14"/></svg>',
    cloud: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6.8 18.5h10.4a3.8 3.8 0 0 0 .5-7.56A5.2 5.2 0 0 0 7.6 9.6a4 4 0 0 0-.8 8.9Z" fill="currentColor" fill-opacity="0.15"/></svg>',
    rain: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6.5 15.2h10.8a3.4 3.4 0 0 0 .4-6.76A4.8 4.8 0 0 0 8.3 7.3a3.6 3.6 0 0 0-1.8 7.9Z" fill="currentColor" fill-opacity="0.14"/><path d="M8.5 18.2l-1 2.6M12.5 18.2l-1 2.6M16.5 18.2l-1 2.6"/></svg>',
    snow: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6.5 14.8h10.8a3.4 3.4 0 0 0 .4-6.76A4.8 4.8 0 0 0 8.3 6.9a3.6 3.6 0 0 0-1.8 7.9Z" fill="currentColor" fill-opacity="0.14"/><circle cx="8.5" cy="18.4" r="1" fill="currentColor"/><circle cx="12.2" cy="19.8" r="1" fill="currentColor"/><circle cx="15.8" cy="18.4" r="1" fill="currentColor"/></svg>'
  };

  function initWeatherHud() {
    var hud = d.getElementById('nuWxHud');
    if (!hud) return;
    var raw = hud.getAttribute('data-days');
    if (!raw) return;
    var days;
    try { days = JSON.parse(raw); } catch (_) { return; }
    if (!Array.isArray(days) || !days.length) return;

    var tempEl = hud.querySelector('[data-wx-temp]');
    var condEl = hud.querySelector('[data-wx-cond]');
    var iconEl = hud.querySelector('[data-wx-icon]');
    var metaEl = hud.querySelector('[data-wx-meta]');
    var dateEl = hud.querySelector('[data-wx-date]');
    var thumbEl = hud.querySelector('[data-wx-thumb]');
    var btns = Array.prototype.slice.call(hud.querySelectorAll('[data-wx-day]'));

    function renderDay(idx) {
      var i = Math.max(0, Math.min(days.length - 1, idx));
      var day = days[i];
      if (!day) return;

      hud.classList.add('is-switching');
      window.setTimeout(function () {
        if (tempEl) tempEl.textContent = day.temp + '°';
        if (condEl) condEl.textContent = day.label;
        if (iconEl) iconEl.innerHTML = WX_ICONS[day.cat] || WX_ICONS.cloud;
        if (dateEl) dateEl.textContent = day.fullDate;
        if (metaEl) {
          var parts = ['H ' + day.hi + '°', 'L ' + day.lo + '°'];
          if (day.prob > 0) parts.push(day.prob + '% precip');
          else if (day.wind > 0) parts.push(day.wind + ' km/h');
          metaEl.textContent = parts.join(' · ');
        }
        hud.classList.remove('is-switching');
      }, 90);

      if (thumbEl && btns.length) {
        thumbEl.style.transform = 'translateX(' + (i * 100) + '%)';
      }
      btns.forEach(function (btn, bIdx) {
        var on = bIdx === i;
        btn.classList.toggle('is-active', on);
        btn.setAttribute('aria-selected', on ? 'true' : 'false');
      });
    }

    btns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var idx = parseInt(btn.getAttribute('data-wx-day'), 10);
        if (!isNaN(idx)) renderDay(idx);
      });
    });

    // Ensure initial thumb position
    if (thumbEl) thumbEl.style.transform = 'translateX(0%)';
  }
  initWeatherHud();

  /* ========================================================================
     2. Seasonal Canvas Atmosphere (Snow / Blossom Petals / Birds / Maple Leaves)
     ======================================================================== */
  var canvas = d.getElementById('nuHeroFx');
  if (!canvas) return;
  var ctx = canvas.getContext('2d');
  if (!ctx) return;

  var W = 0, H = 0, DPR = 1;
  var season = root.getAttribute('data-season') || 'winter';
  var isDark = root.getAttribute('data-theme') === 'dark';
  var particles = [];
  var birds = [];
  var rafId = null;
  var inView = true;
  var lastTime = 0;

  function rand(min, max) { return min + Math.random() * (max - min); }

  function resize() {
    var rect = hero.getBoundingClientRect();
    W = Math.max(320, Math.round(rect.width));
    H = Math.max(240, Math.round(rect.height));
    DPR = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.round(W * DPR);
    canvas.height = Math.round(H * DPR);
    ctx.setTransform(DPR, 0, 0, DPR, 0, 0);
  }

  function createFlake(initial) {
    var layer = Math.random();
    var r = layer < 0.5 ? rand(1.4, 2.8) : (layer < 0.85 ? rand(2.8, 4.6) : rand(4.6, 6.8));
    return {
      x: rand(-20, W + 20),
      y: initial ? rand(-10, H) : rand(-30, -6),
      r: r,
      vy: rand(18, 42) * (0.55 + layer * 0.65),
      vx: rand(-12, 16),
      swayAmp: rand(12, 34),
      swayFreq: rand(0.6, 1.5),
      phase: rand(0, Math.PI * 2),
      crystal: r > 4.2 && Math.random() < 0.55,
      rot: rand(0, Math.PI * 2),
      vrot: rand(-0.6, 0.6),
      alpha: rand(0.45, 0.92)
    };
  }

  function createPetal(initial) {
    var colorsLight = ['#F7B8C8', '#FAD2DC', '#FCE6EC', '#F29BB3', '#FFF4F7'];
    var colorsDark  = ['#F7B8C8', '#F49BB5', '#FDE2EA', '#E986A4', '#FFEFF4'];
    var palette = isDark ? colorsDark : colorsLight;
    return {
      x: initial ? rand(-30, W + 30) : rand(-60, W * 0.95),
      y: initial ? rand(-10, H) : rand(-30, -8),
      size: rand(5, 10.5),
      vx: rand(22, 48),
      vy: rand(16, 36),
      swayAmp: rand(14, 30),
      swayFreq: rand(0.9, 1.9),
      phase: rand(0, Math.PI * 2),
      rot: rand(0, Math.PI * 2),
      vrot: rand(-1.4, 1.4),
      flutter: rand(1.6, 3.2),
      color: palette[Math.floor(Math.random() * palette.length)],
      alpha: rand(0.55, 0.88)
    };
  }

  function createLeaf(initial) {
    // ~80% iconic Canadian maple leaves, ~20% classic autumn leaves
    var isMaple = Math.random() < 0.80;
    var palette = isMaple
      ? ['#C22E1A', '#D64522', '#B92519', '#DC6424', '#E38B24', '#A8261B']
      : ['#D96B27', '#E3922B', '#C84B1D', '#D67C32'];
    return {
      x: initial ? rand(-20, W + 20) : rand(-40, W + 40),
      y: initial ? rand(-10, H) : rand(-36, -10),
      size: isMaple ? rand(9, 15.5) : rand(7.5, 13),
      maple: isMaple,
      vx: rand(10, 34) * (Math.random() < 0.25 ? -1 : 1),
      vy: rand(20, 44),
      swayAmp: rand(18, 42),
      swayFreq: rand(0.8, 1.7),
      phase: rand(0, Math.PI * 2),
      rot: rand(0, Math.PI * 2),
      vrot: rand(-1.5, 1.5),
      flipFreq: rand(1.1, 2.4),
      color: palette[Math.floor(Math.random() * palette.length)],
      alpha: rand(0.62, 0.90)
    };
  }

  function createBird(initial) {
    var dir = Math.random() < 0.82 ? 1 : -1;
    var depth = rand(0.55, 1.15);
    return {
      x: initial ? rand(0, W) : (dir > 0 ? rand(-140, -30) : rand(W + 30, W + 140)),
      y: rand(H * 0.14, H * 0.54),
      baseY: 0,
      dir: dir,
      speed: rand(36, 66) * depth,
      span: rand(10, 18) * depth,
      flapSpeed: rand(4.5, 7.2),
      flapPhase: rand(0, Math.PI * 2),
      glidePhase: rand(0, Math.PI * 2),
      glideAmp: rand(6, 16),
      alpha: rand(0.32, 0.62) * Math.min(1, depth + 0.15)
    };
  }

  function seedSeason() {
    particles = [];
    birds = [];
    var densityScale = Math.min(1.25, Math.max(0.6, W / 1100));
    if (season === 'winter') {
      var nSnow = Math.round(58 * densityScale);
      for (var i = 0; i < nSnow; i++) particles.push(createFlake(true));
    } else if (season === 'spring') {
      var nPetals = Math.round(28 * densityScale);
      for (var j = 0; j < nPetals; j++) particles.push(createPetal(true));
    } else if (season === 'fall') {
      var nLeaves = Math.round(28 * densityScale);
      for (var k = 0; k < nLeaves; k++) particles.push(createLeaf(true));
    } else if (season === 'summer') {
      var nBirds = Math.max(5, Math.round(8 * densityScale));
      for (var b = 0; b < nBirds; b++) {
        var bird = createBird(true);
        bird.baseY = bird.y;
        birds.push(bird);
      }
    }
  }

  function drawSnowflake(p) {
    var fadeBottom = p.y > H * 0.82 ? Math.max(0, 1 - (p.y - H * 0.82) / (H * 0.18)) : 1;
    var a = p.alpha * fadeBottom;
    if (a <= 0.01) return;

    ctx.save();
    ctx.translate(p.x, p.y);
    ctx.globalAlpha = a;

    if (p.crystal) {
      ctx.rotate(p.rot);
      ctx.strokeStyle = isDark ? 'rgba(225, 244, 255, 0.95)' : 'rgba(255, 255, 255, 0.95)';
      ctx.shadowColor = isDark ? 'rgba(130, 200, 245, 0.45)' : 'rgba(15, 94, 140, 0.22)';
      ctx.shadowBlur = 4;
      ctx.lineWidth = 1.1;
      var arm = p.r;
      for (var i = 0; i < 6; i++) {
        ctx.rotate(Math.PI / 3);
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.lineTo(0, -arm);
        ctx.moveTo(0, -arm * 0.55);
        ctx.lineTo(arm * 0.28, -arm * 0.78);
        ctx.moveTo(0, -arm * 0.55);
        ctx.lineTo(-arm * 0.28, -arm * 0.78);
        ctx.stroke();
      }
    } else {
      ctx.beginPath();
      ctx.arc(0, 0, p.r, 0, Math.PI * 2);
      ctx.fillStyle = isDark ? 'rgba(232, 246, 255, 0.92)' : 'rgba(255, 255, 255, 0.94)';
      ctx.shadowColor = isDark ? 'rgba(120, 195, 245, 0.4)' : 'rgba(15, 94, 140, 0.22)';
      ctx.shadowBlur = 5;
      ctx.fill();
    }
    ctx.restore();
  }

  function drawPetal(p, t) {
    var fadeBottom = p.y > H * 0.82 ? Math.max(0, 1 - (p.y - H * 0.82) / (H * 0.18)) : 1;
    var a = p.alpha * fadeBottom;
    if (a <= 0.01) return;

    ctx.save();
    ctx.translate(p.x, p.y);
    ctx.rotate(p.rot);
    ctx.scale(1, 0.48 + 0.52 * Math.abs(Math.cos(t * p.flutter + p.phase)));
    ctx.globalAlpha = a;
    ctx.fillStyle = p.color;
    ctx.shadowColor = isDark ? 'rgba(247, 184, 200, 0.25)' : 'rgba(160, 70, 95, 0.14)';
    ctx.shadowBlur = 3;

    var s = p.size;
    ctx.beginPath();
    ctx.moveTo(0, -s * 0.65);
    ctx.bezierCurveTo(s * 0.65, -s * 0.45, s * 0.55, s * 0.45, 0, s * 0.65);
    ctx.bezierCurveTo(-s * 0.55, s * 0.45, -s * 0.65, -s * 0.45, 0, -s * 0.65);
    ctx.fill();
    ctx.restore();
  }

  function drawMapleLeafPath(s) {
    // Classic recognizable Canadian 11-point maple leaf silhouette normalized to radius s
    ctx.beginPath();
    ctx.moveTo(0, -s * 0.98);
    ctx.lineTo(s * 0.18, -s * 0.58);
    ctx.lineTo(s * 0.38, -s * 0.66);
    ctx.lineTo(s * 0.32, -s * 0.24);
    ctx.lineTo(s * 0.68, -s * 0.42);
    ctx.lineTo(s * 0.62, -s * 0.16);
    ctx.lineTo(s * 0.94, -s * 0.06);
    ctx.lineTo(s * 0.64, s * 0.14);
    ctx.lineTo(s * 0.72, s * 0.34);
    ctx.lineTo(s * 0.34, s * 0.28);
    ctx.lineTo(s * 0.36, s * 0.52);
    ctx.lineTo(s * 0.06, s * 0.42);
    ctx.lineTo(s * 0.04, s * 0.92);
    ctx.lineTo(-s * 0.04, s * 0.92);
    ctx.lineTo(-s * 0.06, s * 0.42);
    ctx.lineTo(-s * 0.36, s * 0.52);
    ctx.lineTo(-s * 0.34, s * 0.28);
    ctx.lineTo(-s * 0.72, s * 0.34);
    ctx.lineTo(-s * 0.64, s * 0.14);
    ctx.lineTo(-s * 0.94, -s * 0.06);
    ctx.lineTo(-s * 0.62, -s * 0.16);
    ctx.lineTo(-s * 0.68, -s * 0.42);
    ctx.lineTo(-s * 0.32, -s * 0.24);
    ctx.lineTo(-s * 0.38, -s * 0.66);
    ctx.lineTo(-s * 0.18, -s * 0.58);
    ctx.closePath();
  }

  function drawLeaf(p, t) {
    var fadeBottom = p.y > H * 0.84 ? Math.max(0, 1 - (p.y - H * 0.84) / (H * 0.16)) : 1;
    var a = p.alpha * fadeBottom;
    if (a <= 0.01) return;

    ctx.save();
    ctx.translate(p.x, p.y);
    ctx.rotate(p.rot);
    ctx.scale(0.58 + 0.42 * Math.abs(Math.cos(t * p.flipFreq + p.phase)), 1);
    ctx.globalAlpha = a;
    ctx.fillStyle = p.color;

    var s = p.size;
    if (p.maple) {
      drawMapleLeafPath(s);
      ctx.fill();
      ctx.strokeStyle = 'rgba(65, 16, 6, 0.25)';
      ctx.lineWidth = 0.7;
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.65);
      ctx.lineTo(0, s * 0.5);
      ctx.moveTo(0, 0);
      ctx.lineTo(s * 0.55, -s * 0.08);
      ctx.moveTo(0, 0);
      ctx.lineTo(-s * 0.55, -s * 0.08);
      ctx.stroke();
    } else {
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.72);
      ctx.quadraticCurveTo(s * 0.58, -s * 0.22, s * 0.42, s * 0.28);
      ctx.quadraticCurveTo(s * 0.14, s * 0.48, 0, s * 0.62);
      ctx.quadraticCurveTo(-s * 0.14, s * 0.48, -s * 0.42, s * 0.28);
      ctx.quadraticCurveTo(-s * 0.58, -s * 0.22, 0, -s * 0.72);
      ctx.fill();
      ctx.strokeStyle = 'rgba(60, 22, 8, 0.28)';
      ctx.lineWidth = 0.85;
      ctx.beginPath();
      ctx.moveTo(0, -s * 0.45);
      ctx.lineTo(0, s * 0.82);
      ctx.stroke();
    }
    ctx.restore();
  }

  function drawBird(b, t) {
    var edgeFade = 1;
    if (b.x < 40) edgeFade = Math.max(0, (b.x + 20) / 60);
    else if (b.x > W - 40) edgeFade = Math.max(0, (W - b.x + 20) / 60);
    var a = b.alpha * edgeFade;
    if (a <= 0.01) return;

    var flap = Math.sin(t * b.flapSpeed + b.flapPhase);
    var wingLift = flap * b.span * 0.34;
    var s = b.span;

    ctx.save();
    ctx.translate(b.x, b.y);
    if (b.dir < 0) ctx.scale(-1, 1);
    ctx.globalAlpha = a;
    ctx.strokeStyle = isDark ? '#F6D38C' : '#57390A';
    ctx.lineWidth = Math.max(1.3, s * 0.11);
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';

    ctx.beginPath();
    ctx.moveTo(-s, -wingLift);
    ctx.quadraticCurveTo(-s * 0.45, -s * 0.28 - wingLift * 0.55, 0, 0);
    ctx.quadraticCurveTo(s * 0.45, -s * 0.28 - wingLift * 0.55, s, -wingLift);
    ctx.stroke();
    ctx.restore();
  }

  function tick(now) {
    rafId = null;
    if (!inView || d.hidden || reduceMotion) return;

    var dt = lastTime ? Math.min(0.05, (now - lastTime) / 1000) : 0.016;
    lastTime = now;
    var t = now / 1000;

    ctx.clearRect(0, 0, W, H);

    if (season === 'winter') {
      for (var i = 0; i < particles.length; i++) {
        var f = particles[i];
        f.y += f.vy * dt;
        f.x += (f.vx + Math.sin(t * f.swayFreq + f.phase) * f.swayAmp * 0.5) * dt;
        f.rot += f.vrot * dt;
        if (f.y > H + 12) particles[i] = createFlake(false);
        else if (f.x < -25) f.x = W + 20;
        else if (f.x > W + 25) f.x = -20;
        drawSnowflake(f);
      }
    } else if (season === 'spring') {
      for (var j = 0; j < particles.length; j++) {
        var p = particles[j];
        p.y += p.vy * dt;
        p.x += (p.vx + Math.sin(t * p.swayFreq + p.phase) * p.swayAmp * 0.45) * dt;
        p.rot += p.vrot * dt;
        if (p.y > H + 16 || p.x > W + 40) particles[j] = createPetal(false);
        drawPetal(p, t);
      }
    } else if (season === 'fall') {
      for (var k = 0; k < particles.length; k++) {
        var l = particles[k];
        l.y += l.vy * dt;
        l.x += (l.vx + Math.sin(t * l.swayFreq + l.phase) * l.swayAmp * 0.55) * dt;
        l.rot += l.vrot * dt;
        if (l.y > H + 20 || l.x < -50 || l.x > W + 50) particles[k] = createLeaf(false);
        drawLeaf(l, t);
      }
    } else if (season === 'summer') {
      for (var b = 0; b < birds.length; b++) {
        var bird = birds[b];
        bird.x += bird.speed * bird.dir * dt;
        bird.y = bird.baseY + Math.sin(t * 0.9 + bird.glidePhase) * bird.glideAmp;
        if ((bird.dir > 0 && bird.x > W + 120) || (bird.dir < 0 && bird.x < -120)) {
          var nb = createBird(false);
          nb.baseY = nb.y;
          birds[b] = nb;
        }
        drawBird(bird, t);
      }
    }

    rafId = window.requestAnimationFrame(tick);
  }

  function start() {
    if (reduceMotion) {
      ctx.clearRect(0, 0, W, H);
      return;
    }
    if (!rafId && inView && !d.hidden) {
      lastTime = 0;
      rafId = window.requestAnimationFrame(tick);
    }
  }

  function stop() {
    if (rafId) {
      window.cancelAnimationFrame(rafId);
      rafId = null;
    }
  }

  function applySeason(nextSeason) {
    season = nextSeason || root.getAttribute('data-season') || 'winter';
    isDark = root.getAttribute('data-theme') === 'dark';
    syncHeroText(season);
    seedSeason();
    start();
  }

  resize();
  applySeason(season);

  window.addEventListener('resize', function () {
    resize();
    seedSeason();
  }, { passive: true });

  d.addEventListener('nuahn:season', function (e) {
    applySeason(e && e.detail ? e.detail : root.getAttribute('data-season'));
  });

  d.addEventListener('visibilitychange', function () {
    if (d.hidden) stop(); else start();
  });

  if (window.MutationObserver) {
    new MutationObserver(function () {
      var ns = root.getAttribute('data-season') || 'winter';
      var nd = root.getAttribute('data-theme') === 'dark';
      if (ns !== season || nd !== isDark) {
        applySeason(ns);
      }
    }).observe(root, { attributes: true, attributeFilter: ['data-season', 'data-theme'] });
  }

  if (window.IntersectionObserver) {
    new IntersectionObserver(function (entries) {
      inView = entries[0] ? entries[0].isIntersecting : true;
      if (inView) start(); else stop();
    }, { threshold: 0.05 }).observe(hero);
  }
})();
