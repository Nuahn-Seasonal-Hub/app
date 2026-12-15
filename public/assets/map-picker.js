/* Property / location picker — powered by Google Maps (primary) with Jawg Maps fallback (window.NuahnMapProvider in assets/js/map.js). */
(function () {
  'use strict';

  function initPickers() {
    var P = window.NuahnMapProvider || null;
    document.querySelectorAll('[data-map-picker]').forEach(function (root) {
      if (root._mpBound) return;
      root._mpBound = true;

      var mapEl = root.querySelector('[data-mp-map]');
      var pin = root.querySelector('[data-mp-pin]');
      var addr = root.querySelector('[data-mp-addr]');
      var suggest = root.querySelector('[data-mp-suggest]');
      var msg = root.querySelector('[data-mp-text]');
      var iLat = root.querySelector('[data-mp-lat]');
      var iLng = root.querySelector('[data-mp-lng]');
      var card = root.querySelector('[data-mp-card]');
      var cardTitle = root.querySelector('[data-mp-card-title]');
      var cardSub = root.querySelector('[data-mp-card-sub]');
      var viewBtns = root.querySelectorAll('[data-mp-view]');
      var lat = parseFloat(root.dataset.lat) || 53.5461;
      var lng = parseFloat(root.dataset.lng) || -113.4938;
      var api = null;

      function updateCard(fullAddress) {
        if (!card || !cardTitle || !cardSub) return;
        var txt = String(fullAddress || '').trim();
        if (!txt) { card.hidden = true; return; }
        var parts = txt.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
        if (parts.length >= 2) {
          cardTitle.textContent = parts[0] + ', ' + parts[1];
          cardSub.textContent = parts.slice(2).join(', ') || 'Drag pin onto your exact driveway if needed';
        } else {
          cardTitle.textContent = txt;
          cardSub.textContent = 'Drag pin onto your exact driveway if needed';
        }
        card.hidden = false;
      }

      function setViewMode(mode) {
        var m = mode === 'street' ? 'street' : 'satellite';
        viewBtns.forEach(function (b) {
          var on = b.getAttribute('data-mp-view') === m;
          b.classList.toggle('is-active', on);
          b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        if (api && typeof api.setViewMode === 'function') api.setViewMode(m);
      }

      viewBtns.forEach(function (b) {
        b.addEventListener('click', function () {
          setViewMode(b.getAttribute('data-mp-view'));
        });
      });

      function emit() {
        root.dispatchEvent(new CustomEvent('mp:change', {
          bubbles: true,
          detail: { lat: lat, lng: lng, address: addr.value }
        }));
      }

      function place(la, ln, quiet, zoom) {
        lat = la; lng = ln;
        iLat.value = la.toFixed(6);
        iLng.value = ln.toFixed(6);
        if (api && api.setPosition) api.setPosition(la, ln, zoom);
        if (!quiet) emit();
      }

      function settle(fromPin) {
        msg.textContent = 'Pin set at ' + lat.toFixed(4) + ', ' + lng.toFixed(4) + '.';
        if (fromPin && P && P.reverse) {
          P.reverse(lat, lng).then(function (t) {
            if (t) {
              addr.value = t;
              updateCard(t);
              msg.textContent = 'Selected: ' + t;
              emit();
            }
          });
        }
      }

      if (P && P.mount) {
        if (pin) pin.hidden = true;
        api = P.mount(mapEl, {
          lat: lat,
          lng: lng,
          onMove: function (a, b) {
            lat = a; lng = b;
            iLat.value = a.toFixed(6);
            iLng.value = b.toFixed(6);
            emit();
            settle(true);
          }
        });
      }

      place(lat, lng, true);

      // If an address was pre-filled (e.g. from homepage search or saved profile), center the aerial house snapshot on it
      if (addr.value.trim()) {
        updateCard(addr.value.trim());
        if (P && P.geocode) {
          P.geocode(addr.value.trim()).then(function (r) {
            if (r) {
              if (r.label) updateCard(r.label);
              setViewMode('satellite');
              place(r.lat, r.lng, true, 20);
            }
          });
        }
      }

      function hideSuggest() {
        if (suggest) { suggest.hidden = true; suggest.innerHTML = ''; }
      }

      // Live Jawg Places autocomplete while typing (sequenced to prevent stale overwrites)
      var debTimer = null;
      var acSeq = 0;
      var activeSugIdx = -1;
      function setActiveSug(idx) {
        if (!suggest) return;
        var opts = suggest.querySelectorAll('.mp__sug-item');
        if (!opts.length) { activeSugIdx = -1; return; }
        activeSugIdx = (idx + opts.length) % opts.length;
        opts.forEach(function (el, i) { el.setAttribute('aria-selected', i === activeSugIdx ? 'true' : 'false'); });
      }
      function pickSuggestion(it) {
        addr.value = it.label;
        addr.removeAttribute('aria-invalid');
        hideSuggest();
        activeSugIdx = -1;
        updateCard(it.label);
        setViewMode('satellite');
        if (typeof it.lat === 'number' && typeof it.lng === 'number' && !isNaN(it.lat) && !isNaN(it.lng)) {
          place(it.lat, it.lng, false, 20);
          msg.textContent = 'House snapshot pinned: ' + it.label;
          return;
        }
        msg.textContent = 'Loading aerial house snapshot…';
        var resolver = (P && typeof P.resolvePlace === 'function') ? P.resolvePlace(it) : (P && P.geocode ? P.geocode(it.label) : Promise.resolve(null));
        resolver.then(function (r) {
          if (r && !isNaN(r.lat) && !isNaN(r.lng)) {
            if (r.label) { addr.value = r.label; updateCard(r.label); }
            place(r.lat, r.lng, false, 20);
            msg.textContent = 'House snapshot pinned: ' + (r.label || it.label);
          } else {
            msg.textContent = 'Could not locate that exact address — click the map to drop a pin.';
          }
        }).catch(function () {
          msg.textContent = 'Could not locate that exact address — click the map to drop a pin.';
        });
      }
      addr.addEventListener('input', function () {
        clearTimeout(debTimer);
        var v = addr.value.trim();
        if (!suggest || !P || !P.autocomplete || v.length < 3) { hideSuggest(); activeSugIdx = -1; return; }
        var mySeq = ++acSeq;
        debTimer = setTimeout(function () {
          P.autocomplete(v).then(function (items) {
            if (mySeq !== acSeq) return;
            if (!items || !items.length || document.activeElement !== addr) { hideSuggest(); activeSugIdx = -1; return; }
            suggest.innerHTML = '';
            activeSugIdx = -1;
            items.forEach(function (it) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'mp__sug-item';
              b.setAttribute('role', 'option');
              b.setAttribute('aria-selected', 'false');
              b.textContent = it.label;
              b._mpItem = it;
              b.addEventListener('mousedown', function (ev) {
                ev.preventDefault();
                pickSuggestion(it);
              });
              suggest.appendChild(b);
            });
            suggest.hidden = false;
          }).catch(function () {});
        }, 280);
      });

      addr.addEventListener('blur', function () { setTimeout(hideSuggest, 160); });

      function find() {
        hideSuggest();
        var t = addr.value.trim();
        if (!t) { msg.textContent = 'Type a street address first.'; addr.focus(); return; }
        msg.textContent = 'Searching address…';
        if (P && P.geocode) {
          P.geocode(t).then(function (r) {
            if (r) {
              if (r.label) addr.value = r.label;
              addr.removeAttribute('aria-invalid');
              updateCard(r.label || t);
              setViewMode('satellite');
              place(r.lat, r.lng, false, 20);
              msg.textContent = 'House found. Drag the pin onto your exact driveway if needed.';
            } else {
              msg.textContent = 'Could not find that exact address — try adding city/province or click the map.';
            }
          }).catch(function () {
            msg.textContent = 'Address search failed. Please try again or click the map.';
          });
        } else {
          msg.textContent = 'Address search is unavailable right now. Click the map to drop a pin.';
        }
      }

      var findBtn = root.querySelector('[data-mp-find]');
      if (findBtn) findBtn.addEventListener('click', find);
      addr.addEventListener('keydown', function (e) {
        if (suggest && !suggest.hidden) {
          var opts = suggest.querySelectorAll('.mp__sug-item');
          if (e.key === 'ArrowDown' && opts.length) { e.preventDefault(); setActiveSug(activeSugIdx + 1); return; }
          if (e.key === 'ArrowUp' && opts.length) { e.preventDefault(); setActiveSug(activeSugIdx <= 0 ? opts.length - 1 : activeSugIdx - 1); return; }
          if (e.key === 'Enter' && activeSugIdx >= 0 && opts[activeSugIdx] && opts[activeSugIdx]._mpItem) {
            e.preventDefault();
            pickSuggestion(opts[activeSugIdx]._mpItem);
            return;
          }
        }
        if (e.key === 'Enter') { e.preventDefault(); find(); }
        if (e.key === 'Escape') { hideSuggest(); activeSugIdx = -1; }
      });
      addr.addEventListener('change', emit);

      var locBtn = root.querySelector('[data-mp-locate]');
      if (locBtn) {
        locBtn.addEventListener('click', function () {
          hideSuggest();
          msg.textContent = 'Finding your current location…';
          if (!navigator.geolocation) {
            msg.textContent = 'Browser geolocation is unavailable. Type your street address above.';
            return;
          }
          navigator.geolocation.getCurrentPosition(function (pos) {
            var la = pos.coords.latitude, ln = pos.coords.longitude;
            setViewMode('satellite');
            place(la, ln, false, 20);
            msg.textContent = 'Moved pin to your current location.';
            if (P && P.reverse) {
              P.reverse(la, ln).then(function (label) {
                if (label) {
                  addr.value = label;
                  addr.removeAttribute('aria-invalid');
                  updateCard(label);
                  msg.textContent = 'Current location: ' + label;
                  emit();
                }
              });
            } else if (!addr.value.trim()) {
              addr.value = la.toFixed(5) + ', ' + ln.toFixed(5);
              emit();
            }
          }, function () {
            msg.textContent = 'Location permission denied. Type your address above or click on the map.';
          }, { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 });
        });
      }
    });
  }

  window.nuInitMapPickers = initPickers;
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPickers);
  } else {
    initPickers();
  }
}());
