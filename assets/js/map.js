// assets/js/map.js — Unified Nuahn Map Engine: Google Maps Platform (Primary) with Jawg Maps / Leaflet (Fallback) and OSM (Final Fallback).
// Uses modern Google Maps JS API (importLibrary, AdvancedMarkerElement, Places API New AutocompleteSuggestion, Geocoder)
// and automatically falls back to Jawg Maps (theme- & season-aware) when Google Maps is unconfigured, blocked, or fails auth.

var NUAHN_TILES = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
var _nuahnMapLayers = [];
var _nuGooglePromise = null;
var _nuGoogleFailed = false;
var _nuPlacesFailed = false;
var _nuGeoFailed = false;
var _nuPlacesSessionToken = null;
var _nuGoogleAuthFallbacks = [];

function nuahnMapCfg() {
    return window.NUAHN_MAP_CFG || {};
}

function nuahnMapTheme() {
    return (document.documentElement.getAttribute('data-theme') === 'dark') ? 'dark' : 'light';
}

function nuahnMapSeason() {
    return document.documentElement.getAttribute('data-season') || 'winter';
}

function nuahnPinHtml(isAerial) {
    var fill = isAerial ? '#E53935' : 'currentColor';
    return '<div class="nu-leaflet-pin"><svg viewBox="0 0 24 32" width="34" height="44" aria-hidden="true"><path d="M12 1C6.2 1 1.5 5.7 1.5 11.5C1.5 19.4 12 31 12 31S22.5 19.4 22.5 11.5C22.5 5.7 17.8 1 12 1Z" fill="' + fill + '" stroke="#fff" stroke-width="2"/><circle cx="12" cy="11.5" r="4.2" fill="#fff"/></svg></div>';
}

function nuahnSatelliteTileSpec() {
    return {
        url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        options: {
            attribution: 'Imagery &copy; Esri, Maxar, Earthstar Geographics',
            maxNativeZoom: 19,
            maxZoom: 20
        }
    };
}

function nuahnMakeEl(html, cls) {
    var d = document.createElement('div');
    if (cls) d.className = cls;
    d.innerHTML = html;
    return d;
}

// ---------- Google Maps Platform (Primary) Loader ----------
function nuahnHasGoogleKey() {
    var cfg = nuahnMapCfg();
    return !_nuGoogleFailed && Boolean(cfg.google_maps_key && String(cfg.google_maps_key).trim() !== '');
}

function nuahnTriggerGoogleFallback() {
    _nuGoogleFailed = true;
    var cbs = _nuGoogleAuthFallbacks.slice();
    _nuGoogleAuthFallbacks = [];
    cbs.forEach(function (fn) {
        try { fn(); } catch (_) {}
    });
}

// Google Maps calls window.gm_authFailure() if the API key is invalid, restricted, or billing is disabled.
window.gm_authFailure = function () {
    nuahnTriggerGoogleFallback();
};

function nuahnLoadGoogleMaps() {
    if (!nuahnHasGoogleKey()) return Promise.reject(new Error('Google Maps key not configured'));
    if (window.google && window.google.maps && typeof window.google.maps.importLibrary === 'function') {
        return Promise.resolve(window.google.maps);
    }
    if (_nuGooglePromise) return _nuGooglePromise;

    var cfg = nuahnMapCfg();
    _nuGooglePromise = new Promise(function (resolve, reject) {
        var settled = false;
        var timer = setTimeout(function () {
            if (settled) return;
            settled = true;
            _nuGoogleFailed = true;
            reject(new Error('Google Maps load timeout'));
        }, 8000);

        window.__nuGmReady = function () {
            if (settled) return;
            settled = true;
            clearTimeout(timer);
            if (_nuGoogleFailed || !window.google || !window.google.maps || typeof window.google.maps.importLibrary !== 'function') {
                _nuGoogleFailed = true;
                reject(new Error('Google Maps unavailable'));
                return;
            }
            resolve(window.google.maps);
        };

        var s = document.createElement('script');
        s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(cfg.google_maps_key)
            + '&v=weekly&language=en&region=CA&loading=async&callback=__nuGmReady';
        s.async = true;
        s.defer = true;
        s.onerror = function () {
            if (settled) return;
            settled = true;
            clearTimeout(timer);
            _nuGoogleFailed = true;
            reject(new Error('Google Maps script failed to load'));
        };
        document.head.appendChild(s);
    });
    return _nuGooglePromise;
}

function nuahnGoogleMapId() {
    var cfg = nuahnMapCfg();
    var id = String(cfg.google_map_id || '').trim();
    return id || 'DEMO_MAP_ID';
}

function nuahnGoogleColorScheme(coreLib) {
    if (!coreLib || !coreLib.ColorScheme) return undefined;
    return nuahnMapTheme() === 'dark' ? coreLib.ColorScheme.DARK : coreLib.ColorScheme.LIGHT;
}

// ---------- Jawg Maps / Leaflet (Fallback) ----------
function nuahnTileSpec(theme, season) {
    var cfg = nuahnMapCfg();
    var th = theme || nuahnMapTheme();
    var sn = season || nuahnMapSeason();
    if (cfg.jawg_token) {
        var style;
        if (th === 'dark') {
            style = cfg.style_dark || 'jawg-dark';
        } else if (sn === 'winter') {
            style = cfg.style_snow || 'jawg-light';
        } else if (sn === 'spring') {
            style = cfg.style_terrain || 'jawg-terrain';
        } else if (sn === 'summer' || sn === 'fall') {
            style = cfg.style_sunny || 'jawg-sunny';
        } else {
            style = cfg.style_light || 'jawg-streets';
        }
        return {
            url: 'https://tile.jawg.io/' + encodeURIComponent(style) + '/{z}/{x}/{y}{r}.png?access-token=' + encodeURIComponent(cfg.jawg_token),
            options: {
                attribution: '<a href="https://jawg.io" target="_blank" rel="noopener">&copy; <b>Jawg</b>Maps</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
                minZoom: 0,
                maxZoom: 22
            }
        };
    }
    return {
        url: NUAHN_TILES,
        options: {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19
        }
    };
}

// Attach a theme- and season-aware Jawg (or fallback OSM) tile layer to any Leaflet map.
function nuahnTileLayer(map) {
    var spec = nuahnTileSpec(nuahnMapTheme(), nuahnMapSeason());
    var layer = L.tileLayer(spec.url, spec.options).addTo(map);
    _nuahnMapLayers.push({ map: map, layer: layer });
    return layer;
}

// Automatically swap Jawg map styles when the user toggles dark mode OR switches seasons.
(function () {
    if (typeof MutationObserver === 'undefined') return;
    var lastState = nuahnMapTheme() + ':' + nuahnMapSeason();
    new MutationObserver(function () {
        var curState = nuahnMapTheme() + ':' + nuahnMapSeason();
        if (curState === lastState) return;
        lastState = curState;
        var cfg = nuahnMapCfg();
        if (!cfg.jawg_token) return;
        var spec = nuahnTileSpec(nuahnMapTheme(), nuahnMapSeason());
        _nuahnMapLayers = _nuahnMapLayers.filter(function (entry) {
            if (!entry || !entry.map || !entry.layer) return false;
            var c = entry.map.getContainer ? entry.map.getContainer() : null;
            if (c && c.isConnected === false) return false;
            if (typeof entry.layer.setUrl === 'function') {
                entry.layer.setUrl(spec.url);
            }
            return true;
        });
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme', 'data-season'] });
})();

function nuahnJawgToken() {
    var cfg = nuahnMapCfg();
    return cfg.jawg_token || '';
}

function nuahnPinIcon() {
    return L.divIcon({
        className: 'nu-leaflet-pin-wrap',
        html: nuahnPinHtml(),
        iconSize: [34, 44],
        iconAnchor: [17, 42]
    });
}

// ---------- Geocoding / Autocomplete / Reverse: Google Maps (Primary) -> Jawg Places (Fallback) -> Nominatim ----------
function nuahnGeocodeJawg(q) {
    var tok = nuahnJawgToken();
    if (tok) {
        var url = 'https://api.jawg.io/places/v1/search?text=' + encodeURIComponent(q)
            + '&boundary.country=CA&size=1&access-token=' + encodeURIComponent(tok);
        return fetch(url).then(function (r) { return r.json(); }).then(function (d) {
            var f = d && d.features && d.features[0];
            if (f && f.geometry && f.geometry.coordinates) {
                return {
                    lng: Number(f.geometry.coordinates[0]),
                    lat: Number(f.geometry.coordinates[1]),
                    label: (f.properties && f.properties.label) || q
                };
            }
            return nuahnGeocodeFallback(q);
        }).catch(function () { return nuahnGeocodeFallback(q); });
    }
    return nuahnGeocodeFallback(q);
}

function nuahnGeocodeFallback(q) {
    return fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=ca&q=' + encodeURIComponent(q))
        .then(function (r) { return r.json(); })
        .then(function (arr) {
            if (arr && arr[0]) {
                return { lat: parseFloat(arr[0].lat), lng: parseFloat(arr[0].lon), label: arr[0].display_name || q };
            }
            return null;
        }).catch(function () { return null; });
}

function nuahnGeocode(text) {
    var q = String(text || '').trim();
    if (!q) return Promise.resolve(null);
    if (nuahnHasGoogleKey() && !_nuGeoFailed) {
        return nuahnLoadGoogleMaps().then(function () {
            return google.maps.importLibrary('geocoding');
        }).then(function (geoLib) {
            var geocoder = new geoLib.Geocoder();
            return geocoder.geocode({ address: q, region: 'CA' });
        }).then(function (res) {
            var r = res && res.results && res.results[0];
            if (r && r.geometry && r.geometry.location) {
                return {
                    lat: typeof r.geometry.location.lat === 'function' ? r.geometry.location.lat() : Number(r.geometry.location.lat),
                    lng: typeof r.geometry.location.lng === 'function' ? r.geometry.location.lng() : Number(r.geometry.location.lng),
                    label: r.formatted_address || q
                };
            }
            return nuahnGeocodeJawg(q);
        }).catch(function (err) {
            var msg = String((err && (err.code || err.message)) || '');
            if (msg.indexOf('REQUEST_DENIED') !== -1 || msg.indexOf('OVER_QUERY_LIMIT') !== -1 || msg.indexOf('API') !== -1) {
                _nuGeoFailed = true;
            }
            return nuahnGeocodeJawg(q);
        });
    }
    return nuahnGeocodeJawg(q);
}

function nuahnAutocompleteJawg(q) {
    var tok = nuahnJawgToken();
    if (!tok) return Promise.resolve([]);
    var url = 'https://api.jawg.io/places/v1/autocomplete?text=' + encodeURIComponent(q)
        + '&boundary.country=CA&size=5&access-token=' + encodeURIComponent(tok);
    return fetch(url).then(function (r) { return r.json(); }).then(function (d) {
        if (!d || !Array.isArray(d.features)) return [];
        return d.features.map(function (f) {
            if (!f || !f.geometry || !Array.isArray(f.geometry.coordinates) || f.geometry.coordinates.length < 2) return null;
            return {
                lng: Number(f.geometry.coordinates[0]),
                lat: Number(f.geometry.coordinates[1]),
                label: (f.properties && f.properties.label) || ''
            };
        }).filter(function (x) { return x && x.label && !isNaN(x.lat) && !isNaN(x.lng); });
    }).catch(function () { return []; });
}

function nuahnAutocomplete(text) {
    var q = String(text || '').trim();
    if (q.length < 3) return Promise.resolve([]);
    if (nuahnHasGoogleKey() && !_nuPlacesFailed) {
        return nuahnLoadGoogleMaps().then(function () {
            return google.maps.importLibrary('places');
        }).then(function (placesLib) {
            if (!placesLib || !placesLib.AutocompleteSuggestion) {
                _nuPlacesFailed = true;
                return nuahnAutocompleteJawg(q);
            }
            if (!_nuPlacesSessionToken && placesLib.AutocompleteSessionToken) {
                _nuPlacesSessionToken = new placesLib.AutocompleteSessionToken();
            }
            var req = { input: q, includedRegionCodes: ['ca'] };
            if (_nuPlacesSessionToken) req.sessionToken = _nuPlacesSessionToken;
            return placesLib.AutocompleteSuggestion.fetchAutocompleteSuggestions(req).then(function (resp) {
                var list = (resp && Array.isArray(resp.suggestions)) ? resp.suggestions : [];
                return list.slice(0, 5).map(function (s) {
                    var pred = s && s.placePrediction;
                    if (!pred) return null;
                    var label = (pred.text && (pred.text.text || String(pred.text))) || '';
                    if (!label) return null;
                    return {
                        label: label,
                        placeId: pred.placeId || '',
                        _prediction: pred
                    };
                }).filter(Boolean);
            });
        }).catch(function () {
            _nuPlacesFailed = true;
            return nuahnAutocompleteJawg(q);
        });
    }
    return nuahnAutocompleteJawg(q);
}

function nuahnResolvePlace(item) {
    if (!item) return Promise.resolve(null);
    if (typeof item.lat === 'number' && typeof item.lng === 'number' && !isNaN(item.lat) && !isNaN(item.lng)) {
        return Promise.resolve({ lat: item.lat, lng: item.lng, label: item.label || '' });
    }
    if (item._prediction && typeof item._prediction.toPlace === 'function') {
        var place = item._prediction.toPlace();
        return place.fetchFields({ fields: ['location', 'formattedAddress'] }).then(function () {
            _nuPlacesSessionToken = null;
            var loc = place.location;
            if (loc) {
                return {
                    lat: typeof loc.lat === 'function' ? loc.lat() : Number(loc.lat),
                    lng: typeof loc.lng === 'function' ? loc.lng() : Number(loc.lng),
                    label: place.formattedAddress || item.label || ''
                };
            }
            return nuahnGeocode(item.label || '');
        }).catch(function () {
            _nuPlacesSessionToken = null;
            return nuahnGeocode(item.label || '');
        });
    }
    return nuahnGeocode(item.label || '');
}

function nuahnReverseJawg(lat, lng) {
    var tok = nuahnJawgToken();
    if (tok) {
        var url = 'https://api.jawg.io/places/v1/reverse?point.lat=' + encodeURIComponent(lat)
            + '&point.lon=' + encodeURIComponent(lng) + '&size=1&access-token=' + encodeURIComponent(tok);
        return fetch(url).then(function (r) { return r.json(); }).then(function (d) {
            var f = d && d.features && d.features[0];
            if (f && f.properties && f.properties.label) return f.properties.label;
            return nuahnReverseFallback(lat, lng);
        }).catch(function () { return nuahnReverseFallback(lat, lng); });
    }
    return nuahnReverseFallback(lat, lng);
}

function nuahnReverseFallback(lat, lng) {
    return fetch('https://nominatim.openstreetmap.org/reverse?lat=' + encodeURIComponent(lat) + '&lon=' + encodeURIComponent(lng) + '&format=json')
        .then(function (r) { return r.json(); })
        .then(function (d) { return (d && d.display_name) || ''; })
        .catch(function () { return ''; });
}

function nuahnReverse(lat, lng) {
    if (nuahnHasGoogleKey() && !_nuGeoFailed) {
        return nuahnLoadGoogleMaps().then(function () {
            return google.maps.importLibrary('geocoding');
        }).then(function (geoLib) {
            var geocoder = new geoLib.Geocoder();
            return geocoder.geocode({ location: { lat: Number(lat), lng: Number(lng) } });
        }).then(function (res) {
            var r = res && res.results && res.results[0];
            if (r && r.formatted_address) return r.formatted_address;
            return nuahnReverseJawg(lat, lng);
        }).catch(function (err) {
            var msg = String((err && (err.code || err.message)) || '');
            if (msg.indexOf('REQUEST_DENIED') !== -1 || msg.indexOf('OVER_QUERY_LIMIT') !== -1 || msg.indexOf('API') !== -1) {
                _nuGeoFailed = true;
            }
            return nuahnReverseJawg(lat, lng);
        });
    }
    return nuahnReverseJawg(lat, lng);
}

// Legacy callback wrapper
function reverseGeocode(lat, lng, callback) {
    nuahnReverse(lat, lng).then(function (label) {
        if (typeof callback === 'function') callback(label || '');
    });
}

// ---------- Picker Mount (Google Maps Satellite House Snapshot Primary -> Esri Satellite / Jawg Fallback) ----------
function mountLeafletPicker(canvas, state, opts) {
    if (typeof L === 'undefined') return null;
    canvas.innerHTML = '';
    var map = L.map(canvas, {
        scrollWheelZoom: false,
        zoomControl: true,
        attributionControl: true
    }).setView([state.lat, state.lng], state.zoom || 19);

    var satSpec = nuahnSatelliteTileSpec();
    var streetSpec = nuahnTileSpec(nuahnMapTheme(), nuahnMapSeason());
    var satLayer = L.tileLayer(satSpec.url, satSpec.options);
    var streetLayer = L.tileLayer(streetSpec.url, streetSpec.options);
    var mode = state.viewMode || 'satellite';
    if (mode === 'satellite') satLayer.addTo(map);
    else streetLayer.addTo(map);
    _nuahnMapLayers.push({ map: map, layer: streetLayer });

    var marker = L.marker([state.lat, state.lng], {
        draggable: true,
        icon: L.divIcon({
            className: 'nu-leaflet-pin-wrap',
            html: nuahnPinHtml(true),
            iconSize: [34, 44],
            iconAnchor: [17, 42]
        })
    }).addTo(map);

    marker.on('dragend', function () {
        var pos = marker.getLatLng();
        state.lat = pos.lat; state.lng = pos.lng;
        if (typeof opts.onMove === 'function') opts.onMove(pos.lat, pos.lng);
    });
    map.on('click', function (e) {
        marker.setLatLng(e.latlng);
        state.lat = e.latlng.lat; state.lng = e.latlng.lng;
        if (typeof opts.onMove === 'function') opts.onMove(e.latlng.lat, e.latlng.lng);
    });

    if (typeof ResizeObserver !== 'undefined') {
        var ro = new ResizeObserver(function () {
            if (canvas.offsetWidth > 0 && canvas.offsetHeight > 0) {
                map.invalidateSize();
                map.setView(marker.getLatLng(), map.getZoom(), { animate: false });
            }
        });
        ro.observe(canvas);
    } else {
        setTimeout(function () { map.invalidateSize(); }, 250);
    }

    return {
        map: map,
        setViewMode: function (nextMode) {
            mode = nextMode === 'street' ? 'street' : 'satellite';
            state.viewMode = mode;
            if (mode === 'satellite') {
                if (map.hasLayer(streetLayer)) map.removeLayer(streetLayer);
                if (!map.hasLayer(satLayer)) satLayer.addTo(map);
            } else {
                if (map.hasLayer(satLayer)) map.removeLayer(satLayer);
                if (!map.hasLayer(streetLayer)) streetLayer.addTo(map);
            }
        },
        setPosition: function (la, ln, zoom) {
            state.lat = la; state.lng = ln;
            if (zoom) state.zoom = zoom;
            marker.setLatLng([la, ln]);
            map.setView([la, ln], Math.min(20, zoom || Math.max(map.getZoom(), 19)), { animate: true });
            setTimeout(function () { map.invalidateSize(); }, 60);
        }
    };
}

// Register global NuahnMapProvider for nu_map_picker (public/assets/map-picker.js)
window.NuahnMapProvider = {
    mount: function (container, opts) {
        var canvas = container.querySelector('[data-mp-canvas]') || container;
        var state = { lat: opts.lat || 53.5461, lng: opts.lng || -113.4938, zoom: opts.zoom || 19, viewMode: 'satellite' };
        var active = null;

        if (!nuahnHasGoogleKey()) {
            return mountLeafletPicker(canvas, state, opts);
        }

        var fallbackDone = false;
        function activateFallback() {
            if (fallbackDone) return;
            fallbackDone = true;
            active = mountLeafletPicker(canvas, state, opts);
        }
        _nuGoogleAuthFallbacks.push(activateFallback);

        nuahnLoadGoogleMaps().then(function () {
            return Promise.all([
                google.maps.importLibrary('maps'),
                google.maps.importLibrary('marker'),
                google.maps.importLibrary('core')
            ]);
        }).then(function (libs) {
            if (fallbackDone || _nuGoogleFailed) return;
            var mapsLib = libs[0], markerLib = libs[1], coreLib = libs[2];
            canvas.innerHTML = '';
            var gMap = new mapsLib.Map(canvas, {
                center: { lat: state.lat, lng: state.lng },
                zoom: state.zoom,
                mapTypeId: state.viewMode === 'street' ? 'roadmap' : 'satellite',
                tilt: 0,
                mapId: nuahnGoogleMapId(),
                colorScheme: nuahnGoogleColorScheme(coreLib),
                gestureHandling: 'cooperative',
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: false,
                rotateControl: false,
                internalUsageAttributionIds: ['gmp_git_agentskills_v1']
            });

            var pinWrap = nuahnMakeEl(nuahnPinHtml(true), 'nu-leaflet-pin-wrap');
            var adv = new markerLib.AdvancedMarkerElement({
                map: gMap,
                position: { lat: state.lat, lng: state.lng },
                gmpDraggable: true
            });
            adv.append(pinWrap);

            function handleMove(la, ln) {
                state.lat = la; state.lng = ln;
                if (typeof opts.onMove === 'function') opts.onMove(la, ln);
            }

            adv.addListener('dragend', function () {
                var p = adv.position;
                if (!p) return;
                var la = typeof p.lat === 'function' ? p.lat() : Number(p.lat);
                var ln = typeof p.lng === 'function' ? p.lng() : Number(p.lng);
                handleMove(la, ln);
            });

            gMap.addListener('click', function (e) {
                if (!e || !e.latLng) return;
                var la = e.latLng.lat(), ln = e.latLng.lng();
                adv.position = { lat: la, lng: ln };
                handleMove(la, ln);
            });

            active = {
                map: gMap,
                setViewMode: function (nextMode) {
                    state.viewMode = nextMode === 'street' ? 'street' : 'satellite';
                    gMap.setMapTypeId(state.viewMode === 'street' ? 'roadmap' : 'satellite');
                    gMap.setTilt(0);
                },
                setPosition: function (la, ln, zoom) {
                    state.lat = la; state.lng = ln;
                    if (zoom) state.zoom = zoom;
                    adv.position = { lat: la, lng: ln };
                    gMap.panTo({ lat: la, lng: ln });
                    if (zoom) gMap.setZoom(zoom);
                    gMap.setTilt(0);
                }
            };
        }).catch(function () {
            activateFallback();
        });

        return {
            setViewMode: function (nextMode) {
                state.viewMode = nextMode === 'street' ? 'street' : 'satellite';
                if (active && active.setViewMode) active.setViewMode(state.viewMode);
            },
            setPosition: function (la, ln, zoom) {
                state.lat = la; state.lng = ln;
                if (zoom) state.zoom = zoom;
                if (active && active.setPosition) active.setPosition(la, ln, zoom);
            }
        };
    },
    geocode: nuahnGeocode,
    autocomplete: nuahnAutocomplete,
    resolvePlace: nuahnResolvePlace,
    reverse: nuahnReverse
};

// ---------- Single-Pin Aerial House Snapshot Map (track.php) ----------
function nuahnMountPinMap(el, opts) {
    if (!el) return;
    opts = opts || {};
    var lat = Number(opts.lat), lng = Number(opts.lng);
    if (isNaN(lat) || isNaN(lng)) return;
    var zoom = opts.zoom || 19;
    var markerHtml = opts.markerHtml || nuahnPinHtml(true);

    function mountLeaflet() {
        if (typeof L === 'undefined') return;
        el.innerHTML = '';
        var map = L.map(el, { zoomControl: false, attributionControl: true, scrollWheelZoom: false }).setView([lat, lng], Math.min(19, zoom));
        var sat = nuahnSatelliteTileSpec();
        L.tileLayer(sat.url, sat.options).addTo(map);
        var ic = L.divIcon({
            className: '',
            html: markerHtml,
            iconSize: opts.iconSize || [30, 30],
            iconAnchor: opts.iconAnchor || [15, 30]
        });
        L.marker([lat, lng], { icon: ic, keyboard: false }).addTo(map);
    }

    if (!nuahnHasGoogleKey()) {
        mountLeaflet();
        return;
    }

    var fallbackDone = false;
    function activateFallback() {
        if (fallbackDone) return;
        fallbackDone = true;
        mountLeaflet();
    }
    _nuGoogleAuthFallbacks.push(activateFallback);

    nuahnLoadGoogleMaps().then(function () {
        return Promise.all([
            google.maps.importLibrary('maps'),
            google.maps.importLibrary('marker'),
            google.maps.importLibrary('core')
        ]);
    }).then(function (libs) {
        if (fallbackDone || _nuGoogleFailed) return;
        var mapsLib = libs[0], markerLib = libs[1], coreLib = libs[2];
        el.innerHTML = '';
        var gMap = new mapsLib.Map(el, {
            center: { lat: lat, lng: lng },
            zoom: zoom,
            mapTypeId: 'satellite',
            tilt: 0,
            mapId: nuahnGoogleMapId(),
            colorScheme: nuahnGoogleColorScheme(coreLib),
            gestureHandling: 'cooperative',
            mapTypeControl: true,
            mapTypeControlOptions: { mapTypeIds: ['satellite', 'roadmap'] },
            streetViewControl: false,
            fullscreenControl: false,
            zoomControl: false,
            rotateControl: false,
            internalUsageAttributionIds: ['gmp_git_agentskills_v1']
        });
        var adv = new markerLib.AdvancedMarkerElement({
            map: gMap,
            position: { lat: lat, lng: lng }
        });
        adv.append(nuahnMakeEl(markerHtml));
    }).catch(function () {
        activateFallback();
    });
}
window.nuahnMountPinMap = nuahnMountPinMap;

// ---------- Multi-Pin Map (weather_map.php) ----------
function nuahnMountMultiPinMap(el, items, opts) {
    if (!el) return;
    opts = opts || {};
    var center = opts.center || [53.5461, -113.4938];
    var zoom = opts.zoom || 5;
    var maxZoom = opts.maxZoom || 11;
    var buildPopup = typeof opts.buildPopup === 'function' ? opts.buildPopup : null;

    function mountLeaflet() {
        if (typeof L === 'undefined') return;
        el.innerHTML = '';
        var map = L.map(el).setView(center, zoom);
        nuahnTileLayer(map);
        var bounds = [];
        (items || []).forEach(function (m) {
            if (!m || !m.lat || !m.lng) return;
            bounds.push([m.lat, m.lng]);
            var cm = L.circleMarker([m.lat, m.lng], {
                radius: 9,
                fillColor: m.color || '#0f766e',
                color: '#fff',
                weight: 2,
                opacity: 1,
                fillOpacity: 0.9
            }).addTo(map);
            if (buildPopup) cm.bindPopup(buildPopup(m));
        });
        if (bounds.length) {
            map.fitBounds(bounds, { padding: [40, 40], maxZoom: maxZoom });
        }
    }

    if (!nuahnHasGoogleKey()) {
        mountLeaflet();
        return;
    }

    var fallbackDone = false;
    function activateFallback() {
        if (fallbackDone) return;
        fallbackDone = true;
        mountLeaflet();
    }
    _nuGoogleAuthFallbacks.push(activateFallback);

    nuahnLoadGoogleMaps().then(function () {
        return Promise.all([
            google.maps.importLibrary('maps'),
            google.maps.importLibrary('marker'),
            google.maps.importLibrary('core')
        ]);
    }).then(function (libs) {
        if (fallbackDone || _nuGoogleFailed) return;
        var mapsLib = libs[0], markerLib = libs[1], coreLib = libs[2];
        el.innerHTML = '';
        var gMap = new mapsLib.Map(el, {
            center: { lat: center[0], lng: center[1] },
            zoom: zoom,
            mapId: nuahnGoogleMapId(),
            colorScheme: nuahnGoogleColorScheme(coreLib),
            gestureHandling: 'cooperative',
            mapTypeControl: false,
            streetViewControl: false,
            internalUsageAttributionIds: ['gmp_git_agentskills_v1']
        });
        var infoWindow = new mapsLib.InfoWindow();
        var bounds = new coreLib.LatLngBounds();
        var count = 0;
        (items || []).forEach(function (m) {
            if (!m || !m.lat || !m.lng) return;
            var pos = { lat: Number(m.lat), lng: Number(m.lng) };
            bounds.extend(pos);
            count++;
            var dot = document.createElement('div');
            dot.style.cssText = 'width:18px;height:18px;border-radius:50%;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.35);cursor:pointer;background:' + (m.color || '#0f766e');
            var adv = new markerLib.AdvancedMarkerElement({
                map: gMap,
                position: pos,
                title: m.title || 'Job'
            });
            adv.append(dot);
            if (buildPopup) {
                adv.addListener('click', function () {
                    infoWindow.setContent(buildPopup(m));
                    infoWindow.open({ map: gMap, anchor: adv });
                });
            }
        });
        if (count > 0) {
            gMap.fitBounds(bounds, 40);
            google.maps.event.addListenerOnce(gMap, 'bounds_changed', function () {
                if (gMap.getZoom() > maxZoom) gMap.setZoom(maxZoom);
            });
        }
    }).catch(function () {
        activateFallback();
    });
}
window.nuahnMountMultiPinMap = nuahnMountMultiPinMap;

// ---------- Generic initMap / addMarker / lazyMap (Google Maps Primary -> Jawg/Leaflet Fallback) ----------
function initMap(mapId, options) {
    options = options || {};
    var el = typeof mapId === 'string' ? document.getElementById(mapId) : mapId;
    var lat = options.lat !== undefined ? Number(options.lat) : 53.5461;
    var lng = options.lng !== undefined ? Number(options.lng) : -113.4938;
    var zoom = options.zoom !== undefined ? Number(options.zoom) : 12;
    var selectable = !!options.selectable;
    var onSelect = options.onSelect;

    if (!el) return null;

    if (!nuahnHasGoogleKey()) {
        var lMap = L.map(el, { scrollWheelZoom: false }).setView([lat, lng], zoom);
        nuahnTileLayer(lMap);
        var lMarker;
        if (selectable) {
            lMap.on('click', function (e) {
                var sLat = e.latlng.lat.toFixed(6);
                var sLng = e.latlng.lng.toFixed(6);
                if (lMarker) lMap.removeLayer(lMarker);
                lMarker = L.marker([sLat, sLng]).addTo(lMap);
                if (typeof onSelect === 'function') onSelect(sLat, sLng);
            });
        }
        return lMap;
    }

    var queuedMarkers = [];
    var facade = {
        _nuFacade: true,
        _mode: 'pending',
        _gMap: null,
        _gInfo: null,
        _markerLib: null,
        _lMap: null,
        invalidateSize: function () {
            if (this._lMap && typeof this._lMap.invalidateSize === 'function') this._lMap.invalidateSize();
        },
        setView: function (coords, z) {
            if (this._lMap) { this._lMap.setView(coords, z); return this; }
            if (this._gMap && Array.isArray(coords)) {
                this._gMap.setCenter({ lat: Number(coords[0]), lng: Number(coords[1]) });
                if (z) this._gMap.setZoom(Number(z));
            }
            return this;
        },
        _addMarker: function (mla, mln, popupText) {
            if (this._mode === 'leaflet' && this._lMap) {
                var mk = L.marker([mla, mln]).addTo(this._lMap);
                if (popupText) {
                    var sp = document.createElement('span');
                    sp.textContent = String(popupText);
                    mk.bindPopup(sp);
                }
                return mk;
            }
            if (this._mode === 'google' && this._gMap && this._markerLib) {
                var adv = new this._markerLib.AdvancedMarkerElement({
                    map: this._gMap,
                    position: { lat: Number(mla), lng: Number(mln) },
                    title: popupText ? String(popupText) : ''
                });
                if (popupText && this._gInfo) {
                    var gMapRef = this._gMap;
                    var infoRef = this._gInfo;
                    adv.addListener('click', function () {
                        var sp = document.createElement('span');
                        sp.textContent = String(popupText);
                        infoRef.setContent(sp);
                        infoRef.open({ map: gMapRef, anchor: adv });
                    });
                }
                return adv;
            }
            queuedMarkers.push([mla, mln, popupText]);
            return null;
        }
    };

    var fallbackDone = false;
    function activateFallback() {
        if (fallbackDone || typeof L === 'undefined') return;
        fallbackDone = true;
        el.innerHTML = '';
        var lMap = L.map(el, { scrollWheelZoom: false }).setView([lat, lng], zoom);
        nuahnTileLayer(lMap);
        var lMarker;
        if (selectable) {
            lMap.on('click', function (e) {
                var sLat = e.latlng.lat.toFixed(6);
                var sLng = e.latlng.lng.toFixed(6);
                if (lMarker) lMap.removeLayer(lMarker);
                lMarker = L.marker([sLat, sLng]).addTo(lMap);
                if (typeof onSelect === 'function') onSelect(sLat, sLng);
            });
        }
        facade._mode = 'leaflet';
        facade._lMap = lMap;
        queuedMarkers.forEach(function (m) { facade._addMarker(m[0], m[1], m[2]); });
        queuedMarkers = [];
    }
    _nuGoogleAuthFallbacks.push(activateFallback);

    nuahnLoadGoogleMaps().then(function () {
        return Promise.all([
            google.maps.importLibrary('maps'),
            google.maps.importLibrary('marker'),
            google.maps.importLibrary('core')
        ]);
    }).then(function (libs) {
        if (fallbackDone || _nuGoogleFailed) return;
        var mapsLib = libs[0], markerLib = libs[1], coreLib = libs[2];
        el.innerHTML = '';
        var gMap = new mapsLib.Map(el, {
            center: { lat: lat, lng: lng },
            zoom: zoom,
            mapId: nuahnGoogleMapId(),
            colorScheme: nuahnGoogleColorScheme(coreLib),
            gestureHandling: 'cooperative',
            mapTypeControl: false,
            streetViewControl: false,
            internalUsageAttributionIds: ['gmp_git_agentskills_v1']
        });
        facade._mode = 'google';
        facade._gMap = gMap;
        facade._gInfo = new mapsLib.InfoWindow();
        facade._markerLib = markerLib;

        var selMarker = null;
        if (selectable) {
            gMap.addListener('click', function (e) {
                if (!e || !e.latLng) return;
                var sLat = e.latLng.lat().toFixed(6);
                var sLng = e.latLng.lng().toFixed(6);
                if (!selMarker) {
                    selMarker = new markerLib.AdvancedMarkerElement({
                        map: gMap,
                        position: { lat: Number(sLat), lng: Number(sLng) }
                    });
                } else {
                    selMarker.position = { lat: Number(sLat), lng: Number(sLng) };
                }
                if (typeof onSelect === 'function') onSelect(sLat, sLng);
            });
        }

        queuedMarkers.forEach(function (m) { facade._addMarker(m[0], m[1], m[2]); });
        queuedMarkers = [];
    }).catch(function () {
        activateFallback();
    });

    return facade;
}

// Add a marker to an existing map (text-safe popup to prevent DOM XSS)
function addMarker(map, lat, lng, popupText) {
    if (!map) return null;
    if (map._nuFacade && typeof map._addMarker === 'function') {
        return map._addMarker(lat, lng, popupText);
    }
    var marker = L.marker([lat, lng]).addTo(map);
    if (popupText) {
        var el = document.createElement('span');
        el.textContent = String(popupText);
        marker.bindPopup(el);
    }
    return marker;
}

// Create a small read-only map on demand from data-lat/data-lng/data-title attributes.
function lazyMap(mapId) {
    var el = document.getElementById(mapId);
    if (!el || el._nuahnMap || (!nuahnHasGoogleKey() && typeof L === 'undefined')) {
        if (el && el._nuahnMap && typeof el._nuahnMap.invalidateSize === 'function') {
            setTimeout(function () { el._nuahnMap.invalidateSize(); }, 50);
        }
        return el ? el._nuahnMap : null;
    }
    var lat = parseFloat(el.dataset.lat), lng = parseFloat(el.dataset.lng);
    if (isNaN(lat) || isNaN(lng)) return null;
    var map = initMap(mapId, { lat: lat, lng: lng, zoom: 13 });
    addMarker(map, lat, lng, el.dataset.title || null);
    el._nuahnMap = map;
    if (map && typeof map.invalidateSize === 'function') {
        setTimeout(function () { map.invalidateSize(); }, 360);
    }
    return map;
}

// ---------- Mini Route Preview Maps (service.php & snow_event.php) ----------
function mountLeafletMiniMap(el, pts) {
    if (typeof L === 'undefined') return;
    el.innerHTML = '';
    var map = L.map(el, {
        zoomControl: false,
        dragging: false,
        scrollWheelZoom: false,
        doubleClickZoom: false,
        boxZoom: false,
        keyboard: false,
        tap: false,
        attributionControl: true
    });
    nuahnTileLayer(map);
    var line = L.polyline(pts, {
        color: getComputedStyle(document.documentElement).getPropertyValue('--primary').trim() || '#0F5E8C',
        weight: 4,
        dashArray: '6 8',
        opacity: 0.9
    }).addTo(map);
    var startIc = L.divIcon({ className: '', html: '<div class="nu-mini-dot nu-mini-dot--pro"></div>', iconSize: [16, 16], iconAnchor: [8, 8] });
    var endIc = L.divIcon({ className: '', html: '<div class="nu-mini-dot nu-mini-dot--home"></div>', iconSize: [18, 18], iconAnchor: [9, 9] });
    L.marker(pts[0], { icon: startIc, interactive: false }).addTo(map);
    L.marker(pts[pts.length - 1], { icon: endIc, interactive: false }).addTo(map);
    map.fitBounds(line.getBounds(), { padding: [22, 22] });
    if (typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(function () {
            if (el.offsetWidth > 0 && el.offsetHeight > 0) {
                map.invalidateSize();
                map.fitBounds(line.getBounds(), { padding: [22, 22] });
            }
        }).observe(el);
    }
}

function nuInitMiniMaps() {
    var routes = [
        [[53.5320, -113.5240], [53.5365, -113.5150], [53.5415, -113.5050], [53.5461, -113.4938]],
        [[53.5560, -113.5320], [53.5515, -113.5180], [53.5485, -113.5060], [53.5450, -113.4950]],
        [[53.5180, -113.5420], [53.5235, -113.5310], [53.5290, -113.5190], [53.5355, -113.5080]]
    ];
    document.querySelectorAll('[data-nu-minimap]').forEach(function (el) {
        if (el._nuMiniMounted) return;
        el._nuMiniMounted = true;
        var idx = Math.abs(parseInt(el.getAttribute('data-nu-minimap'), 10) || 0) % routes.length;
        var pts = routes[idx];

        if (!nuahnHasGoogleKey()) {
            mountLeafletMiniMap(el, pts);
            return;
        }

        var fallbackDone = false;
        function activateFallback() {
            if (fallbackDone) return;
            fallbackDone = true;
            mountLeafletMiniMap(el, pts);
        }
        _nuGoogleAuthFallbacks.push(activateFallback);

        nuahnLoadGoogleMaps().then(function () {
            return Promise.all([
                google.maps.importLibrary('maps'),
                google.maps.importLibrary('marker'),
                google.maps.importLibrary('core')
            ]);
        }).then(function (libs) {
            if (fallbackDone || _nuGoogleFailed) return;
            var mapsLib = libs[0], markerLib = libs[1], coreLib = libs[2];
            var path = pts.map(function (p) { return { lat: p[0], lng: p[1] }; });
            el.innerHTML = '';
            var gMap = new mapsLib.Map(el, {
                center: path[Math.floor(path.length / 2)],
                zoom: 13,
                mapId: nuahnGoogleMapId(),
                colorScheme: nuahnGoogleColorScheme(coreLib),
                disableDefaultUI: true,
                gestureHandling: 'none',
                keyboardShortcuts: false,
                clickableIcons: false,
                internalUsageAttributionIds: ['gmp_git_agentskills_v1']
            });
            var primary = getComputedStyle(document.documentElement).getPropertyValue('--primary').trim() || '#0F5E8C';
            new mapsLib.Polyline({
                map: gMap,
                path: path,
                strokeColor: primary,
                strokeOpacity: 0,
                icons: [{
                    icon: { path: 'M 0,-1 0,1', strokeOpacity: 0.9, scale: 3, strokeColor: primary },
                    offset: '0',
                    repeat: '14px'
                }]
            });
            var mStart = new markerLib.AdvancedMarkerElement({ map: gMap, position: path[0] });
            mStart.append(nuahnMakeEl('<div class="nu-mini-dot nu-mini-dot--pro"></div>'));
            var mEnd = new markerLib.AdvancedMarkerElement({ map: gMap, position: path[path.length - 1] });
            mEnd.append(nuahnMakeEl('<div class="nu-mini-dot nu-mini-dot--home"></div>'));
            var bounds = new coreLib.LatLngBounds();
            path.forEach(function (pt) { bounds.extend(pt); });
            gMap.fitBounds(bounds, 22);
        }).catch(function () {
            activateFallback();
        });
    });
}
window.nuInitMiniMaps = nuInitMiniMaps;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', nuInitMiniMaps);
} else {
    nuInitMiniMaps();
}
