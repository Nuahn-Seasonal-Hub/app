<?php
// public/job_reports.php — Job, application, and provider performance reporting (staff only).
require_once("../config/init.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['superadmin', 'manager', 'admin'], true)) {
    http_response_code(403);
    $_SESSION['flash_error'] = 'Access denied.';
    header("Location: " . nu_url("public/index.php"));
    exit;
}

$statusFilter = trim((string) ($_GET['status'] ?? ''));
$cityFilter   = trim((string) ($_GET['city'] ?? ''));
$exportCsv    = isset($_GET['export']) && $_GET['export'] === 'csv';

$jobs = [];
try {
    $sql = "
        SELECT
            j.id, j.title, j.city, j.status, j.payment_amount, j.job_date, j.created_at,
            COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))), ''), u.name, 'Client') AS client_name,
            COUNT(DISTINCT a.id) AS application_count,
            COALESCE(AVG(pr.rating), 0) AS avg_rating
        FROM jobs j
        LEFT JOIN users u ON u.id = j.client_id
        LEFT JOIN applications a ON a.job_id = j.id
        LEFT JOIN provider_reviews pr ON pr.job_id = j.id
        WHERE 1=1
    ";
    $params = [];
    if ($statusFilter !== '') {
        $sql .= " AND j.status = ?";
        $params[] = $statusFilter;
    }
    if ($cityFilter !== '') {
        $sql .= " AND j.city LIKE ?";
        $params[] = '%' . $cityFilter . '%';
    }
    $sql .= " GROUP BY j.id ORDER BY j.created_at DESC LIMIT 200";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $jobs = [];
}

if ($exportCsv) {
    $csvSafe = function ($v): string {
        $s = (string) ($v ?? '');
        return ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s)) ? "'" . $s : $s;
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="job_reports_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Title', 'Client', 'City', 'Status', 'Amount', 'Applications', 'Avg Rating', 'Created']);
    foreach ($jobs as $j) {
        fputcsv($out, [
            $j['id'], $csvSafe($j['title']), $csvSafe($j['client_name']), $csvSafe($j['city']), $csvSafe($j['status']),
            $j['payment_amount'], $j['application_count'], number_format((float) $j['avg_rating'], 1), $csvSafe($j['created_at']),
        ]);
    }
    fclose($out);
    exit;
}

include_once("../includes/header.php");
?>
<?php nu_workspace_open('admin', 'reports'); ?>
  <header class="pd-head">
    <div><h1>Job Reports</h1><p>Filter jobs, application volume, budgets, and ratings, or export directly to CSV.</p></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn btn-soft btn-sm" href="analytics_dashboard.php" data-spa-link><?= nu_lucide('bar-chart-3', 14) ?> Analytics</a>
      <a class="btn btn-primary btn-sm" href="?<?= nu_e(http_build_query(['status' => $statusFilter, 'city' => $cityFilter, 'export' => 'csv'])) ?>"><?= nu_lucide('download', 14) ?> Export CSV</a>
    </div>
  </header>

  <form method="get" class="nu-filter-pillbar">
    <div class="nu-filter-pillbar__seg">
      <?= nu_lucide('map-pin', 15) ?>
      <input type="text" name="city" value="<?= nu_e($cityFilter) ?>" placeholder="Filter by city…">
    </div>
    <div class="nu-filter-pillbar__div"></div>
    <div class="nu-filter-pillbar__seg">
      <?= nu_lucide('sliders', 15) ?>
      <select name="status">
        <option value="">All statuses</option>
        <?php foreach (['open', 'assigned', 'in_progress', 'completed', 'cancelled'] as $st): ?>
          <option value="<?= nu_e($st) ?>"<?= $statusFilter === $st ? ' selected' : '' ?>><?= nu_e(ucfirst(str_replace('_', ' ', $st))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary btn-sm" style="padding:10px 20px">Apply</button>
    <?php if ($cityFilter !== '' || $statusFilter !== ''): ?>
      <a href="job_reports.php" class="btn btn-soft btn-sm">Reset</a>
    <?php endif; ?>
  </form>

  <div class="nu-table-card">
    <div class="nu-bento__head">
      <h2 class="nu-bento__title"><?= nu_lucide('file-text', 16) ?> Matching Jobs</h2>
      <span class="nu-pill nu-pill--muted"><?= count($jobs) ?> records</span>
    </div>
    <table class="nu-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Title</th>
          <th>Client</th>
          <th>City</th>
          <th style="text-align:right">Budget</th>
          <th style="text-align:right">Apps</th>
          <th style="text-align:right">Rating</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$jobs): ?>
          <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:28px">No jobs found matching your filters.</td></tr>
        <?php else: ?>
          <?php foreach ($jobs as $j): ?>
            <tr>
              <td style="color:var(--muted)">#<?= (int) $j['id'] ?></td>
              <td style="font-weight:600"><?= nu_e($j['title']) ?></td>
              <td><?= nu_e($j['client_name']) ?></td>
              <td style="color:var(--muted)"><?= nu_e($j['city'] ?: '—') ?></td>
              <td style="text-align:right;font-weight:700">$<?= number_format((float) ($j['payment_amount'] ?? 0), 2) ?></td>
              <td style="text-align:right"><?= (int) $j['application_count'] ?></td>
              <td style="text-align:right;color:var(--accent);font-weight:600"><?= (float) $j['avg_rating'] > 0 ? '★ ' . number_format((float) $j['avg_rating'], 1) : '—' ?></td>
              <td><span class="nu-pill"><?= nu_e(str_replace('_', ' ', (string) ($j['status'] ?: 'open'))) ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
<?php nu_workspace_close(); ?>
<?php include_once("../includes/footer.php"); ?>
