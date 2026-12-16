/* Nuahn Seasonal Hub — Hero seasonal atmosphere & live season sync. */
(function () {
  'use strict';

  var d = document;
  var root = d.documentElement;
  var hero = d.querySelector('.nu-v4-hero');
  var canvas = d.getElementById('nuHeroFx');
  if (!hero || !canvas) return;

  var ctx = canvas.getContext('2d');
  if (!ctx) return;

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

  /* ---- Particle builders per season ---- */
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
    var palette = ['#C84B1D', '#D96B27', '#E3922B', '#A8381A', '#D67C32', '#B9461E'];
    return {
      x: initial ? rand(-20, W + 20) : rand(-40, W + 40),
      y: initial ? rand(-10, H) : rand(-36, -10),
      size: rand(7.5, 14),
      vx: rand(10, 34) * (Math.random() < 0.25 ? -1 : 1),
      vy: rand(22, 46),
      swayAmp: rand(18, 42),
      swayFreq: rand(0.8, 1.7),
      phase: rand(0, Math.PI * 2),
      rot: rand(0, Math.PI * 2),
      vrot: rand(-1.8, 1.8),
      flipFreq: rand(1.2, 2.6),
      color: palette[Math.floor(Math.random() * palette.length)],
      alpha: rand(0.58, 0.88)
    };
  }

  function createBird(initial) {
    var dir = Math.random() < 0.82 ? 1 : -1;
    var depth = rand(0.55, 1.15);
    return {
      x: initial ? rand(0, W) : (dir > 0 ? rand(-140, -30) : rand(W + 30, W + 140)),
      y: rand(H * 0.14, H * 0.56),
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
      var nLeaves = Math.round(24 * densityScale);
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

  /* ---- Drawing routines ---- */
  function drawSnowflake(p) {
    var fadeBottom = p.y > H * 0.78 ? Math.max(0, 1 - (p.y - H * 0.78) / (H * 0.22)) : 1;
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
    var fadeBottom = p.y > H * 0.8 ? Math.max(0, 1 - (p.y - H * 0.8) / (H * 0.2)) : 1;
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

  function drawLeaf(p, t) {
    var fadeBottom = p.y > H * 0.82 ? Math.max(0, 1 - (p.y - H * 0.82) / (H * 0.18)) : 1;
    var a = p.alpha * fadeBottom;
    if (a <= 0.01) return;

    ctx.save();
    ctx.translate(p.x, p.y);
    ctx.rotate(p.rot);
    ctx.scale(0.55 + 0.45 * Math.abs(Math.cos(t * p.flipFreq + p.phase)), 1);
    ctx.globalAlpha = a;
    ctx.fillStyle = p.color;

    var s = p.size;
    // Stylized autumn leaf silhouette
    ctx.beginPath();
    ctx.moveTo(0, -s * 0.72);
    ctx.quadraticCurveTo(s * 0.58, -s * 0.22, s * 0.42, s * 0.28);
    ctx.quadraticCurveTo(s * 0.14, s * 0.48, 0, s * 0.62);
    ctx.quadraticCurveTo(-s * 0.14, s * 0.48, -s * 0.42, s * 0.28);
    ctx.quadraticCurveTo(-s * 0.58, -s * 0.22, 0, -s * 0.72);
    ctx.fill();

    // Subtle central vein / stem
    ctx.strokeStyle = 'rgba(60, 22, 8, 0.28)';
    ctx.lineWidth = 0.85;
    ctx.beginPath();
    ctx.moveTo(0, -s * 0.45);
    ctx.lineTo(0, s * 0.82);
    ctx.stroke();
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
    // Left wing arc
    ctx.moveTo(-s, -wingLift);
    ctx.quadraticCurveTo(-s * 0.45, -s * 0.28 - wingLift * 0.55, 0, 0);
    // Right wing arc
    ctx.quadraticCurveTo(s * 0.45, -s * 0.28 - wingLift * 0.55, s, -wingLift);
    ctx.stroke();
    ctx.restore();
  }

  /* ---- Main animation loop ---- */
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
        if (f.y > H + 12) {
          particles[i] = createFlake(false);
        } else if (f.x < -25) {
          f.x = W + 20;
        } else if (f.x > W + 25) {
          f.x = -20;
        }
        drawSnowflake(f);
      }
    } else if (season === 'spring') {
      for (var j = 0; j < particles.length; j++) {
        var p = particles[j];
        p.y += p.vy * dt;
        p.x += (p.vx + Math.sin(t * p.swayFreq + p.phase) * p.swayAmp * 0.45) * dt;
        p.rot += p.vrot * dt;
        if (p.y > H + 16 || p.x > W + 40) {
          particles[j] = createPetal(false);
        }
        drawPetal(p, t);
      }
    } else if (season === 'fall') {
      for (var k = 0; k < particles.length; k++) {
        var l = particles[k];
        l.y += l.vy * dt;
        l.x += (l.vx + Math.sin(t * l.swayFreq + l.phase) * l.swayAmp * 0.55) * dt;
        l.rot += l.vrot * dt;
        if (l.y > H + 20 || l.x < -50 || l.x > W + 50) {
          particles[k] = createLeaf(false);
        }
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
