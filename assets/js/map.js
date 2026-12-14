// assets/js/map.js — Leaflet + Jawg Maps & Jawg Places helpers shared across all Nuahn map components.
// Automatically adapts map styles to light/dark theme AND active 4-season identity (Winter / Spring / Summer / Fall).

var NUAHN_TILES = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
var _nuahnMapLayers = [];

function nuahnMapTheme() {
    return (document.documentElement.getAttribute('data-theme') === 'dark') ? 'dark' : 'light';
}

function nuahnMapSeason() {
    return document.documentElement.getAttribute('data-season') || 'winter';
}

function nuahnTileSpec(theme, season) {
    var cfg = window.NUAHN_MAP_CFG || {};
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
        var cfg = window.NUAHN_MAP_CFG || {};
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

// ---------- Jawg Places Geocoding / Autocomplete / Reverse (with Nominatim fallback) ----------
function nuahnJawgToken() {
    var cfg = window.NUAHN_MAP_CFG || {};
    return cfg.jawg_token || '';
}

function nuahnGeocode(text) {
    var q = String(text || '').trim();
    if (!q) return Promise.resolve(null);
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

function nuahnAutocomplete(text) {
    var q = String(text || '').trim();
    if (q.length < 3) return Promise.resolve([]);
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

function nuahnReverse(lat, lng) {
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

// Legacy callback wrapper
function reverseGeocode(lat, lng, callback) {
    nuahnReverse(lat, lng).then(function (label) {
        if (typeof callback === 'function') callback(label || '');
    });
}

// Custom seasonal pin icon for Leaflet markers
function nuahnPinIcon() {
    return L.divIcon({
        className: 'nu-leaflet-pin-wrap',
        html: '<div class="nu-leaflet-pin"><svg viewBox="0 0 24 32" width="34" height="44" aria-hidden="true"><path d="M12 1C6.2 1 1.5 5.7 1.5 11.5C1.5 19.4 12 31 12 31S22.5 19.4 22.5 11.5C22.5 5.7 17.8 1 12 1Z" fill="currentColor" stroke="#fff" stroke-width="2"/><circle cx="12" cy="11.5" r="4.2" fill="#fff"/></svg></div>',
        iconSize: [34, 44],
        iconAnchor: [17, 42]
    });
}

// Register global NuahnMapProvider for nu_map_picker (public/assets/map-picker.js)
window.NuahnMapProvider = {
    mount: function (container, opts) {
        if (typeof L === 'undefined') return null;
        var canvas = container.querySelector('[data-mp-canvas]') || container;
        var lat = opts.lat || 53.5461, lng = opts.lng || -113.4938;
        var map = L.map(canvas, {
            scrollWheelZoom: false,
            zoomControl: true,
            attributionControl: true
        }).setView([lat, lng], 15);
        nuahnTileLayer(map);

        var marker = L.marker([lat, lng], {
            draggable: true,
            icon: nuahnPinIcon()
        }).addTo(map);

        marker.on('dragend', function () {
            var pos = marker.getLatLng();
            if (typeof opts.onMove === 'function') opts.onMove(pos.lat, pos.lng);
        });
        map.on('click', function (e) {
            marker.setLatLng(e.latlng);
            if (typeof opts.onMove === 'function') opts.onMove(e.latlng.lat, e.latlng.lng);
        });

        // Ensure hidden wizard steps recalculate tile dimensions immediately when shown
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
            setPosition: function (la, ln, zoom) {
                marker.setLatLng([la, ln]);
                map.setView([la, ln], zoom || Math.max(map.getZoom(), 15), { animate: true });
                setTimeout(function () { map.invalidateSize(); }, 60);
            }
        };
    },
    geocode: nuahnGeocode,
    autocomplete: nuahnAutocomplete,
    reverse: nuahnReverse
};

// Initialize a map with optional click-to-select behavior
function initMap(mapId, options) {
    options = options || {};
    var lat = options.lat !== undefined ? options.lat : 53.5461;
    var lng = options.lng !== undefined ? options.lng : -113.4938;
    var zoom = options.zoom !== undefined ? options.zoom : 12;
    var selectable = !!options.selectable;
    var onSelect = options.onSelect;

    var map = L.map(mapId, { scrollWheelZoom: false }).setView([lat, lng], zoom);
    nuahnTileLayer(map);

    var marker;
    if (selectable) {
        map.on('click', function (e) {
            var selectedLat = e.latlng.lat.toFixed(6);
            var selectedLng = e.latlng.lng.toFixed(6);
            if (marker) map.removeLayer(marker);
            marker = L.marker([selectedLat, selectedLng]).addTo(map);
            if (typeof onSelect === 'function') onSelect(selectedLat, selectedLng);
        });
    }
    return map;
}

// Add a marker to an existing map (text-safe popup to prevent DOM XSS)
function addMarker(map, lat, lng, popupText) {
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
    if (!el || el._nuahnMap || typeof L === 'undefined') {
        if (el && el._nuahnMap) setTimeout(function () { el._nuahnMap.invalidateSize(); }, 50);
        return el ? el._nuahnMap : null;
    }
    var lat = parseFloat(el.dataset.lat), lng = parseFloat(el.dataset.lng);
    if (isNaN(lat) || isNaN(lng)) return null;
    var map = initMap(mapId, { lat: lat, lng: lng, zoom: 13 });
    addMarker(map, lat, lng, el.dataset.title || null);
    el._nuahnMap = map;
    setTimeout(function () { map.invalidateSize(); }, 360);
    return map;
}

// Auto-mount live Jawg route preview maps (nu_mini_map on service.php & snow_event.php)
function nuInitMiniMaps() {
    if (typeof L === 'undefined') return;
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
    });
}
window.nuInitMiniMaps = nuInitMiniMaps;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', nuInitMiniMaps);
} else {
    nuInitMiniMaps();
}
