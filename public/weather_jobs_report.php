<?php
// public/weather_jobs_report.php — Weather impact report for scheduled & active jobs.
require_once("../config/init.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}
$uid = (int) $_SESSION['user_id'];
$isStaff = in_array($_SESSION['role'] ?? '', STAFF_ROLES, true);

function nu_calc_weather_risk(float $rain, float $wind, ?float $temp): string
{
    if ($rain >= 70 || $wind >= 40 || ($temp !== null && $temp <= -20)) {
        return 'high';
    }
    if ($rain >= 40 || $wind >= 20 || ($temp !== null && $temp >= 35)) {
        return 'moderate';
    }
    return 'low';
}

$riskRaw = trim((string) ($_GET['risk'] ?? 'all'));
$riskFilter = in_array($riskRaw, ['all', 'high', 'moderate', 'low'], true) ? $riskRaw : 'all';
$rows       = [];
try {
    if ($isStaff) {
        $stmt = $pdo->query("
            SELECT
                j.id, j.title, j.city, j.job_date, j.status, j.payment_amount,
                c.category_name,
                wf.forecast_date, wf.temperature, wf.rain_probability, wf.wind_speed, wf.weather_description
            FROM jobs j
            LEFT JOIN job_categories c ON c.id = j.category_id
            LEFT JOIN weather_forecasts wf
                ON LOWER(wf.city) = LOWER(j.city)
               AND wf.forecast_date = DATE(COALESCE(j.job_date, CURDATE()))
            ORDER BY COALESCE(j.job_date, DATE(j.created_at)) DESC
            LIMIT 200
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $pdo->prepare("
            SELECT
                j.id, j.title, j.city, j.job_date, j.status, j.payment_amount,
                c.category_name,
                wf.forecast_date, wf.temperature, wf.rain_probability, wf.wind_speed, wf.weather_description
            FROM jobs j
            LEFT JOIN job_categories c ON c.id = j.category_id
            LEFT JOIN weather_forecasts wf
                ON LOWER(wf.city) = LOWER(j.city)
               AND wf.forecast_date = DATE(COALESCE(j.job_date, CURDATE()))
            WHERE j.client_id = ?
               OR EXISTS (
                   SELECT 1 FROM applications a
                   WHERE a.job_id = j.id AND a.provider_id = ? AND a.status IN ('approved', 'accepted')
               )
            ORDER BY COALESCE(j.job_date, DATE(j.created_at)) DESC
            LIMIT 100
        ");
        $stmt->execute([$uid, $uid]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $rows = [];
}

$counts = ['all' => 0, 'high' => 0, 'moderate' => 0, 'low' => 0];
$filtered = [];
foreach ($rows as $r) {
    $rain = (float) ($r['rain_probability'] ?? 0);
    $wind = (float) ($r['wind_speed'] ?? 0);
    $temp = $r['temperature'] !== null ? (float) $r['temperature'] : null;
    $risk = nu_calc_weather_risk($rain, $wind, $temp);
    $r['_risk'] = $risk;
    $counts['all']++;
    $counts[$risk]++;
    if ($riskFilter === 'all' || $riskFilter === $risk) {
        $filtered[] = $r;
    }
}

include_once("../includes/header.php");
?>
<?php nu_workspace_open(nu_workspace_role(), $isStaff ? 'weather' : 'wmap'); ?>
  <header class="pd-head">
    <div><h1>Weather Jobs Report</h1><p>Forecast risk assessment across scheduled seasonal jobs.</p></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn btn-primary btn-sm" href="<?= nu_e(nu_url('public/weather_map.php')) ?>"><?= nu_lucide('map', 14) ?> View Risk Map</a>
      <a class="btn btn-soft btn-sm" href="<?= nu_e(nu_url('public/calendar.php')) ?>"><?= nu_lucide('calendar', 14) ?> Weather Calendar</a>
    </div>
  </header>

  <div style="margin-bottom:18px">
    <nav class="filters" aria-label="Filter by risk">
      <a href="?risk=all"<?= $riskFilter === 'all' ? ' aria-current="true"' : '' ?>>All (<?= (int) $counts['all'] ?>)</a>
      <a href="?risk=high"<?= $riskFilter === 'high' ? ' aria-current="true"' : '' ?>>High Risk (<?= (int) $counts['high'] ?>)</a>
      <a href="?risk=moderate"<?= $riskFilter === 'moderate' ? ' aria-current="true"' : '' ?>>Moderate (<?= (int) $counts['moderate'] ?>)</a>
      <a href="?risk=low"<?= $riskFilter === 'low' ? ' aria-current="true"' : '' ?>>Low (<?= (int) $counts['low'] ?>)</a>
    </nav>
  </div>

  <div class="nu-table-card">
    <table class="nu-table">
      <thead>
        <tr>
          <th>Job</th>
          <th>City</th>
          <th>Date</th>
          <th>Forecast</th>
          <th>Risk</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$filtered): ?>
          <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:28px">No jobs match this risk filter.</td></tr>
        <?php else: ?>
          <?php foreach ($filtered as $r):
            $riskCls = $r['_risk'] === 'high' ? 'nu-pill--danger' : ($r['_risk'] === 'moderate' ? 'nu-pill--warn' : 'nu-pill--ok');
          ?>
            <tr>
              <td>
                <div style="font-weight:600"><?= nu_e($r['title']) ?></div>
                <?php if (!empty($r['category_name'])): ?>
                  <div style="font-size:11.5px;color:var(--muted)"><?= nu_e($r['category_name']) ?></div>
                <?php endif; ?>
              </td>
              <td style="color:var(--muted)"><?= nu_e($r['city'] ?: '—') ?></td>
              <td style="color:var(--muted)"><?= nu_e($r['job_date'] ?: '—') ?></td>
              <td style="font-size:12px">
                <?php if ($r['forecast_date']): ?>
                  <?= nu_e($r['weather_description'] ?: 'Synced') ?>
                  <span style="color:var(--muted)">(<?= $r['temperature'] !== null ? nu_e($r['temperature']) . '°C, ' : '' ?>Rain <?= (int) $r['rain_probability'] ?>%, Wind <?= (float) $r['wind_speed'] ?> km/h)</span>
                <?php else: ?>
                  <span style="color:var(--muted)">No forecast</span>
                <?php endif; ?>
              </td>
              <td><span class="nu-pill <?= $riskCls ?>"><?= nu_e(ucfirst($r['_risk'])) ?></span></td>
              <td><span class="nu-pill nu-pill--muted"><?= nu_e(str_replace('_', ' ', (string) ($r['status'] ?: 'open'))) ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
<?php nu_workspace_close(); ?>
<?php include_once("../includes/footer.php"); ?>
