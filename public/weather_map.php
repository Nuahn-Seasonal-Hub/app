<?php
// public/weather_map.php — Interactive Leaflet Weather Risk Map for jobs & alerts.
require_once("../config/init.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

$role    = $_SESSION['role'] ?? 'client';
$uid     = (int) $_SESSION['user_id'];
$isStaff = in_array($role, ['superadmin', 'manager', 'admin'], true);

$jobs   = [];
$alerts = [];

try {
    if ($isStaff) {
        $stmt = $pdo->query("
            SELECT
                j.id, j.title, j.city,
                COALESCE(j.latitude, j.location_lat) AS lat,
                COALESCE(j.longitude, j.location_lng) AS lng,
                j.location_address, j.job_date, j.status,
                wf.temperature, wf.rain_probability, wf.wind_speed, wf.weather_description
            FROM jobs j
            LEFT JOIN weather_forecasts wf
                ON LOWER(wf.city) = LOWER(j.city)
               AND wf.forecast_date = DATE(COALESCE(j.job_date, CURDATE()))
            WHERE COALESCE(j.latitude, j.location_lat) IS NOT NULL
              AND COALESCE(j.longitude, j.location_lng) IS NOT NULL
            ORDER BY j.created_at DESC
            LIMIT 200
        ");
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        // Non-staff users only see their own posted jobs or jobs they are approved to work on (no cross-user address/GPS leak)
        $stmt = $pdo->prepare("
            SELECT
                j.id, j.title, j.city,
                COALESCE(j.latitude, j.location_lat) AS lat,
                COALESCE(j.longitude, j.location_lng) AS lng,
                j.location_address, j.job_date, j.status,
                wf.temperature, wf.rain_probability, wf.wind_speed, wf.weather_description
            FROM jobs j
            LEFT JOIN weather_forecasts wf
                ON LOWER(wf.city) = LOWER(j.city)
               AND wf.forecast_date = DATE(COALESCE(j.job_date, CURDATE()))
            WHERE COALESCE(j.latitude, j.location_lat) IS NOT NULL
              AND COALESCE(j.longitude, j.location_lng) IS NOT NULL
              AND (
                  j.client_id = ?
                  OR EXISTS (
                      SELECT 1 FROM applications a
                      WHERE a.job_id = j.id AND a.provider_id = ? AND a.status IN ('approved', 'accepted')
                  )
              )
            ORDER BY j.created_at DESC
            LIMIT 100
        ");
        $stmt->execute([$uid, $uid]);
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $jobs = [];
}

try {
    $aStmt = $pdo->query("
        SELECT * FROM weather_alerts
        WHERE forecast_date >= CURDATE()
        ORDER BY forecast_date ASC
        LIMIT 15
    ");
    $alerts = $aStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $alerts = [];
}

$markers = [];
foreach ($jobs as $j) {
    $rain = (int) ($j['rain_probability'] ?? 0);
    $wind = (float) ($j['wind_speed'] ?? 0);
    $risk = ($rain >= 70 || $wind >= 40) ? 'high' : (($rain >= 40 || $wind >= 20) ? 'moderate' : 'low');
    $markers[] = [
        'id'    => (int) $j['id'],
        'title' => $j['title'],
        'city'  => $j['city'] ?: $j['location_address'],
        'lat'   => (float) $j['lat'],
        'lng'   => (float) $j['lng'],
        'temp'  => $j['temperature'],
        'rain'  => $rain,
        'wind'  => $wind,
        'desc'  => $j['weather_description'] ?: 'No forecast synced',
        'risk'  => $risk,
    ];
}

include_once("../includes/header.php");
$inWs = isset($_SESSION['user_id']);
?>
<?php if ($inWs): nu_workspace_open(nu_workspace_role(), 'wmap'); ?>
  <header class="pd-head">
    <div>
      <h1>Weather Risk Map</h1>
      <p>Active jobs overlaid with synced weather forecasts and risk severity across Canadian cities.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <a class="btn btn-soft btn-sm" href="<?= nu_e(nu_url('public/calendar.php')) ?>"><?= nu_lucide('calendar', 14) ?> Weather Calendar</a>
      <?php if ($isStaff): ?>
        <a class="btn btn-soft btn-sm" href="<?= nu_e(nu_url('public/weather_jobs_report.php')) ?>" data-spa-link><?= nu_lucide('cloud-rain', 14) ?> Weather Report</a>
        <button type="button" class="btn btn-primary btn-sm" id="syncWxBtn"><?= nu_lucide('refresh-cw', 14) ?> Sync Forecasts</button>
      <?php endif; ?>
    </div>
  </header>
<?php else: ?>
<div class="nu-wrap">
  <?php
    $heroActs = '<a class="btn btn-soft btn-sm" href="' . nu_e(nu_url('public/calendar.php')) . '">' . nu_lucide('calendar', 14) . ' Weather Calendar</a>';
    $asideHtml = '<div class="nu-glass-card" style="display:flex;justify-content:space-between;align-items:center;gap:12px">'
               . '<div><div style="font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.08em">Active Pins</div><div style="font-size:1.35rem;font-weight:800" class="nu-tabnums">' . count($markers) . '</div></div>'
               . '<div style="display:flex;gap:6px;flex-wrap:wrap"><span class="nu-pill nu-pill--danger">High</span><span class="nu-pill nu-pill--warn">Mod</span><span class="nu-pill nu-pill--ok">Low</span></div>'
               . '</div>';
    nu_page_hero('Live Weather Sync', 'Weather <span>Risk Map</span>', 'Active jobs overlaid with synced weather forecasts and risk severity across Canadian cities.', $heroActs, $asideHtml);
  ?>
<?php endif; ?>

  <?php if ($alerts): ?>
    <div class="nu-alert-strip">
      <div style="display:flex;align-items:center;gap:8px;font-weight:700;font-size:13.5px;margin-bottom:8px">
        <?= nu_lucide('alert-triangle', 16) ?> Active Weather Alerts (<?= count($alerts) ?>)
      </div>
      <ul style="margin:0;padding-left:18px;font-size:12.5px;display:flex;flex-direction:column;gap:4px">
        <?php foreach (array_slice($alerts, 0, 5) as $al): ?>
          <li>
            <strong><?= nu_e($al['city']) ?> (<?= nu_e($al['forecast_date']) ?>)</strong> —
            <?= nu_e($al['alert_type']) ?>: <?= nu_e($al['message']) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <div class="nu-map-frame">
    <div id="nuWeatherMap" style="height:540px;width:100%"></div>
  </div>
<?php if ($inWs) { nu_workspace_close(); } else { echo '</div>'; } ?>

<script>
(function () {
  var markers = <?= json_encode($markers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>;
  var csrfToken = <?= json_encode(nu_csrf_token(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var colors = { high: '#dc2626', moderate: '#d97706', low: '#0f766e' };
  function buildPopup(m) {
    var pop = document.createElement('div');
    var strong = document.createElement('strong');
    strong.textContent = m.title || 'Job';
    pop.appendChild(strong);
    pop.appendChild(document.createElement('br'));
    pop.appendChild(document.createTextNode(m.city || ''));
    pop.appendChild(document.createElement('br'));
    pop.appendChild(document.createTextNode('Risk: '));
    var b = document.createElement('b');
    b.textContent = String(m.risk || 'low').toUpperCase();
    pop.appendChild(b);
    pop.appendChild(document.createElement('br'));
    var stats = 'Precip: ' + Number(m.rain || 0) + '% · Wind: ' + Number(m.wind || 0) + ' km/h' + (m.temp !== null && m.temp !== '' ? ' · Temp: ' + m.temp + '°C' : '');
    pop.appendChild(document.createTextNode(stats));
    return pop;
  }
  var items = markers.map(function (m) {
    return Object.assign({}, m, { color: colors[m.risk] || '#0f766e' });
  });
  var mapEl = document.getElementById('nuWeatherMap');
  if (typeof window.nuahnMountMultiPinMap === 'function') {
    window.nuahnMountMultiPinMap(mapEl, items, { center: [53.5461, -113.4938], zoom: 5, maxZoom: 11, buildPopup: buildPopup });
  } else if (window.L && mapEl) {
    var map = L.map(mapEl).setView([53.5461, -113.4938], 5);
    if (typeof nuahnTileLayer === 'function') { nuahnTileLayer(map); }
    else { L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(map); }
    var bounds = [];
    items.forEach(function (m) {
      if (!m.lat || !m.lng) return;
      bounds.push([m.lat, m.lng]);
      L.circleMarker([m.lat, m.lng], { radius: 9, fillColor: m.color, color: '#fff', weight: 2, opacity: 1, fillOpacity: 0.9 }).addTo(map).bindPopup(buildPopup(m));
    });
    if (bounds.length) map.fitBounds(bounds, { padding: [40, 40], maxZoom: 11 });
  }

  var btn = document.getElementById('syncWxBtn');
  if (btn) {
    btn.addEventListener('click', function () {
      btn.disabled = true;
      btn.textContent = 'Syncing…';
      var fd = new FormData();
      fd.append('_csrf', csrfToken);
      fetch('weather_sync.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) { alert(d.message || 'Done'); location.reload(); })
        .catch(function () { alert('Sync failed.'); btn.disabled = false; btn.textContent = 'Sync Forecasts Now'; });
    });
  }
})();
</script>
<?php include_once("../includes/footer.php"); ?>
