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
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="job_reports_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Title', 'Client', 'City', 'Status', 'Amount', 'Applications', 'Avg Rating', 'Created']);
    foreach ($jobs as $j) {
        fputcsv($out, [
            $j['id'], $j['title'], $j['client_name'], $j['city'], $j['status'],
            $j['payment_amount'], $j['application_count'], number_format((float) $j['avg_rating'], 1), $j['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

include_once("../includes/header.php");
?>
<main class="screen">
  <div class="screen__head">
    <div>
      <h1>Job Reports</h1>
      <p>Filter jobs, application volume, budgets, and ratings; export to CSV.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1" href="analytics_dashboard.php"><?= nu_lucide('bar-chart-3', 14) ?> Analytics</a>
      <a class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1" href="?<?= nu_e(http_build_query(['status' => $statusFilter, 'city' => $cityFilter, 'export' => 'csv'])) ?>"><?= nu_lucide('download', 14) ?> Export CSV</a>
    </div>
  </div>

  <form method="get" class="card shadow-sm mb-4">
    <div class="card-body">
      <div class="row g-2">
        <div class="col-md-4">
          <input type="text" name="city" class="form-control" value="<?= nu_e($cityFilter) ?>" placeholder="Filter by city…">
        </div>
        <div class="col-md-4">
          <select name="status" class="form-select">
            <option value="">All statuses</option>
            <?php foreach (['open', 'assigned', 'in_progress', 'completed', 'cancelled'] as $st): ?>
              <option value="<?= nu_e($st) ?>"<?= $statusFilter === $st ? ' selected' : '' ?>><?= nu_e(ucfirst($st)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-grow-1">Apply</button>
          <a href="job_reports.php" class="btn btn-outline-secondary">Reset</a>
        </div>
      </div>
    </div>
  </form>

  <div class="card shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>#</th>
            <th>Title</th>
            <th>Client</th>
            <th>City</th>
            <th>Budget</th>
            <th>Apps</th>
            <th>Rating</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$jobs): ?>
            <tr><td colspan="8" class="text-center text-muted py-4">No jobs found.</td></tr>
          <?php else: ?>
            <?php foreach ($jobs as $j): ?>
              <tr>
                <td><?= (int) $j['id'] ?></td>
                <td class="fw-semibold"><?= nu_e($j['title']) ?></td>
                <td><?= nu_e($j['client_name']) ?></td>
                <td><?= nu_e($j['city'] ?: '—') ?></td>
                <td>$<?= number_format((float) ($j['payment_amount'] ?? 0), 2) ?></td>
                <td><?= (int) $j['application_count'] ?></td>
                <td><?= (float) $j['avg_rating'] > 0 ? '★ ' . number_format((float) $j['avg_rating'], 1) : '—' ?></td>
                <td><span class="badge bg-secondary"><?= nu_e($j['status'] ?: 'open') ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>
<?php include_once("../includes/footer.php"); ?>
