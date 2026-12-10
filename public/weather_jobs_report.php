<?php
// public/weather_jobs_report.php — Weather impact report for scheduled & active jobs.
require_once("../config/init.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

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

$riskFilter = trim((string) ($_GET['risk'] ?? 'all'));
$rows       = [];
try {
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
<main class="screen">
  <div class="screen__head">
    <div>
      <h1>Weather Jobs Report</h1>
      <p>Forecast risk assessment across scheduled seasonal jobs.</p>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="<?= nu_e(nu_url('public/weather_map.php')) ?>">View Risk Map</a>
  </div>

  <nav class="filters mb-4" aria-label="Filter by risk">
    <a href="?risk=all"<?= $riskFilter === 'all' ? ' aria-current="true"' : '' ?>>All (<?= $counts['all'] ?>)</a>
    <a href="?risk=high"<?= $riskFilter === 'high' ? ' aria-current="true"' : '' ?>>High Risk (<?= $counts['high'] ?>)</a>
    <a href="?risk=moderate"<?= $riskFilter === 'moderate' ? ' aria-current="true"' : '' ?>>Moderate (<?= $counts['moderate'] ?>)</a>
    <a href="?risk=low"<?= $riskFilter === 'low' ? ' aria-current="true"' : '' ?>>Low (<?= $counts['low'] ?>)</a>
  </nav>

  <div class="card shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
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
            <tr><td colspan="6" class="text-center text-muted py-4">No jobs match this risk filter.</td></tr>
          <?php else: ?>
            <?php foreach ($filtered as $r): ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= nu_e($r['title']) ?></div>
                  <?php if (!empty($r['category_name'])): ?>
                    <div class="small text-muted"><?= nu_e($r['category_name']) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= nu_e($r['city'] ?: '—') ?></td>
                <td><?= nu_e($r['job_date'] ?: '—') ?></td>
                <td class="small">
                  <?php if ($r['forecast_date']): ?>
                    <?= nu_e($r['weather_description'] ?: 'Synced') ?>
                    (<?= $r['temperature'] !== null ? nu_e($r['temperature']) . '°C, ' : '' ?>Rain <?= (int) $r['rain_probability'] ?>%, Wind <?= (float) $r['wind_speed'] ?> km/h)
                  <?php else: ?>
                    <span class="text-muted">No forecast</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge bg-<?= $r['_risk'] === 'high' ? 'danger' : ($r['_risk'] === 'moderate' ? 'warning text-dark' : 'success') ?>">
                    <?= nu_e(ucfirst($r['_risk'])) ?>
                  </span>
                </td>
                <td><span class="badge bg-secondary"><?= nu_e($r['status'] ?: 'open') ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>
<?php include_once("../includes/footer.php"); ?>
