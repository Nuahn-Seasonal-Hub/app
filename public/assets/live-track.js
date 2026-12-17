/* public/assets/live-track.js
 * Uber-style live provider en-route tracking on public/track.php:
 *  - Dual map engine: Google Maps JS API (AdvancedMarkerElement + Polyline) primary, Jawg/Leaflet fallback
 *  - Smooth requestAnimationFrame interpolation of vehicle position & compass heading
 *  - Real-time ETA, local arrival clock time, distance, and staleness indicators
 *  - Provider GPS broadcaster (watchPosition) with explicit, revocable Pause/Resume consent controls
 */
(function () {
  'use strict';

  // Pure-JS Google Encoded Polyline Algorithm Format decoder (works on both Google Maps and Leaflet)
  function decodePolyline(str) {
    if (!str || typeof str !== 'string') return [];
    var index = 0, lat = 0, lng = 0, pts = [];
    while (index < str.length) {
      var b, shift = 0, result = 0;
      do {
        b = str.charCodeAt(index++) - 63;
        result |= (b & 0x1f) << shift;
        shift += 5;
      } while (b >= 0x20 && index < str.length);
      lat += (result & 1) ? ~(result >> 1) : (result >> 1);

      shift = 0; result = 0;
      do {
        b = str.charCodeAt(index++) - 63;
        result |= (b & 0x1f) << shift;
        shift += 5;
      } while (b >= 0x20 && index < str.length);
      lng += (result & 1) ? ~(result >> 1) : (result >> 1);

      pts.push({ lat: lat / 1e5, lng: lng / 1e5 });
    }
    return pts;
  }

  function haversineMeters(aLat, aLng, bLat, bLng) {
    var R = 6371000;
    var toRad = Math.PI / 180;
    var dLat = (bLat - aLat) * toRad;
    var dLng = (bLng - aLng) * toRad;
    var s1 = Math.sin(dLat / 2);
    var s2 = Math.sin(dLng / 2);
    var a = s1 * s1 + Math.cos(aLat * toRad) * Math.cos(bLat * toRad) * s2 * s2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(a)));
  }

  function lerpAngle(fromDeg, toDeg, t) {
    var diff = ((toDeg - fromDeg + 540) % 360) - 180;
    return (fromDeg + diff * t + 360) % 360;
  }

  function formatArrivalClock(iso) {
    if (!iso) return '';
    try {
      var d = new Date(iso);
      if (isNaN(d.getTime())) return '';
      return d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
    } catch (_) {
      return '';
    }
  }

  function buildHomePinHtml() {
    return '<div class="home-marker" title="Job property"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8.7 1.5a1 1 0 0 0-1.4 0L.6 8.1a.5.5 0 0 0 .7.7L2 8.2v5.3A1.5 1.5 0 0 0 3.5 15h9a1.5 1.5 0 0 0 1.5-1.5V8.2l.6.6a.5.5 0 0 0 .7-.7z"/></svg></div>';
  }

  function buildVehicleEl() {
    var wrap = document.createElement('div');
    wrap.className = 'veh-marker veh-marker--live';
    wrap.setAttribute('aria-label', 'Provider live location');
    wrap.innerHTML =
      '<span class="veh-marker__pulse" aria-hidden="true"></span>' +
      '<span class="veh-marker__arrow" aria-hidden="true">' +
        '<svg viewBox="0 0 24 24"><path d="M12 2L4.5 20.3l.7.7L12 18l6.8 3 .7-.7z"/></svg>' +
      '</span>';
    return wrap;
  }

  function initLiveTracker() {
    var mapEl = document.getElementById('trk-map');
    if (!mapEl || mapEl._nuLiveBound) return;
    mapEl._nuLiveBound = true;

    var home = null;
    try { home = JSON.parse(mapEl.dataset.home || 'null'); } catch (_) {}
    if (!Array.isArray(home) || home.length < 2) return;

    var destLat = Number(home[0]);
    var destLng = Number(home[1]);
    var taskId = parseInt(mapEl.dataset.taskId || '0', 10);
    var status = String(mapEl.dataset.status || '');
    var role = String(mapEl.dataset.role || 'client'); // client | contractor | staff
    var apiUrl = String(mapEl.dataset.apiUrl || 'track_api.php');
    var csrf = String(mapEl.dataset.csrf || document.body.getAttribute('data-csrf') || '');
    var initialSnap = null;
    try { initialSnap = JSON.parse(mapEl.dataset.initial || 'null'); } catch (_) {}

    var mapWrap = mapEl.closest('.tk-map');
    var noteEl = mapWrap ? mapWrap.querySelector('[data-trk-note]') : null;
    var recenterBtn = mapWrap ? mapWrap.querySelector('[data-trk-recenter]') : null;

    // Live ETA UI elements
    var etaBox = document.querySelector('[data-trk-eta-box]');
    var etaValEl = document.querySelector('[data-trk-eta-val]');
    var etaSubEl = document.querySelector('[data-trk-eta-sub]');
    var etaBadgeEl = document.querySelector('[data-trk-live-badge]');
    var statusSubEl = document.querySelector('[data-trk-status-sub]');

    // Provider sharing controls
    var shareBar = document.querySelector('[data-trk-share-bar]');
    var shareToggleBtn = document.querySelector('[data-trk-share-toggle]');
    var shareRetryBtn = document.querySelector('[data-trk-share-retry]');
    var shareMsgEl = document.querySelector('[data-trk-share-msg]');
    var shareDotEl = document.querySelector('[data-trk-share-dot]');

    // Client browser desktop & in-page toast alert controls
    var notifyBtn = document.querySelector('[data-trk-notify-btn]');
    var toastEl = document.querySelector('[data-trk-toast]');
    var toastTimer = null;
    var evStoreKey = 'nuahn_trk_ev_' + taskId;
    var lastSeenEventKey = '';
    try { lastSeenEventKey = sessionStorage.getItem(evStoreKey) || ''; } catch (_) {}
    if (!lastSeenEventKey && initialSnap && initialSnap.last_event && initialSnap.last_event.type) {
      lastSeenEventKey = initialSnap.last_event.type + '@' + (initialSnap.last_event.at || '');
      try { sessionStorage.setItem(evStoreKey, lastSeenEventKey); } catch (_) {}
    }

    function alertsMuted() {
      try { return localStorage.getItem('nuahn-trk-alerts') === 'off'; } catch (_) { return false; }
    }

    function syncNotifyBtn() {
      if (!notifyBtn) return;
      var label = notifyBtn.querySelector('span');
      if (!('Notification' in window)) {
        notifyBtn.hidden = true;
        return;
      }
      var perm = Notification.permission;
      if (perm === 'granted' && !alertsMuted()) {
        notifyBtn.classList.add('is-on');
        notifyBtn.setAttribute('aria-pressed', 'true');
        if (label) label.textContent = 'Browser alerts on';
      } else if (perm === 'denied') {
        notifyBtn.classList.remove('is-on');
        notifyBtn.disabled = true;
        if (label) label.textContent = 'Alerts blocked in browser';
      } else {
        notifyBtn.classList.remove('is-on');
        notifyBtn.setAttribute('aria-pressed', 'false');
        if (label) label.textContent = 'Enable browser alerts';
      }
    }

    function showLiveToast(title, body) {
      if (!toastEl || !title) return;
      toastEl.innerHTML = '';
      var strong = document.createElement('strong');
      strong.textContent = title;
      var p = document.createElement('span');
      p.textContent = body || '';
      var close = document.createElement('button');
      close.type = 'button';
      close.className = 'tk-live-toast__close';
      close.setAttribute('aria-label', 'Dismiss alert');
      close.textContent = '×';
      close.addEventListener('click', function () { toastEl.hidden = true; });
      var copy = document.createElement('div');
      copy.appendChild(strong);
      if (body) copy.appendChild(p);
      toastEl.appendChild(copy);
      toastEl.appendChild(close);
      toastEl.hidden = false;
      clearTimeout(toastTimer);
      toastTimer = setTimeout(function () { toastEl.hidden = true; }, 7500);
    }

    function fireMilestoneAlert(ev) {
      if (!ev || !ev.type || !ev.title) return;
      var key = ev.type + '@' + (ev.at || '');
      if (key === lastSeenEventKey) return;
      lastSeenEventKey = key;
      try { sessionStorage.setItem(evStoreKey, key); } catch (_) {}

      showLiveToast(ev.title, ev.body || '');

      if ('Notification' in window && Notification.permission === 'granted' && !alertsMuted()) {
        try {
          var iconLink = document.querySelector('link[rel="apple-touch-icon"]');
          var n = new Notification(ev.title, {
            body: ev.body || '',
            icon: iconLink ? iconLink.href : undefined,
            tag: 'nuahn-trk-' + taskId + '-' + ev.type
          });
          n.onclick = function () {
            try { window.focus(); } catch (_) {}
            n.close();
          };
        } catch (_) {}
      }
    }

    if (notifyBtn) {
      syncNotifyBtn();
      notifyBtn.addEventListener('click', function () {
        if (!('Notification' in window)) return;
        if (Notification.permission === 'granted') {
          var nextMuted = !alertsMuted();
          try { localStorage.setItem('nuahn-trk-alerts', nextMuted ? 'off' : 'on'); } catch (_) {}
          syncNotifyBtn();
          if (!nextMuted) showLiveToast('Browser alerts enabled', 'We will notify you when your provider is arriving.');
          return;
        }
        Notification.requestPermission().then(function (perm) {
          if (perm === 'granted') {
            try { localStorage.setItem('nuahn-trk-alerts', 'on'); } catch (_) {}
            showLiveToast('Browser alerts enabled', 'We will notify you when your provider is on the way or arriving.');
          }
          syncNotifyBtn();
        }).catch(function () { syncNotifyBtn(); });
      });
    }

    // Map adapter state (supports Google Maps primary & Leaflet fallback)
    var mode = 'pending'; // 'google' | 'leaflet'
    var gMap = null, gLibs = null, gVehMarker = null, gPolyline = null, gVehDom = null;
    var lMap = null, lVehMarker = null, lPolyline = null, lVehDom = null;
    var userInteracted = false;
    var hasFittedRoute = false;

    // Smooth animation state
    var curPos = null;       // { lat, lng, heading }
    var targetPos = null;    // { lat, lng, heading }
    var animStartPos = null;
    var animStartTs = 0;
    var animDurMs = 1400;
    var animRaf = null;
    var lastPolylineStr = null;
    var latestTracking = null;

    function primaryColor() {
      var c = getComputedStyle(document.documentElement).getPropertyValue('--primary').trim();
      return c || '#0F5E8C';
    }

    function applyVehicleStyle(heading, isStale) {
      var dom = mode === 'google' ? gVehDom : lVehDom;
      if (!dom) return;
      dom.classList.toggle('is-stale', !!isStale);
      var arrow = dom.querySelector('.veh-marker__arrow');
      if (arrow && typeof heading === 'number' && !isNaN(heading)) {
        arrow.style.transform = 'rotate(' + Math.round(heading) + 'deg)';
      }
    }

    function setVehicleCoord(lat, lng, heading, isStale) {
      if (mode === 'google' && gMap && gLibs) {
        if (!gVehMarker) {
          gVehDom = buildVehicleEl();
          gVehMarker = new gLibs.marker.AdvancedMarkerElement({
            map: gMap,
            position: { lat: lat, lng: lng },
            title: 'Provider on the way',
            zIndex: 20
          });
          gVehMarker.append(gVehDom);
        } else {
          gVehMarker.position = { lat: lat, lng: lng };
          if (!gVehMarker.map) gVehMarker.map = gMap;
        }
        applyVehicleStyle(heading, isStale);
      } else if (mode === 'leaflet' && lMap && window.L) {
        if (!lVehMarker) {
          lVehDom = buildVehicleEl();
          var icon = L.divIcon({
            className: 'veh-marker-wrap',
            html: lVehDom,
            iconSize: [40, 40],
            iconAnchor: [20, 20]
          });
          lVehMarker = L.marker([lat, lng], { icon: icon, zIndexOffset: 500, keyboard: false }).addTo(lMap);
        } else {
          lVehMarker.setLatLng([lat, lng]);
        }
        applyVehicleStyle(heading, isStale);
      }
    }

    function renderPolyline(encoded, vehLat, vehLng) {
      var pts = encoded ? decodePolyline(encoded) : [];
      if (!pts.length && typeof vehLat === 'number' && typeof vehLng === 'number') {
        pts = [{ lat: vehLat, lng: vehLng }, { lat: destLat, lng: destLng }];
      }
      var color = primaryColor();

      if (mode === 'google' && gMap && gLibs) {
        if (!pts.length) {
          if (gPolyline) { gPolyline.setMap(null); gPolyline = null; }
          return;
        }
        if (!gPolyline) {
          gPolyline = new gLibs.maps.Polyline({
            map: gMap,
            path: pts,
            strokeColor: color,
            strokeOpacity: encoded ? 0.92 : 0.65,
            strokeWeight: encoded ? 5 : 4,
            geodesic: true
          });
        } else {
          gPolyline.setPath(pts);
          gPolyline.setOptions({ strokeColor: color, strokeOpacity: encoded ? 0.92 : 0.65 });
          if (!gPolyline.getMap()) gPolyline.setMap(gMap);
        }
      } else if (mode === 'leaflet' && lMap && window.L) {
        if (!pts.length) {
          if (lPolyline) { lMap.removeLayer(lPolyline); lPolyline = null; }
          return;
        }
        var latLngs = pts.map(function (p) { return [p.lat, p.lng]; });
        if (!lPolyline) {
          lPolyline = L.polyline(latLngs, {
            color: color,
            weight: encoded ? 5 : 4,
            opacity: encoded ? 0.92 : 0.65,
            dashArray: encoded ? null : '7 8'
          }).addTo(lMap);
        } else {
          lPolyline.setLatLngs(latLngs);
          lPolyline.setStyle({ dashArray: encoded ? null : '7 8', opacity: encoded ? 0.92 : 0.65 });
        }
      }
    }

    function fitToRoute(force) {
      if (!force && userInteracted && hasFittedRoute) return;
      var veh = targetPos || curPos;
      if (!veh) return;
      hasFittedRoute = true;

      if (mode === 'google' && gMap && gLibs) {
        var bounds = new gLibs.core.LatLngBounds();
        bounds.extend({ lat: destLat, lng: destLng });
        bounds.extend({ lat: veh.lat, lng: veh.lng });
        if (gPolyline && gPolyline.getPath) {
          gPolyline.getPath().forEach(function (pt) { bounds.extend(pt); });
        }
        gMap.fitBounds(bounds, { top: 44, right: 44, bottom: 56, left: 44 });
        google.maps.event.addListenerOnce(gMap, 'bounds_changed', function () {
          if (gMap.getZoom() > 17) gMap.setZoom(17);
        });
      } else if (mode === 'leaflet' && lMap && window.L) {
        var b = L.latLngBounds([[destLat, destLng], [veh.lat, veh.lng]]);
        if (lPolyline && lPolyline.getBounds) {
          b.extend(lPolyline.getBounds());
        }
        lMap.fitBounds(b, { padding: [44, 44], maxZoom: 17 });
      }
    }

    function stepAnimation(now) {
      if (!animStartPos || !targetPos) { animRaf = null; return; }
      var rawT = Math.min(1, (now - animStartTs) / animDurMs);
      // Cubic ease-out for smooth gliding deceleration
      var t = 1 - Math.pow(1 - rawT, 3);
      var lat = animStartPos.lat + (targetPos.lat - animStartPos.lat) * t;
      var lng = animStartPos.lng + (targetPos.lng - animStartPos.lng) * t;
      var hdg = (typeof animStartPos.heading === 'number' && typeof targetPos.heading === 'number')
        ? lerpAngle(animStartPos.heading, targetPos.heading, t)
        : targetPos.heading;

      curPos = { lat: lat, lng: lng, heading: hdg };
      setVehicleCoord(lat, lng, hdg, latestTracking && latestTracking.is_stale);

      if (rawT < 1) {
        animRaf = requestAnimationFrame(stepAnimation);
      } else {
        animRaf = null;
      }
    }

    function animateVehicleTo(lat, lng, heading, isStale) {
      var nextHeading = typeof heading === 'number' ? heading : (curPos ? curPos.heading : 0);
      if (!curPos) {
        curPos = { lat: lat, lng: lng, heading: nextHeading };
        targetPos = { lat: lat, lng: lng, heading: nextHeading };
        setVehicleCoord(lat, lng, nextHeading, isStale);
        return;
      }
      var moved = haversineMeters(curPos.lat, curPos.lng, lat, lng);
      targetPos = { lat: lat, lng: lng, heading: nextHeading };
      if (moved < 1.5) {
        curPos.heading = nextHeading;
        setVehicleCoord(lat, lng, nextHeading, isStale);
        return;
      }
      animStartPos = { lat: curPos.lat, lng: curPos.lng, heading: curPos.heading };
      animStartTs = performance.now();
      if (!animRaf) {
        animRaf = requestAnimationFrame(stepAnimation);
      }
    }

    function clearVehicle() {
      if (animRaf !== null) cancelAnimationFrame(animRaf);
      animRaf = null;
      curPos = targetPos = animStartPos = null;
      lastPolylineStr = null;
      hasFittedRoute = false;
      if (gVehMarker) { gVehMarker.map = null; gVehMarker = null; }
      if (gPolyline) { gPolyline.setMap(null); gPolyline = null; }
      if (lVehMarker) { lMap.removeLayer(lVehMarker); lVehMarker = null; }
      if (lPolyline) { lMap.removeLayer(lPolyline); lPolyline = null; }
    }

    function updateEtaUi(snap) {
      if (!snap || !snap.tracking) return;
      var tr = snap.tracking;
      latestTracking = tr;

      if (mapWrap) {
        mapWrap.classList.toggle('is-stale', !!(tr.active && tr.is_stale));
        mapWrap.classList.toggle('is-live', !!(tr.active && !tr.is_stale));
      }

      if (snap.status !== 'on_the_way') {
        if (noteEl) {
          noteEl.textContent = snap.status === 'arrived'
            ? 'Provider has arrived at the property.'
            : 'Job location pin.';
        }
        if (recenterBtn) recenterBtn.hidden = true;
        return;
      }

      if (tr.sharing_paused) {
        if (recenterBtn) recenterBtn.hidden = true;
        if (etaBox) etaBox.hidden = false;
        if (etaBadgeEl) {
          etaBadgeEl.classList.add('is-stale');
          etaBadgeEl.classList.remove('is-arriving');
          etaBadgeEl.textContent = 'Paused';
        }
        if (etaValEl) etaValEl.textContent = 'En route';
        if (etaSubEl) etaSubEl.textContent = 'Live arrival updates are paused.';
        if (statusSubEl) statusSubEl.textContent = 'Location sharing paused';
        if (noteEl) noteEl.textContent = 'Provider paused live GPS sharing';
        return;
      }

      if (tr.active && typeof tr.lat === 'number' && typeof tr.lng === 'number') {
        if (recenterBtn) recenterBtn.hidden = false;

        var arrivalClock = formatArrivalClock(tr.arrival_iso);
        var etaText = tr.arriving_soon ? 'Arriving now' : (tr.eta_label || 'En route');
        var subParts = [];
        if (arrivalClock && !tr.arriving_soon) subParts.push('Est. arrival ' + arrivalClock);
        if (tr.distance_label) subParts.push(tr.distance_label + ' away');
        if (tr.is_stale) {
          subParts.push(tr.is_sharing ? 'Signal delayed' : 'Sharing paused');
        }

        if (etaBox) etaBox.hidden = false;
        if (etaValEl) etaValEl.textContent = etaText;
        if (etaSubEl) etaSubEl.textContent = subParts.join(' · ') || 'Updating live arrival time…';
        if (statusSubEl) {
          statusSubEl.textContent = tr.arriving_soon
            ? 'Arriving at the property now'
            : (tr.eta_label ? ('ETA ~' + tr.eta_label + (tr.distance_label ? ' · ' + tr.distance_label : '')) : 'Heading to job location');
        }
        if (etaBadgeEl) {
          etaBadgeEl.classList.toggle('is-stale', !!tr.is_stale);
          etaBadgeEl.classList.toggle('is-arriving', !!tr.arriving_soon && !tr.is_stale);
          etaBadgeEl.textContent = tr.is_stale
            ? (tr.is_sharing ? 'Signal delayed' : 'Paused')
            : (tr.arriving_soon ? 'Arriving' : 'Live');
        }
        if (noteEl) {
          if (tr.is_stale) {
            noteEl.textContent = tr.is_sharing
              ? 'Last GPS update ' + (tr.age_seconds || 0) + 's ago · waiting for signal'
              : 'Provider paused live GPS sharing';
          } else {
            var noteParts = ['Live route'];
            if (tr.eta_label) noteParts.push(tr.eta_label);
            if (tr.distance_label) noteParts.push(tr.distance_label);
            noteEl.textContent = noteParts.join(' · ');
          }
        }
      } else {
        if (recenterBtn) recenterBtn.hidden = true;
        if (etaBadgeEl) {
          etaBadgeEl.classList.add('is-stale');
          etaBadgeEl.classList.remove('is-arriving');
          etaBadgeEl.textContent = 'Waiting';
        }
        if (etaValEl) etaValEl.textContent = tr.eta_label ? '~' + tr.eta_label : 'En route';
        if (statusSubEl) statusSubEl.textContent = 'Heading to job location';
        if (etaSubEl) etaSubEl.textContent = 'Waiting for provider GPS signal…';
        if (noteEl) noteEl.textContent = 'Provider is on the way · waiting for live GPS signal';
      }
    }

    var mostRecentSnap = initialSnap;
    var syncProvider = null;
    function applySnapshot(snap) {
      if (!snap || !snap.ok) return;
      var currentGen = mostRecentSnap && mostRecentSnap.tracking && mostRecentSnap.tracking.sharing_generation;
      var incomingGen = snap.tracking && snap.tracking.sharing_generation;
      if (Number.isInteger(currentGen) && Number.isInteger(incomingGen) && incomingGen < currentGen) return;
      mostRecentSnap = snap;
      if (syncProvider) syncProvider(snap);

      // Fire browser desktop + toast alert for any newly received milestone (client & staff view)
      if (role !== 'contractor' && snap.last_event) {
        fireMilestoneAlert(snap.last_event);
      }

      // If job status changed on server (e.g., confirmed -> on_the_way, or on_the_way -> arrived), alert & reload cleanly
      if (snap.status && status && snap.status !== status) {
        var nextStatus = snap.status;
        status = nextStatus;
        if (role !== 'contractor' && (nextStatus === 'on_the_way' || nextStatus === 'arrived') && !snap.last_event) {
          fireMilestoneAlert({
            type: nextStatus,
            title: nextStatus === 'arrived' ? 'Your provider has arrived' : 'Your provider is on the way',
            body: nextStatus === 'arrived' ? 'They are at your property now.' : 'Live map tracking is now active.',
            at: new Date().toISOString()
          });
        }
        setTimeout(function () { window.location.reload(); }, 1100);
        return;
      }

      updateEtaUi(snap);

      var tr = snap.tracking;
      if (snap.status === 'on_the_way' && tr && tr.active && typeof tr.lat === 'number' && typeof tr.lng === 'number') {
        animateVehicleTo(tr.lat, tr.lng, tr.heading, tr.is_stale);
        if (tr.route_polyline !== lastPolylineStr || !lastPolylineStr) {
          lastPolylineStr = tr.route_polyline || '__straight__';
          renderPolyline(tr.route_polyline, tr.lat, tr.lng);
        }
        fitToRoute(false);
      } else {
        clearVehicle();
      }
    }

    // ---------- Mount Map (Google Maps primary -> Jawg/Leaflet fallback) ----------
    function mountLeaflet() {
      if (mode !== 'pending' || typeof window.L === 'undefined') return;
      mode = 'leaflet';
      mapEl.innerHTML = '';
      lMap = L.map(mapEl, { zoomControl: true, attributionControl: true, scrollWheelZoom: false })
        .setView([destLat, destLng], status === 'on_the_way' ? 14 : 16);
      if (typeof window.nuahnTileLayer === 'function') {
        window.nuahnTileLayer(lMap);
      } else {
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(lMap);
      }
      var homeIcon = L.divIcon({
        className: '',
        html: buildHomePinHtml(),
        iconSize: [30, 30],
        iconAnchor: [15, 30]
      });
      L.marker([destLat, destLng], { icon: homeIcon, keyboard: false }).addTo(lMap);
      lMap.on('dragstart zoomstart', function () { userInteracted = true; });

      if (mostRecentSnap) applySnapshot(mostRecentSnap);
    }

    function mountGoogle() {
      if (typeof window.nuahnHasGoogleKey !== 'function' || !window.nuahnHasGoogleKey()) {
        mountLeaflet();
        return;
      }
      if (Array.isArray(window._nuGoogleAuthFallbacks)) {
        window._nuGoogleAuthFallbacks.push(function () {
          if (mode !== 'leaflet') { mode = 'pending'; mountLeaflet(); }
        });
      }
      window.nuahnLoadGoogleMaps().then(function () {
        return Promise.all([
          google.maps.importLibrary('maps'),
          google.maps.importLibrary('marker'),
          google.maps.importLibrary('core')
        ]);
      }).then(function (libs) {
        if (mode !== 'pending') return;
        gLibs = { maps: libs[0], marker: libs[1], core: libs[2] };
        mode = 'google';
        mapEl.innerHTML = '';
        gMap = new gLibs.maps.Map(mapEl, {
          center: { lat: destLat, lng: destLng },
          zoom: status === 'on_the_way' ? 14 : 17,
          mapTypeId: status === 'on_the_way' ? 'roadmap' : 'hybrid',
          tilt: 0,
          mapId: typeof window.nuahnGoogleMapId === 'function' ? window.nuahnGoogleMapId() : 'DEMO_MAP_ID',
          colorScheme: typeof window.nuahnGoogleColorScheme === 'function' ? window.nuahnGoogleColorScheme(gLibs.core) : undefined,
          gestureHandling: 'cooperative',
          mapTypeControl: false,
          streetViewControl: false,
          fullscreenControl: false,
          internalUsageAttributionIds: ['gmp_git_agentskills_v1']
        });

        var homePin = document.createElement('div');
        homePin.innerHTML = buildHomePinHtml();
        var homeMarker = new gLibs.marker.AdvancedMarkerElement({
          map: gMap,
          position: { lat: destLat, lng: destLng },
          title: 'Job property',
          zIndex: 10
        });
        homeMarker.append(homePin);

        gMap.addListener('dragstart', function () { userInteracted = true; });
        gMap.addListener('zoom_changed', function () {
          if (hasFittedRoute) userInteracted = true;
        });

        if (mostRecentSnap) applySnapshot(mostRecentSnap);
      }).catch(function () {
        mountLeaflet();
      });
    }

    if (recenterBtn) {
      recenterBtn.addEventListener('click', function () {
        userInteracted = false;
        fitToRoute(true);
      });
    }

    mountGoogle();

    // ---------- Polling loop (client, staff, and contractor view) ----------
    var pollTimer = null;
    var pollInFlight = false;

    function pollIntervalMs() {
      if (status === 'on_the_way') return 4000;
      if (status === 'confirmed') return 12000;
      return 0;
    }

    function pollNow() {
      if (!taskId || pollInFlight || document.visibilityState === 'hidden') return;
      pollInFlight = true;
      fetch(apiUrl + '?id=' + encodeURIComponent(taskId), {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' }
      })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) { if (data) applySnapshot(data); })
        .catch(function () {})
        .finally(function () { pollInFlight = false; });
    }

    function startPolling() {
      var ms = pollIntervalMs();
      if (!ms || pollTimer) return;
      pollNow();
      pollTimer = setInterval(pollNow, ms);
    }

    function stopPolling() {
      if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'hidden') {
        stopPolling();
      } else {
        startPolling();
      }
    });

    if (pollIntervalMs() > 0) {
      startPolling();
    }

    // ---------- Provider GPS Broadcaster (when role === 'contractor' && status === 'on_the_way') ----------
    if (role === 'contractor' && status === 'on_the_way' && shareBar) {
      var watchId = null;
      var sharingEnabled = false;
      var initialized = false;
      var generation = null;
      var watchCycle = 0;
      var changing = false;
      var lastSentAt = 0;
      var lastSentCoords = null;
      var pingInFlight = false;
      // If Pause could not reach the server, keep this browser stopped across a reload.
      var pendingKey = 'nuahn.tracking.pause-pending.' + taskId;
      var pendingPause = false;
      try { pendingPause = localStorage.getItem(pendingKey) === '1'; } catch (_) {}

      function rememberPause(pending) {
        pendingPause = pending;
        try {
          if (pending) localStorage.setItem(pendingKey, '1');
          else localStorage.removeItem(pendingKey);
        } catch (_) {}
      }

      function setShareUi(state, msg) {
        if (shareDotEl) {
          shareDotEl.classList.toggle('is-active', state === 'live');
          shareDotEl.classList.toggle('is-warn', state === 'warn' || state === 'paused');
        }
        if (shareMsgEl && msg) shareMsgEl.textContent = msg;
        if (shareToggleBtn) {
          shareToggleBtn.textContent = pendingPause ? 'Retry Pause' : (sharingEnabled ? 'Pause sharing' : 'Resume sharing');
          shareToggleBtn.setAttribute('aria-pressed', sharingEnabled ? 'true' : 'false');
          shareToggleBtn.disabled = changing || (!pendingPause && !Number.isInteger(generation)) || status !== 'on_the_way';
        }
        if (shareRetryBtn) {
          shareRetryBtn.hidden = !sharingEnabled || state !== 'warn';
        }
      }

      function postTracking(payload) {
        return fetch(apiUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrf,
            'Accept': 'application/json'
          },
          body: JSON.stringify(Object.assign({ task_id: taskId }, payload))
        }).then(function (r) { return r.json(); });
      }

      function sendPing(pos, force, cycle) {
        if (!sharingEnabled || cycle !== watchCycle || pingInFlight || !pos || !pos.coords) return;
        var lat = pos.coords.latitude;
        var lng = pos.coords.longitude;
        var now = Date.now();
        var moved = lastSentCoords ? haversineMeters(lastSentCoords.lat, lastSentCoords.lng, lat, lng) : 9999;
        if (!force && (now - lastSentAt) < 4000 && !(moved >= 15 && (now - lastSentAt) >= 2000)) return;

        pingInFlight = true;
        postTracking({
          action: 'ping',
          sharing_generation: generation,
          lat: lat,
          lng: lng,
          heading: Number.isFinite(pos.coords.heading) ? pos.coords.heading : null,
          speed_mps: Number.isFinite(pos.coords.speed) ? pos.coords.speed : null,
          accuracy_m: Number.isFinite(pos.coords.accuracy) ? pos.coords.accuracy : null
        }).then(function (data) {
          if (cycle !== watchCycle || !sharingEnabled) return;
          if (data && data.tracking) applySnapshot(Object.assign({}, data, { ok: true }));
          if (cycle !== watchCycle || !sharingEnabled) return;
          if (data && data.ok && data.tracking && data.tracking.active) {
            lastSentAt = Date.now();
            lastSentCoords = { lat: lat, lng: lng };
            var tr = data.tracking;
            setShareUi('live', 'Sharing live GPS with client' + (tr.eta_label ? ' · ETA ' + tr.eta_label : ''));
          } else {
            setShareUi('warn', (data && data.error) || 'Could not send GPS update.');
          }
        }).catch(function () {
          if (cycle === watchCycle && sharingEnabled) setShareUi('warn', 'Connection hiccup. Retrying GPS sync…');
        }).finally(function () {
          if (cycle === watchCycle) pingInFlight = false;
        });
      }

      function stopWatching() {
        watchCycle++;
        pingInFlight = false;
        if (watchId !== null && navigator.geolocation) {
          navigator.geolocation.clearWatch(watchId);
          watchId = null;
        }
      }

      function startWatching() {
        if (!sharingEnabled || pendingPause || !Number.isInteger(generation) || status !== 'on_the_way') return;
        if (!navigator.geolocation) {
          setShareUi('warn', 'This browser does not support GPS location sharing.');
          return;
        }
        if (watchId !== null) return;
        var cycle = watchCycle;
        lastSentAt = 0;
        lastSentCoords = null;
        setShareUi('live', 'Acquiring GPS signal…');
        function gpsError(err) {
          if (cycle !== watchCycle || !sharingEnabled) return;
          setShareUi('warn', err && err.code === 1
            ? 'Location permission denied. Tap Retry after enabling location.'
            : 'Waiting for GPS fix…');
        }
        navigator.geolocation.getCurrentPosition(function (pos) { sendPing(pos, true, cycle); }, gpsError,
          { enableHighAccuracy: true, timeout: 10000, maximumAge: 5000 });
        watchId = navigator.geolocation.watchPosition(function (pos) { sendPing(pos, false, cycle); }, gpsError,
          { enableHighAccuracy: true, timeout: 15000, maximumAge: 4000 });
      }

      function changeSharing(pause) {
        if (changing) return;
        changing = true;
        sharingEnabled = false;
        stopWatching();
        if (pause) rememberPause(true);
        setShareUi('paused', pause ? 'Pausing location sharing…' : 'Resuming location sharing…');
        postTracking({ action: pause ? 'stop' : 'resume', sharing_generation: generation }).then(function (data) {
          var tr = data && data.tracking;
          if (tr) applySnapshot(Object.assign({}, data, { ok: true }));
          changing = false;
          if (!data || !data.ok || !tr || !Number.isInteger(tr.sharing_generation)
              || tr.sharing_generation !== generation || tr.sharing_paused !== pause) {
            setShareUi('warn', pause ? 'GPS stopped here, but Pause could not be confirmed. Tap Retry Pause.' : 'GPS is still off. Check the connection and tap Resume again.');
            return;
          }
          initialized = true;
          if (pause) {
            rememberPause(false);
            setShareUi('paused', 'Live location sharing paused. Tap Resume sharing anytime.');
          } else {
            sharingEnabled = true;
            startWatching();
          }
        }).catch(function () {
          changing = false;
          setShareUi('warn', pause ? 'GPS stopped here, but Pause could not be confirmed. Tap Retry Pause.' : 'GPS is still off. Tap Resume to try again.');
        });
      }

      syncProvider = function (snap) {
        var tr = snap.tracking;
        if (snap.status !== 'on_the_way') {
          sharingEnabled = false;
          stopWatching();
          return;
        }
        if (!tr || !Number.isInteger(tr.sharing_generation)) return;
        var previousGen = generation;
        generation = tr.sharing_generation;
        if (changing) return;
        if (pendingPause) return;
        if (tr.sharing_paused || (initialized && generation !== previousGen)) {
          initialized = true;
          sharingEnabled = false;
          stopWatching();
          setShareUi('paused', 'Live location sharing is off here. Tap Resume sharing to restart.');
        } else if (!initialized) {
          initialized = true;
          sharingEnabled = true;
          startWatching();
        }
      };

      if (shareToggleBtn) {
        shareToggleBtn.addEventListener('click', function () {
          changeSharing(pendingPause || sharingEnabled);
        });
      }
      if (shareRetryBtn) {
        shareRetryBtn.addEventListener('click', function () {
          if (!sharingEnabled || pendingPause || changing) return;
          stopWatching();
          startWatching();
        });
      }
      window.addEventListener('pagehide', stopWatching);
      window.addEventListener('pageshow', function (ev) {
        if (ev.persisted) {
          sharingEnabled = false;
          setShareUi('paused', 'GPS is off here. Tap Resume sharing to restart.');
          pollNow();
        }
      });

      setShareUi('paused', 'Checking location sharing status…');
      if (mostRecentSnap) syncProvider(mostRecentSnap);
      if (pendingPause) changeSharing(true);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLiveTracker);
  } else {
    initLiveTracker();
  }
}());
