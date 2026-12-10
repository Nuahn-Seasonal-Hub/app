<?php
// public/analytics_dashboard.php — Platform analytics dashboard (staff only).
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

$safeCount = function (string $sql) use ($pdo): int {
    try {
        return (int) $pdo->query($sql)->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
};
$safeSum = function (string $sql) use ($pdo): float {
    try {
        return (float) $pdo->query($sql)->fetchColumn();
    } catch (Throwable $e) {
        return 0.0;
    }
};

$metrics = [
    'total_users'        => $safeCount("SELECT COUNT(*) FROM users"),
    'providers'          => $safeCount("SELECT COUNT(*) FROM users WHERE role = 'provider'"),
    'clients'            => $safeCount("SELECT COUNT(*) FROM users WHERE role = 'client'"),
    'marketplace_tasks'  => $safeCount("SELECT COUNT(*) FROM tasks"),
    'legacy_jobs'        => $safeCount("SELECT COUNT(*) FROM jobs"),
    'completed_tasks'    => $safeCount("SELECT COUNT(*) FROM tasks WHERE status = 'approved'"),
    'completed_jobs'     => $safeCount("SELECT COUNT(*) FROM jobs WHERE status = 'completed'"),
    'escrow_revenue'     => $safeSum("SELECT COALESCE(SUM(total), 0) FROM payments WHERE state IN ('captured', 'released')"),
    'sub_revenue'        => $safeSum("SELECT COALESCE(SUM(amount), 0) FROM subscription_payments WHERE status = 'paid'"),
    'active_subs'        => $safeCount("SELECT COUNT(*) FROM user_subscriptions WHERE status IN ('active', 'trialing')"),
    'weather_alerts'     => $safeCount("SELECT COUNT(*) FROM weather_alerts WHERE forecast_date >= CURDATE()"),
    'scheduled_events'   => $safeCount("SELECT COUNT(*) FROM schedule_events WHERE status = 'scheduled'"),
    'total_messages'     => $safeCount("SELECT COUNT(*) FROM messages"),
    'unread_notifs'      => $safeCount("SELECT COUNT(*) FROM notifications WHERE is_read = 0"),
];

$recentTasks = [];
try {
    $recentTasks = $pdo->query("
        SELECT id, title, service, status, payment_status, agreed_amount, target_budget, created_at
        FROM tasks
        ORDER BY created_at DESC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}

include_once("../includes/header.php");
?>
<main class="screen">
  <div class="screen__head">
    <div>
      <h1>Analytics Dashboard</h1>
      <p>Combined overview of marketplace tasks, legacy jobs, subscriptions, scheduling, and weather alerts.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn btn-outline-secondary btn-sm" href="job_reports.php">Job Reports</a>
      <a class="btn btn-outline-secondary btn-sm" href="weather_jobs_report.php">Weather Report</a>
      <a class="btn btn-outline-secondary btn-sm" href="operations.php">Operations</a>
    </div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="card nu-card-lift h-100"><div class="card-body">
        <div class="nu-kpi__label"><span>Total Users</span><span class="nu-pill"><?= nu_lucide('users', 13) ?></span></div>
        <div class="nu-kpi__val"><?= $metrics['total_users'] ?></div>
        <div class="nu-kpi__sub"><?= $metrics['clients'] ?> clients · <?= $metrics['providers'] ?> pros</div>
      </div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="card nu-card-lift h-100"><div class="card-body">
        <div class="nu-kpi__label"><span>Marketplace + Jobs</span><span class="nu-pill"><?= nu_lucide('briefcase', 13) ?></span></div>
        <div class="nu-kpi__val"><?= $metrics['marketplace_tasks'] + $metrics['legacy_jobs'] ?></div>
        <div class="nu-kpi__sub"><?= $metrics['completed_tasks'] + $metrics['completed_jobs'] ?> completed</div>
      </div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="card nu-card-lift h-100"><div class="card-body">
        <div class="nu-kpi__label"><span>Captured Revenue</span><span class="nu-pill nu-pill--ok"><?= nu_lucide('trending-up', 13) ?> CAD</span></div>
        <div class="nu-kpi__val">$<?= number_format($metrics['escrow_revenue'] + $metrics['sub_revenue'], 2) ?></div>
        <div class="nu-kpi__sub"><?= $metrics['active_subs'] ?> active subscriptions</div>
      </div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="card nu-card-lift h-100"><div class="card-body">
        <div class="nu-kpi__label"><span>Weather &amp; Schedule</span><span class="nu-pill"><?= nu_lucide('calendar', 13) ?></span></div>
        <div class="nu-kpi__val"><?= $metrics['scheduled_events'] ?></div>
        <div class="nu-kpi__sub"><?= $metrics['weather_alerts'] ?> alerts · <?= $metrics['total_messages'] ?> msgs</div>
      </div></div>
    </div>
  </div>

  <div class="card shadow-sm">
    <div class="card-body">
      <h2 class="h6 mb-3">Recent Marketplace Tasks</h2>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>#</th>
              <th>Title</th>
              <th>Service</th>
              <th>Status</th>
              <th>Payment</th>
              <th>Amount</th>
              <th>Created</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$recentTasks): ?>
              <tr><td colspan="7" class="text-center text-muted py-3">No marketplace tasks yet.</td></tr>
            <?php else: ?>
              <?php foreach ($recentTasks as $t): ?>
                <tr>
                  <td><?= (int) $t['id'] ?></td>
                  <td><?= nu_e($t['title']) ?></td>
                  <td><?= nu_e($t['service']) ?></td>
                  <td><span class="badge bg-secondary"><?= nu_e($t['status']) ?></span></td>
                  <td><span class="badge bg-light text-dark border"><?= nu_e($t['payment_status']) ?></span></td>
                  <td>$<?= number_format((float) ($t['agreed_amount'] ?: $t['target_budget'] ?: 0), 2) ?></td>
                  <td class="small text-muted"><?= nu_e(date('M j, Y', strtotime($t['created_at']))) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</main>
<?php include_once("../includes/footer.php"); ?>
