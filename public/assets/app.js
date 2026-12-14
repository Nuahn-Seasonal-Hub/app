/* Nuahn Seasonal Hub — app shell behaviour (deferred, dependency-free). */
(function () {
  'use strict';
  var d = document, root = d.documentElement;
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* Seasonal theme switcher (winter / spring / summer / fall + live weather Auto mode) */
  var SEASON_META = {
    winter: { name: 'Winter', color: '#0F5E8C' },
    spring: { name: 'Spring', color: '#157A54' },
    summer: { name: 'Summer', color: '#C47A0A' },
    fall:   { name: 'Fall',   color: '#B44B1E' }
  };
  function setCookie(k, v, days) {
    try {
      var exp = new Date(Date.now() + (days || 30) * 864e5).toUTCString();
      d.cookie = k + '=' + encodeURIComponent(v) + '; expires=' + exp + '; path=/; SameSite=Lax';
    } catch (_) {}
  }
  function getSeasonMode() {
    try {
      var sm = localStorage.getItem('nuahn-season-mode');
      if (sm === 'manual') return 'manual';
      if (!sm && localStorage.getItem('nuahn-season')) return 'manual';
      return 'auto';
    } catch (_) { return 'auto'; }
  }
  function syncSeasonUI(s) {
    var m = SEASON_META[s] || SEASON_META.winter;
    var mode = getSeasonMode();
    d.querySelectorAll('[data-season-label]').forEach(function (el) { el.textContent = m.name; });
    d.querySelectorAll('[data-season-dot]').forEach(function (el) { el.style.background = m.color; });
    d.querySelectorAll('[data-season-pick]').forEach(function (el) {
      var pk = el.getAttribute('data-season-pick');
      var active = (mode === 'auto') ? (pk === 'auto') : (pk === s);
      el.setAttribute('aria-current', active ? 'true' : 'false');
    });
    var meta = d.querySelector('meta[name="theme-color"]');
    if (meta && root.getAttribute('data-theme') !== 'dark') meta.setAttribute('content', m.color);
  }
  syncSeasonUI(root.getAttribute('data-season') || 'winter');
  function closePopover(el) {
    if (!el) return;
    el.classList.remove('is-open');
    if (el.hidePopover) { try { el.hidePopover(); } catch (_) {} }
  }
  function setSeason(pick) {
    var s = pick;
    var pop = d.getElementById('season-menu');
    closePopover(pop);
    if (pick === 'auto') {
      s = root.getAttribute('data-weather-season') || 'winter';
      try {
        localStorage.setItem('nuahn-season-mode', 'auto');
        localStorage.removeItem('nuahn-season');
      } catch (_) {}
      setCookie('nuahn_season_mode', 'auto', 30);
      setCookie('nuahn_season', '', -1);
    } else {
      if (!SEASON_META[s]) return;
      try {
        localStorage.setItem('nuahn-season-mode', 'manual');
        localStorage.setItem('nuahn-season', s);
      } catch (_) {}
      setCookie('nuahn_season_mode', 'manual', 30);
      setCookie('nuahn_season', s, 30);
    }
    root.setAttribute('data-season', s);
    syncSeasonUI(s);
    d.dispatchEvent(new CustomEvent('nuahn:season', { detail: s }));
  }
  window.nuahnSyncWeatherSeason = function (info) {
    if (!info || !SEASON_META[info.season]) return;
    var ws = info.season;
    var wm = SEASON_META[ws];
    root.setAttribute('data-weather-season', ws);
    d.querySelectorAll('[data-auto-season]').forEach(function (el) { el.setAttribute('data-auto-season', ws); });
    d.querySelectorAll('[data-auto-season-dot]').forEach(function (el) { el.style.background = wm.color; });
    d.querySelectorAll('[data-auto-season-sub]').forEach(function (el) {
      el.textContent = (info.temp !== null && info.temp !== undefined)
        ? (info.temp + '°C · ' + (info.label || wm.name) + ' → ' + wm.name)
        : ('Detected: ' + wm.name);
    });
    if (getSeasonMode() === 'auto') {
      root.setAttribute('data-season', ws);
      syncSeasonUI(ws);
      d.dispatchEvent(new CustomEvent('nuahn:season', { detail: ws }));
    }
  };

  /* Theme toggle (persists locally, cookie, and to the profile when signed in) */
  function syncThemeAria(t) {
    d.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-pressed', t === 'dark' ? 'true' : 'false');
    });
  }
  syncThemeAria(root.getAttribute('data-theme') || 'light');
  function setTheme(t) {
    root.setAttribute('data-theme', t);
    root.setAttribute('data-bs-theme', t);
    syncThemeAria(t);
    try { localStorage.setItem('nuahn-theme', t); } catch (_) {}
    setCookie('nuahn_theme', t, 365);
    var ep = d.body.getAttribute('data-theme-endpoint');
    if (ep && window.fetch) {
      var fd = new FormData();
      fd.append('theme', t);
      var csrf = d.body.getAttribute('data-csrf') || '';
      if (csrf) fd.append('_csrf', csrf);
      fetch(ep, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
    }
    var curSeason = SEASON_META[root.getAttribute('data-season')] || SEASON_META.winter;
    var meta = d.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', t === 'dark' ? '#08131E' : curSeason.color);
    d.dispatchEvent(new CustomEvent('nuahn:theme', { detail: t }));
  }
  var supportsNativePopover = typeof HTMLElement !== 'undefined' && 'showPopover' in HTMLElement.prototype;
  var lastSeasonBtn = null;
  var seasonMenuEl = d.getElementById('season-menu');
  function positionSeasonMenu(btn) {
    if (!seasonMenuEl || !btn) return;
    if (window.innerWidth <= 991.98) {
      seasonMenuEl.style.left = '';
      seasonMenuEl.style.top = '';
      seasonMenuEl.style.right = '';
      seasonMenuEl.style.bottom = '';
      return;
    }
    var r = btn.getBoundingClientRect();
    var w = seasonMenuEl.offsetWidth || 176;
    var h = seasonMenuEl.offsetHeight || 220;
    var left = r.right + 10;
    if (left + w > window.innerWidth - 12) {
      left = Math.max(12, r.left - w - 10);
    }
    var top = (r.top + h <= window.innerHeight - 12)
      ? Math.max(12, r.top - 4)
      : Math.max(12, Math.min(window.innerHeight - h - 12, r.bottom - h));
    seasonMenuEl.style.left = Math.round(left) + 'px';
    seasonMenuEl.style.top = Math.round(top) + 'px';
    seasonMenuEl.style.right = 'auto';
    seasonMenuEl.style.bottom = 'auto';
  }
  if (seasonMenuEl) {
    d.addEventListener('click', function (e) {
      var t = e.target && e.target.closest ? e.target.closest('[popovertarget="season-menu"]') : null;
      if (t) lastSeasonBtn = t;
    }, true);
    seasonMenuEl.addEventListener('beforetoggle', function (ev) {
      if (ev.newState === 'open' && lastSeasonBtn) {
        positionSeasonMenu(lastSeasonBtn);
      }
    });
    seasonMenuEl.addEventListener('toggle', function (ev) {
      if (ev.newState === 'open' && lastSeasonBtn) {
        positionSeasonMenu(lastSeasonBtn);
        requestAnimationFrame(function () { positionSeasonMenu(lastSeasonBtn); });
      }
    });
    window.addEventListener('scroll', function () {
      if (lastSeasonBtn && ((supportsNativePopover && seasonMenuEl.matches(':popover-open')) || seasonMenuEl.classList.contains('is-open'))) {
        positionSeasonMenu(lastSeasonBtn);
      }
    }, { passive: true });
    window.addEventListener('resize', function () {
      if (lastSeasonBtn && ((supportsNativePopover && seasonMenuEl.matches(':popover-open')) || seasonMenuEl.classList.contains('is-open'))) {
        positionSeasonMenu(lastSeasonBtn);
      }
    }, { passive: true });
  }
  d.addEventListener('click', function (e) {
    var seasonTrig = e.target.closest('[popovertarget="season-menu"]');
    if (seasonTrig) { lastSeasonBtn = seasonTrig; }
    if (!supportsNativePopover) {
      var pt = e.target.closest('[popovertarget]');
      if (pt) {
        var target = d.getElementById(pt.getAttribute('popovertarget'));
        if (target) {
          e.preventDefault();
          var wasOpen = target.classList.contains('is-open');
          d.querySelectorAll('.sheet.is-open').forEach(function (s) { s.classList.remove('is-open'); });
          if (!wasOpen) {
            target.classList.add('is-open');
            if (target === seasonMenuEl && lastSeasonBtn) positionSeasonMenu(lastSeasonBtn);
          }
          return;
        }
      } else if (!e.target.closest('.sheet')) {
        d.querySelectorAll('.sheet.is-open').forEach(function (s) { s.classList.remove('is-open'); });
      }
    }
    var sp = e.target.closest('[data-season-pick]');
    if (sp) {
      e.preventDefault();
      setSeason(sp.getAttribute('data-season-pick'));
      return;
    }
    var tgl = e.target.closest('[data-theme-toggle]');
    if (tgl) {
      e.preventDefault();
      var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      setTheme(next);
      return;
    }
    /* App-bar back button: go back in history when we came from this site */
    var back = e.target.closest('[data-back]');
    if (back && history.length > 1 && d.referrer && d.referrer.indexOf(location.origin) === 0) {
      e.preventDefault(); history.back(); return;
    }
    /* Password reveal (supports both SVG sprite <use> and inline Lucide SVGs) */
    var rv = e.target.closest('[data-reveal-for]');
    if (rv) {
      var inp = d.getElementById(rv.getAttribute('data-reveal-for'));
      if (inp) {
        var show = inp.type === 'password';
        inp.type = show ? 'text' : 'password';
        rv.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        rv.setAttribute('aria-pressed', show ? 'true' : 'false');
        var use = rv.querySelector('use');
        if (use) {
          use.setAttribute('href', use.getAttribute('href').replace(/#.*$/, show ? '#eye-slash' : '#eye'));
        } else {
          var svg = rv.querySelector('svg');
          if (svg) {
            svg.innerHTML = show
              ? '<path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/>'
              : '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>';
          }
        }
      }
      return;
    }
    /* Lazy mini maps inside job cards */
    var mt = e.target.closest('[data-map-toggle]');
    if (mt) {
      var id = mt.getAttribute('data-map-toggle');
      var frame = d.getElementById('mapframe' + id);
      if (!frame) return;
      var open = !frame.classList.contains('is-open');
      frame.classList.toggle('is-open', open);
      mt.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) window.nuWithMap(function () { window.lazyMap('map' + id); });
    }
  });

  /* Load Leaflet only when a map is first needed */
  var mapQueue = null;
  function loadScript(src, cb, errCb) {
    var s = d.createElement('script');
    s.src = src;
    s.onload = cb;
    s.onerror = function () { if (typeof errCb === 'function') errCb(); };
    d.head.appendChild(s);
  }
  window.nuWithMap = function (cb) {
    if (window.L && window.lazyMap) { cb(); return; }
    if (!mapQueue) {
      mapQueue = [];
      var a = {};
      try { a = JSON.parse(d.body.getAttribute('data-map-assets') || '{}'); } catch (_) {}
      if (!a.js) { mapQueue = null; return; }
      var css = d.createElement('link'); css.rel = 'stylesheet'; css.href = a.css; d.head.appendChild(css);
      var onFail = function () { mapQueue = null; };
      loadScript(a.js, function () {
        loadScript(a.helper, function () {
          var q = mapQueue || [];
          mapQueue = null;
          q.forEach(function (f) { f(); });
        }, onFail);
      }, onFail);
    }
    if (mapQueue) mapQueue.push(cb);
  };

  /* Elevate the top bar once the page scrolls */
  var nav = d.getElementById('topnav');
  if (nav) {
    var ticking = false;
    var onScroll = function () {
      if (ticking) return; ticking = true;
      requestAnimationFrame(function () { nav.classList.toggle('is-scrolled', window.scrollY > 4); ticking = false; });
    };
    window.addEventListener('scroll', onScroll, { passive: true }); onScroll();
  }

  /* Reveal-on-scroll */
  var items = d.querySelectorAll('[data-reveal]');
  if (!('IntersectionObserver' in window) || reduce) {
    items.forEach(function (el) { el.classList.add('is-in'); });
  } else {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); } });
    }, { rootMargin: '0px 0px -6% 0px', threshold: 0.06 });
    items.forEach(function (el) { io.observe(el); });
  }

  /* Count-up numbers, character counters, toasts, and image fallbacks (re-usable after SPA swaps) */
  function initDynamicWidgets(scope) {
    var rootEl = scope || d;
    rootEl.querySelectorAll('[data-count]').forEach(function (el) {
      if (el.dataset.countBound) return;
      el.dataset.countBound = '1';
      var end = parseFloat(el.getAttribute('data-count')) || 0;
      if (reduce || end <= 0) { el.textContent = end.toLocaleString(); return; }
      var start = null, dur = 900;
      function step(ts) {
        if (!start) start = ts;
        var p = Math.min((ts - start) / dur, 1), eased = 1 - Math.pow(1 - p, 3);
        el.textContent = Math.round(end * eased).toLocaleString();
        if (p < 1) requestAnimationFrame(step);
      }
      requestAnimationFrame(step);
    });

    rootEl.querySelectorAll('textarea[data-chars]').forEach(function (t) {
      var o = t.parentNode && t.parentNode.querySelector('[data-count-out]'); if (!o || t.dataset.charsBound) return;
      t.dataset.charsBound = '1'; t.addEventListener('input', function () { o.textContent = t.value.length; });
    });

    rootEl.querySelectorAll('.toast').forEach(function (t, i) {
      if (t.dataset.toastBound) return;
      t.dataset.toastBound = '1';
      setTimeout(function () { t.classList.add('is-leaving'); setTimeout(function () { t.remove(); }, 300); }, 4200 + i * 400);
    });

    rootEl.querySelectorAll('img[data-fallback]').forEach(function (img) {
      if (img.dataset.fallbackBound) return;
      img.dataset.fallbackBound = '1';
      function fail() { var p = img.parentNode; if (p) p.classList.add('is-broken'); }
      if (img.complete && img.naturalWidth === 0) fail(); else img.addEventListener('error', fail);
    });
  }
  initDynamicWidgets(d);

  /* Hover/touch prefetch for browsers without Speculation Rules (e.g. Safari) */
  var supportsSR = HTMLScriptElement.supports && HTMLScriptElement.supports('speculationrules');
  if (!supportsSR) {
    var done = {};
    var pre = function (e) {
      var a = e.target.closest && e.target.closest('a[href]');
      if (!a || a.hasAttribute('data-no-prefetch') || a.origin !== location.origin) return;
      var u = a.href.split('#')[0];
      if (done[u] || u === location.href.split('#')[0] || /logout|\/actions\//.test(u)) return;
      done[u] = 1;
      var l = d.createElement('link'); l.rel = 'prefetch'; l.href = u; d.head.appendChild(l);
    };
    d.addEventListener('mouseover', pre, { passive: true });
    d.addEventListener('touchstart', pre, { passive: true });
  }

  /* Close the account sheet after choosing an item */
  var menu = d.getElementById('user-menu');
  if (menu && menu.hidePopover) {
    menu.addEventListener('click', function (e) { if (e.target.closest('a')) { try { menu.hidePopover(); } catch (_) {} } });
  }

  /* Jawg Places autocomplete on homepage hero address bar */
  var heroAddr = d.querySelector('form.addr input[name="address"]');
  var mCfg = window.NUAHN_MAP_CFG || {};
  if (heroAddr && mCfg.jawg_token && window.fetch) {
    heroAddr.setAttribute('autocomplete', 'off');
    var wrap = heroAddr.closest('.addr__field');
    if (wrap) {
      wrap.style.position = 'relative';
      var box = d.createElement('div');
      box.className = 'mp__suggest mp__suggest--hero';
      box.hidden = true;
      wrap.appendChild(box);
      var hTimer = null;
      heroAddr.addEventListener('input', function () {
        clearTimeout(hTimer);
        var q = heroAddr.value.trim();
        if (q.length < 3) { box.hidden = true; box.innerHTML = ''; return; }
        hTimer = setTimeout(function () {
          fetch('https://api.jawg.io/places/v1/autocomplete?text=' + encodeURIComponent(q) + '&boundary.country=CA&size=5&access-token=' + encodeURIComponent(mCfg.jawg_token))
            .then(function (r) { return r.json(); })
            .then(function (res) {
              var feats = (res && res.features) || [];
              if (!feats.length || d.activeElement !== heroAddr) { box.hidden = true; return; }
              box.innerHTML = '';
              feats.forEach(function (f) {
                var lbl = f.properties && f.properties.label;
                if (!lbl) return;
                var b = d.createElement('button');
                b.type = 'button';
                b.className = 'mp__sug-item';
                b.textContent = lbl;
                b.addEventListener('mousedown', function (ev) {
                  ev.preventDefault();
                  heroAddr.value = lbl;
                  box.hidden = true;
                });
                box.appendChild(b);
              });
              box.hidden = !box.children.length;
            }).catch(function () {});
        }, 220);
      });
      heroAddr.addEventListener('blur', function () { setTimeout(function () { box.hidden = true; }, 160); });
    }
  }

  /* Sync homepage Local Weather card with user's saved location (and auto-season) */
  var homeWx = d.querySelector('[data-home-wx]');
  if (homeWx && window.fetch) {
    try {
      localStorage.removeItem('nuahn-wx-loc');
      var savedLoc = JSON.parse(localStorage.getItem('nuahn-wx-loc-v2') || 'null');
      var curCity = (homeWx.getAttribute('data-wx-city-cur') || '').trim();
      var wxApi = homeWx.getAttribute('data-wx-api');
      var wxSprite = homeWx.getAttribute('data-icon-sprite') || '';
      if (savedLoc && savedLoc.lat && savedLoc.lon && savedLoc.city && wxApi && savedLoc.city.toLowerCase() !== curCity.toLowerCase()) {
        var qs = new URLSearchParams({ lat: savedLoc.lat, lon: savedLoc.lon, city: savedLoc.city });
        fetch(wxApi + '?' + qs.toString(), { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (!res || !res.ok || !res.weather) return;
            var w = res.weather;
            var tEl = homeWx.querySelector('[data-home-wx-temp]');
            var xEl = homeWx.querySelector('[data-home-wx-text]');
            var cEl = homeWx.querySelector('[data-home-wx-city]');
            var dEl = homeWx.querySelector('[data-home-wx-detail]');
            var iEl = homeWx.querySelector('[data-home-wx-icon]');
            var pEl = homeWx.querySelector('[data-home-wx-pill]');
            var lEl = homeWx.querySelector('[data-home-wx-live]');
            if (tEl && w.now) tEl.textContent = Math.round(w.now.temp) + '°C';
            if (xEl && w.now) xEl.textContent = w.now.text || '';
            if (cEl) cEl.textContent = w.city || '';
            if (dEl && w.now) dEl.textContent = 'Feels like ' + Math.round(w.now.feels) + '°C';
            if (iEl && w.now && w.now.icon && wxSprite) {
              var safeIcon = String(w.now.icon).replace(/[^a-z0-9-]/gi, '');
              if (safeIcon) {
                var svg = d.createElementNS('http://www.w3.org/2000/svg', 'svg');
                svg.setAttribute('class', 'ic');
                svg.setAttribute('aria-hidden', 'true');
                svg.setAttribute('focusable', 'false');
                var use = d.createElementNS('http://www.w3.org/2000/svg', 'use');
                use.setAttribute('href', wxSprite + '#' + safeIcon);
                svg.appendChild(use);
                iEl.textContent = '';
                iEl.appendChild(svg);
              }
            }
            if (pEl) pEl.classList.toggle('is-live', !!w.live);
            if (lEl) lEl.textContent = w.live ? 'Live' : 'Forecast';
            if (res.season && window.nuahnSyncWeatherSeason) window.nuahnSyncWeatherSeason(res.season);
          }).catch(function () {});
      }
    } catch (_) {}
  }

  /* Global sculpted custom dropdown enhancer for all <select> elements with WAI-ARIA Listbox keyboard navigation */
  var activeNuSel = null;
  var nuSelMenu = d.createElement('div');
  nuSelMenu.id = 'nu-select-listbox';
  nuSelMenu.className = 'nu-select-menu';
  nuSelMenu.setAttribute('role', 'listbox');
  nuSelMenu.hidden = true;
  d.body.appendChild(nuSelMenu);

  var CHEV_SVG = '<svg class="nu-select__chev" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
  var CHECK_SVG = '<svg class="nu-select-opt__chk" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';

  function getEnabledMenuOpts() {
    return Array.prototype.slice.call(nuSelMenu.querySelectorAll('.nu-select-opt:not([disabled])'));
  }

  function focusMenuOpt(item) {
    if (!item || !activeNuSel) return;
    item.focus();
    if (item.id) activeNuSel.btn.setAttribute('aria-activedescendant', item.id);
    if (item.scrollIntoView) item.scrollIntoView({ block: 'nearest' });
  }

  function closeNuSelect() {
    if (!activeNuSel) return;
    activeNuSel.wrap.classList.remove('is-open');
    activeNuSel.btn.setAttribute('aria-expanded', 'false');
    activeNuSel.btn.removeAttribute('aria-activedescendant');
    nuSelMenu.hidden = true;
    nuSelMenu.classList.remove('is-open');
    activeNuSel = null;
  }

  function positionNuMenu() {
    if (!activeNuSel || nuSelMenu.hidden) return;
    var r = activeNuSel.btn.getBoundingClientRect();
    var w = Math.max(Math.round(r.width), 200);
    if (w > window.innerWidth - 24) w = window.innerWidth - 24;
    nuSelMenu.style.minWidth = w + 'px';
    nuSelMenu.style.maxWidth = Math.min(340, window.innerWidth - 24) + 'px';
    var mh = nuSelMenu.offsetHeight || 240;
    var left = Math.max(12, Math.min(r.left, window.innerWidth - w - 12));
    var spaceBelow = window.innerHeight - r.bottom - 12;
    var top = (spaceBelow >= Math.min(mh, 180) || spaceBelow >= r.top)
      ? Math.min(window.innerHeight - mh - 12, r.bottom + 8)
      : Math.max(12, r.top - mh - 8);
    nuSelMenu.style.left = Math.round(left) + 'px';
    nuSelMenu.style.top = Math.round(Math.max(12, top)) + 'px';
  }

  function openNuSelect(ctx, focusFirst) {
    if (activeNuSel === ctx) { closeNuSelect(); return; }
    closeNuSelect();
    activeNuSel = ctx;
    nuSelMenu.innerHTML = '';
    var opts = ctx.sel.options;
    for (var i = 0; i < opts.length; i++) {
      (function (o, idx) {
        if (o.hidden) return;
        var item = d.createElement('button');
        item.type = 'button';
        item.id = 'nu-sel-opt-' + idx;
        item.className = 'nu-select-opt' + (idx === ctx.sel.selectedIndex ? ' is-selected' : '');
        item.setAttribute('role', 'option');
        item.setAttribute('aria-selected', idx === ctx.sel.selectedIndex ? 'true' : 'false');
        if (o.disabled) item.disabled = true;
        var lbl = d.createElement('span');
        lbl.className = 'nu-select-opt__lbl';
        lbl.textContent = o.textContent;
        item.appendChild(lbl);
        if (idx === ctx.sel.selectedIndex) {
          item.insertAdjacentHTML('beforeend', CHECK_SVG);
        }
        item.addEventListener('click', function (ev) {
          ev.preventDefault();
          ev.stopPropagation();
          if (o.disabled) return;
          ctx.sel.selectedIndex = idx;
          ctx.sync();
          ctx.sel.dispatchEvent(new Event('input', { bubbles: true }));
          ctx.sel.dispatchEvent(new Event('change', { bubbles: true }));
          closeNuSelect();
          ctx.btn.focus();
        });
        nuSelMenu.appendChild(item);
      })(opts[i], i);
    }
    ctx.wrap.classList.add('is-open');
    ctx.btn.setAttribute('aria-expanded', 'true');
    nuSelMenu.hidden = false;
    positionNuMenu();
    requestAnimationFrame(function () {
      positionNuMenu();
      nuSelMenu.classList.add('is-open');
      var selEl = nuSelMenu.querySelector('.is-selected:not([disabled])') || getEnabledMenuOpts()[0];
      if (focusFirst && selEl) focusMenuOpt(selEl);
      else if (selEl && selEl.scrollIntoView) selEl.scrollIntoView({ block: 'nearest' });
    });
  }

  var nuSelectUid = 0;
  function enhanceOneSelect(sel) {
    if (!sel || sel.multiple || sel.size > 1 || sel.hasAttribute('data-native-select') || sel.getAttribute('data-nu-enhanced') === '1') return;
    // Keep native selects inside top-layer dialogs/popovers so options are never hidden behind them
    if (sel.closest('dialog, [popover]')) return;
    sel.setAttribute('data-nu-enhanced', '1');
    sel.classList.add('nu-native-select');

    var wrap = d.createElement('div');
    wrap.className = 'nu-select' + (sel.closest('.nu-v4-search__seg') ? ' nu-select--inline' : '');
    if (sel.disabled) wrap.classList.add('is-disabled');

    var btn = d.createElement('button');
    btn.type = 'button';
    btn.className = 'nu-select__btn';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    btn.setAttribute('aria-controls', 'nu-select-listbox');
    if (sel.getAttribute('aria-label')) btn.setAttribute('aria-label', sel.getAttribute('aria-label'));
    if (sel.disabled) btn.disabled = true;

    var valSpan = d.createElement('span');
    valSpan.className = 'nu-select__val';
    valSpan.id = 'nu-sel-val-' + (++nuSelectUid);
    btn.appendChild(valSpan);
    btn.insertAdjacentHTML('beforeend', CHEV_SVG);

    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    wrap.appendChild(btn);

    // Forward <label for="selectId"> focus and accessible name onto the visible trigger button
    if (sel.id) {
      sel.addEventListener('focus', function () { btn.focus(); });
      var extLabel = d.querySelector('label[for="' + sel.id.replace(/"/g, '\\"') + '"]');
      if (extLabel) {
        if (!extLabel.id) extLabel.id = 'nu-sel-lbl-' + (++nuSelectUid);
        if (!btn.getAttribute('aria-label')) {
          btn.setAttribute('aria-labelledby', extLabel.id + ' ' + valSpan.id);
        }
        extLabel.addEventListener('click', function (ev) {
          ev.preventDefault();
          btn.focus();
        });
      }
    }

    function sync() {
      var opt = sel.options[sel.selectedIndex];
      valSpan.textContent = opt ? opt.textContent : '';
      btn.disabled = !!sel.disabled;
      wrap.classList.toggle('is-disabled', !!sel.disabled);
    }
    sync();
    sel._nuSync = sync;
    sel.addEventListener('change', sync);

    var ctx = { sel: sel, wrap: wrap, btn: btn, sync: sync };
    btn.addEventListener('click', function (ev) {
      ev.preventDefault();
      ev.stopPropagation();
      if (!sel.disabled) openNuSelect(ctx, false);
    });
    btn.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp' || ev.key === 'Enter' || ev.key === ' ') {
        ev.preventDefault();
        if (activeNuSel !== ctx) openNuSelect(ctx, true);
      }
    });
  }

  window.nuEnhanceSelects = function (scope) {
    (scope || d).querySelectorAll('select:not([multiple]):not([data-native-select]):not([data-nu-enhanced])').forEach(enhanceOneSelect);
  };
  window.nuEnhanceSelects(d);

  d.addEventListener('click', function (ev) {
    if (!activeNuSel) return;
    if (!nuSelMenu.contains(ev.target) && !activeNuSel.wrap.contains(ev.target)) {
      closeNuSelect();
    }
  });
  d.addEventListener('keydown', function (ev) {
    if (!activeNuSel) return;
    var items = getEnabledMenuOpts();
    if (ev.key === 'Escape') {
      var b = activeNuSel.btn;
      closeNuSelect();
      if (b) b.focus();
      return;
    }
    if (!items.length) return;
    var idx = items.indexOf(d.activeElement);
    if (ev.key === 'ArrowDown') {
      ev.preventDefault();
      focusMenuOpt(items[idx < 0 ? 0 : (idx + 1) % items.length]);
    } else if (ev.key === 'ArrowUp') {
      ev.preventDefault();
      focusMenuOpt(items[idx <= 0 ? items.length - 1 : idx - 1]);
    } else if (ev.key === 'Home') {
      ev.preventDefault();
      focusMenuOpt(items[0]);
    } else if (ev.key === 'End') {
      ev.preventDefault();
      focusMenuOpt(items[items.length - 1]);
    } else if (ev.key === 'Tab') {
      closeNuSelect();
    } else if (ev.key.length === 1 && !ev.ctrlKey && !ev.metaKey && !ev.altKey) {
      var ch = ev.key.toLowerCase();
      var start = idx >= 0 ? idx + 1 : 0;
      for (var k = 0; k < items.length; k++) {
        var cand = items[(start + k) % items.length];
        if ((cand.textContent || '').trim().toLowerCase().indexOf(ch) === 0) {
          focusMenuOpt(cand);
          break;
        }
      }
    }
  });
  window.addEventListener('resize', positionNuMenu, { passive: true });
  window.addEventListener('scroll', positionNuMenu, { passive: true });

  /* Google reCAPTCHA v3 auto-execution on protected forms */
  var rcMeta = d.querySelector('meta[name="recaptcha-site-key"]');
  var rcSiteKey = rcMeta ? (rcMeta.getAttribute('content') || '').trim() : '';
  window.nuRecaptchaToken = function (action) {
    return new Promise(function (resolve) {
      if (!rcSiteKey) { resolve(''); return; }
      var started = Date.now();
      function run() {
        if (typeof window.grecaptcha !== 'undefined' && typeof window.grecaptcha.ready === 'function') {
          try {
            window.grecaptcha.ready(function () {
              window.grecaptcha.execute(rcSiteKey, { action: action || 'submit' })
                .then(function (tok) { resolve(tok || ''); })
                .catch(function () { resolve(''); });
            });
          } catch (_) { resolve(''); }
          return;
        }
        if (Date.now() - started >= 4000) { resolve(''); return; }
        setTimeout(run, 100);
      }
      run();
    });
  };
  if (rcSiteKey) {
    d.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented) return;
      var form = ev.target;
      if (!form || form.tagName !== 'FORM') return;
      var tokInput = form.querySelector('input[name="g-recaptcha-response"]');
      if (!tokInput) return;
      if (form.dataset.nuRcReady === '1') {
        delete form.dataset.nuRcReady;
        return;
      }
      ev.preventDefault();
      if (form.dataset.nuRcPending === '1') return;
      form.dataset.nuRcPending = '1';
      var submitter = ev.submitter || null;
      var actInput = form.querySelector('input[name="recaptcha_action"]');
      var action = (actInput && actInput.value) ? actInput.value : 'submit';
      window.nuRecaptchaToken(action).then(function (tok) {
        delete form.dataset.nuRcPending;
        tokInput.value = tok;
        form.dataset.nuRcReady = '1';
        if (submitter && !submitter.disabled && form.contains(submitter) && form.requestSubmit) {
          try {
            form.requestSubmit(submitter);
            return;
          } catch (_) {}
        }
        HTMLFormElement.prototype.submit.call(form);
      }).catch(function () {
        delete form.dataset.nuRcPending;
      });
    });
  }

  /* ========================================================================
     SEAMLESS ROLE SPA ROUTER (Client / Provider / Admin Workspaces)
     Swaps [data-nu-spa-grid] in place when navigating between pages inside
     the same role shell, keeping topbar, segmented tabs & icon rail intact.
     Automatically falls back to full navigation if the target page requires
     new external libraries or inline page scripts (e.g. Chart.js / Leaflet).
     ======================================================================== */
  (function initWorkspaceSPA() {
    var shell = d.querySelector('section.nu-dash-shell[data-nu-workspace]');
    if (!shell) return;

    /* Dedicated sidebar extend / retract (minimal icon-rail mode) */
    var toggleBtn = shell.querySelector('[data-ws-toggle]');
    function syncToggleA11y() {
      if (!toggleBtn) return;
      var collapsed = d.documentElement.getAttribute('data-ws-collapsed') === '1';
      toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      toggleBtn.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
      toggleBtn.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
    }
    syncToggleA11y();
    if (toggleBtn) {
      toggleBtn.addEventListener('click', function () {
        var next = d.documentElement.getAttribute('data-ws-collapsed') === '1' ? '0' : '1';
        if (next === '1') d.documentElement.setAttribute('data-ws-collapsed', '1');
        else d.documentElement.removeAttribute('data-ws-collapsed');
        try { localStorage.setItem('nuahn-ws-collapsed', next); } catch (_) {}
        syncToggleA11y();
      });
    }

    if (!window.fetch || !window.DOMParser || !window.history || !history.pushState) return;
    var activeRole = shell.getAttribute('data-nu-workspace');
    var busy = false;

    function loadedSrcSet(doc) {
      var s = new Set();
      doc.querySelectorAll('script[src]').forEach(function (el) {
        var src = el.getAttribute('src') || '';
        if (src) s.add(src.split('?')[0]);
      });
      return s;
    }

    function hasPageInlineScripts(doc) {
      var found = false;
      doc.querySelectorAll('body script:not([src])').forEach(function (el) {
        var txt = (el.textContent || '').trim();
        if (!txt) return;
        // Ignore harmless preview-switcher helper if injected
        if (txt.indexOf('nuPreviewBar') !== -1 || txt.indexOf('preview_role') !== -1) return;
        found = true;
      });
      return found;
    }

    function syncActiveChrome(newActive, newDoc) {
      shell.setAttribute('data-nu-active', newActive);
      var activeLabel = '';
      shell.querySelectorAll('.nu-ws__side a[data-ws-tab], .nu-dash-seg a[data-ws-tab], .nu-dash-rail a[data-ws-tab]').forEach(function (a) {
        var on = a.getAttribute('data-ws-tab') === newActive;
        a.classList.toggle('is-on', on);
        if (on) {
          a.setAttribute('aria-current', 'page');
          if (!activeLabel && a.getAttribute('data-ws-label')) activeLabel = a.getAttribute('data-ws-label');
        } else {
          a.removeAttribute('aria-current');
        }
      });
      var crumbEl = shell.querySelector('[data-nu-ws-title]');
      var nextCrumb = newDoc.querySelector('[data-nu-ws-title]');
      if (crumbEl) {
        crumbEl.textContent = (nextCrumb && nextCrumb.textContent) ? nextCrumb.textContent : (activeLabel || crumbEl.textContent);
      }
      // Sync mobile appbar title, header bell badge, sidebar badges, topnav & mobile tabbar
      var curTitle = d.querySelector('.appbar-title');
      var nextTitle = newDoc.querySelector('.appbar-title');
      if (curTitle && nextTitle) curTitle.textContent = nextTitle.textContent;
      var curNotif = d.querySelector('.nu-notif-wrap');
      var nextNotif = newDoc.querySelector('.nu-notif-wrap');
      if (curNotif && nextNotif) curNotif.innerHTML = nextNotif.innerHTML;
      var curSideNav = shell.querySelector('.nu-ws__side-nav');
      var nextSideNav = newDoc.querySelector('.nu-ws__side-nav');
      if (curSideNav && nextSideNav) curSideNav.innerHTML = nextSideNav.innerHTML;
      var curTop = d.querySelector('.topnav .navlinks');
      var nextTop = newDoc.querySelector('.topnav .navlinks');
      if (curTop && nextTop) curTop.innerHTML = nextTop.innerHTML;
      var curTab = d.querySelector('.tabbar');
      var nextTab = newDoc.querySelector('.tabbar');
      if (curTab && nextTab) curTab.innerHTML = nextTab.innerHTML;
    }

    function navigate(url, push) {
      if (busy) return;
      var curGrid = shell.querySelector('[data-nu-spa-grid]');
      var curBody = shell.querySelector('[data-nu-spa-body]');
      if (!curGrid || !curBody) { window.location.href = url; return; }
      busy = true;
      curBody.classList.add('is-swapping');

      fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'NuahnSPA' } })
        .then(function (res) {
          if (!res.ok || (res.headers.get('content-type') || '').indexOf('text/html') === -1) {
            throw new Error('non-html');
          }
          return res.text().then(function (html) { return { html: html, finalUrl: res.url || url }; });
        })
        .then(function (payload) {
          var parser = new DOMParser();
          var nextDoc = parser.parseFromString(payload.html, 'text/html');
          var nextShell = nextDoc.querySelector('section.nu-dash-shell[data-nu-workspace]');
          if (!nextShell || nextShell.getAttribute('data-nu-workspace') !== activeRole) {
            throw new Error('different-shell');
          }
          // Fall back cleanly if target page loads new external scripts or inline widgets
          var curSrcs = loadedSrcSet(d);
          var nextSrcs = loadedSrcSet(nextDoc);
          var needsNewScript = false;
          nextSrcs.forEach(function (src) { if (!curSrcs.has(src)) needsNewScript = true; });
          if (needsNewScript || hasPageInlineScripts(nextDoc)) {
            throw new Error('needs-full-init');
          }

          var nextGrid = nextShell.querySelector('[data-nu-spa-grid]');
          if (!nextGrid) throw new Error('no-grid');

          closeNuSelect(false);
          curGrid.replaceWith(d.importNode(nextGrid, true));
          d.title = nextDoc.title || d.title;
          if (nextDoc.body) {
            d.body.className = nextDoc.body.className;
            var nextMapAssets = nextDoc.body.getAttribute('data-map-assets');
            if (nextMapAssets) d.body.setAttribute('data-map-assets', nextMapAssets);
            else d.body.removeAttribute('data-map-assets');
          }
          syncActiveChrome(nextShell.getAttribute('data-nu-active') || '', nextDoc);

          // Surface any flash toasts returned by the destination page
          var nextToasts = nextDoc.querySelector('.toasts');
          if (nextToasts) {
            var existingToasts = d.querySelector('.toasts');
            if (existingToasts) existingToasts.remove();
            var importedToasts = d.importNode(nextToasts, true);
            d.body.appendChild(importedToasts);
            initDynamicWidgets(importedToasts);
          }

          lastHrefNoHash = payload.finalUrl.split('#')[0];
          if (push) history.pushState({ nuSpa: true, url: payload.finalUrl }, '', payload.finalUrl);
          // Re-enhance custom selects, dynamic widgets, and page components inside swapped workspace content
          if (typeof window.nuEnhanceSelects === 'function') window.nuEnhanceSelects(shell);
          initDynamicWidgets(shell);
          if (typeof window.nuInitPay === 'function' && d.getElementById('pay-root')) window.nuInitPay();
          if (typeof window.nuInitMapPickers === 'function' && shell.querySelector('[data-map-picker]')) window.nuInitMapPickers();
          if (typeof window.nuInitMiniMaps === 'function' && shell.querySelector('[data-nu-minimap]')) window.nuInitMiniMaps();
          shell.querySelectorAll('[data-reveal]').forEach(function (el) { el.classList.add('is-in'); });
          window.scrollTo({ top: 0, behavior: 'smooth' });
          busy = false;
        })
        .catch(function () {
          busy = false;
          window.location.href = url;
        });
    }

    d.addEventListener('click', function (ev) {
      if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
      var a = ev.target.closest('a[data-spa-link], .nu-ws__side a, .nu-dash-rail a, .nu-dash-seg a');
      if (!a || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-no-prefetch')) return;
      var href = a.getAttribute('href') || '';
      if (!href || href.charAt(0) === '#' || href.indexOf('mailto:') === 0 || href.indexOf('tel:') === 0) return;
      var u;
      try { u = new URL(a.href, window.location.href); } catch (_) { return; }
      if (u.origin !== window.location.origin) return;
      if (u.pathname === window.location.pathname && u.search === window.location.search && u.hash) return;
      ev.preventDefault();
      navigate(u.href, true);
    });

    var lastHrefNoHash = window.location.href.split('#')[0];
    window.addEventListener('popstate', function () {
      var curNoHash = window.location.href.split('#')[0];
      if (curNoHash === lastHrefNoHash) return;
      lastHrefNoHash = curNoHash;
      navigate(window.location.href, false);
    });
  })();
})();
