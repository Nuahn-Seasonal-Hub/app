<?php
// public/weather_map.php — Interactive Leaflet Weather Risk Map for jobs & alerts.
require_once("../config/init.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

$role    = $_SESSION['role'] ?? 'client';
$isStaff = in_array($role, ['superadmin', 'manager', 'admin'], true);

$jobs   = [];
$alerts = [];

try {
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
?>
<main class="nu-wrap">
  <?php
    $heroActs = '<a class="btn btn-soft btn-sm" href="' . nu_e(nu_url('public/weather_jobs_report.php')) . '">' . nu_lucide('cloud-rain', 14) . ' Weather Report</a>'
              . '<a class="btn btn-soft btn-sm" href="' . nu_e(nu_url('public/calendar.php')) . '">' . nu_lucide('calendar', 14) . ' Weather Calendar</a>';
    if ($isStaff) {
        $heroActs .= '<button type="button" class="btn btn-primary btn-sm" id="syncWxBtn">' . nu_lucide('refresh-cw', 14) . ' Sync Forecasts</button>';
    }
    $asideHtml = '<div class="nu-glass-card" style="display:flex;justify-content:space-between;align-items:center;gap:12px">'
               . '<div><div style="font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.08em">Active Pins</div><div style="font-size:1.35rem;font-weight:800" class="nu-tabnums">' . count($markers) . '</div></div>'
               . '<div style="display:flex;gap:6px;flex-wrap:wrap"><span class="nu-pill nu-pill--danger">High</span><span class="nu-pill nu-pill--warn">Mod</span><span class="nu-pill nu-pill--ok">Low</span></div>'
               . '</div>';
    nu_page_hero('Live Weather Sync', 'Weather <span>Risk Map</span>', 'Active jobs overlaid with synced weather forecasts and risk severity across Canadian cities.', $heroActs, $asideHtml);
  ?>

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
</main>

<script>
(function () {
  var markers = <?= json_encode($markers, JSON_UNESCAPED_SLASHES) ?>;
  var map = L.map('nuWeatherMap').setView([53.5461, -113.4938], 5);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);

  var colors = { high: '#dc2626', moderate: '#d97706', low: '#0f766e' };
  var bounds = [];
  markers.forEach(function (m) {
    if (!m.lat || !m.lng) return;
    bounds.push([m.lat, m.lng]);
    var c = colors[m.risk] || '#0f766e';
    L.circleMarker([m.lat, m.lng], {
      radius: 9,
      fillColor: c,
      color: '#fff',
      weight: 2,
      opacity: 1,
      fillOpacity: 0.9
    }).addTo(map).bindPopup(
      '<strong>' + (m.title || 'Job') + '</strong><br>' +
      (m.city || '') + '<br>' +
      'Risk: <b>' + m.risk.toUpperCase() + '</b><br>' +
      'Precip: ' + m.rain + '% · Wind: ' + m.wind + ' km/h' +
      (m.temp !== null ? ' · Temp: ' + m.temp + '°C' : '')
    );
  });
  if (bounds.length) {
    map.fitBounds(bounds, { padding: [40, 40], maxZoom: 11 });
  }

  var btn = document.getElementById('syncWxBtn');
  if (btn) {
    btn.addEventListener('click', function () {
      btn.disabled = true;
      btn.textContent = 'Syncing…';
      fetch('weather_sync.php', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) { alert(d.message || 'Done'); location.reload(); })
        .catch(function () { alert('Sync failed.'); btn.disabled = false; btn.textContent = 'Sync Forecasts Now'; });
    });
  }
})();
</script>
<?php include_once("../includes/footer.php"); ?>
