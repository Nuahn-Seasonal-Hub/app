<?php
// public/dashboard.php - Manager/Admin Dashboard Summary
require_once("../config/init.php"); // handles session, db, auth, flash helpers

// Only managers and superadmins (and legacy admins) can view this page
requireLogin(STAFF_ROLES);
include_once("../includes/header.php");


// Fetch summary counts
$totalJobs     = $pdo->query("SELECT COUNT(*) FROM jobs")->fetchColumn();
$postedJobs    = $pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'posted'")->fetchColumn();
$pendingApps   = $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'pending'")->fetchColumn();
$approvedApps  = $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'approved'")->fetchColumn();
$rejectedApps  = $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'rejected'")->fetchColumn();

$totalUsers     = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$totalClients   = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'client'")->fetchColumn();
$totalProviders = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'provider'")->fetchColumn();
$totalApps      = $pdo->query("SELECT COUNT(*) FROM applications")->fetchColumn();
$jobsPerClient  = $pdo->query("
    SELECT j.client_id, COALESCE(NULLIF(u.name, ''), CONCAT('Client #', j.client_id)) AS client_name, COUNT(*) AS job_count
    FROM jobs j
    LEFT JOIN users u ON u.id = j.client_id
    GROUP BY j.client_id, u.name
    ORDER BY job_count DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);


// User growth per month (last 6 months)
$userGrowthStmt = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS month,
           SUM(CASE WHEN role = 'client' THEN 1 ELSE 0 END) AS clients,
           SUM(CASE WHEN role = 'provider' THEN 1 ELSE 0 END) AS providers
    FROM users
    GROUP BY month
    ORDER BY month DESC
    LIMIT 6
");
$userGrowth = $userGrowthStmt->fetchAll(PDO::FETCH_ASSOC);

// Jobs per month (last 6 months)
$jobsPerMonthStmt = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS count
    FROM jobs
    GROUP BY month
    ORDER BY month DESC
    LIMIT 6
");
$jobsPerMonth = $jobsPerMonthStmt->fetchAll(PDO::FETCH_ASSOC);

// Applications by status
$appStatusStmt = $pdo->query("
    SELECT status, COUNT(*) AS count
    FROM applications
    GROUP BY status
");
$appStatus = $appStatusStmt->fetchAll(PDO::FETCH_ASSOC);

// Jobs waiting for staff approval (new jobs are inserted with status 'pending' and only
// 'posted' jobs are listed publicly). Approve -> 'posted', reject -> 'closed'.
$pendingJobs = $pdo->query("
    SELECT jobs.*, users.name AS client_name
    FROM jobs
    JOIN users ON jobs.client_id = users.id
    WHERE jobs.status = 'pending'
    ORDER BY jobs.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

$approvalRate = $totalApps > 0 ? round(($approvedApps / $totalApps) * 100) : 0;
?>

<?php nu_workspace_open('admin', 'home', ['has_spot' => true]); ?>
          <h1 class="sr-only">Admin Dashboard</h1>
          <div class="nu-dash-kpi-row nu-dash-kpi-row--4">
            <div class="nu-dash-kpi">
              <div class="nu-dash-kpi__lbl"><span>Total Jobs</span><span class="nu-pill"><?= nu_lucide('briefcase', 12) ?></span></div>
              <div class="nu-dash-kpi__val" data-count="<?= (int) $totalJobs ?>"><?= (int) $totalJobs ?></div>
              <div class="nu-dash-kpi__sub"><?= (int) $postedJobs ?> posted live</div>
            </div>
            <div class="nu-dash-kpi">
              <div class="nu-dash-kpi__lbl"><span>Pending Apps</span><span class="nu-pill nu-pill--warn"><?= nu_lucide('clock', 12) ?></span></div>
              <div class="nu-dash-kpi__val" data-count="<?= (int) $pendingApps ?>"><?= (int) $pendingApps ?></div>
              <div class="nu-dash-kpi__sub"><?= (int) $approvedApps ?> approved · <?= (int) $rejectedApps ?> rejected</div>
            </div>
            <div class="nu-dash-kpi">
              <div class="nu-dash-kpi__lbl"><span>Total Users</span><span class="nu-pill"><?= nu_lucide('users', 12) ?></span></div>
              <div class="nu-dash-kpi__val" data-count="<?= (int) $totalUsers ?>"><?= (int) $totalUsers ?></div>
              <div class="nu-dash-kpi__sub"><?= (int) $totalClients ?> clients · <?= (int) $totalProviders ?> pros</div>
            </div>
            <div class="nu-dash-kpi">
              <div class="nu-dash-kpi__lbl"><span>Approval Rate</span><span class="nu-pill nu-pill--ok"><?= nu_lucide('trending-up', 12) ?></span></div>
              <div class="nu-dash-kpi__val"><?= (int) $approvalRate ?>%</div>
              <div class="nu-dash-kpi__sub"><?= (int) $totalApps ?> total applications</div>
            </div>
          </div>

          <div class="nu-grid-2">
            <div class="nu-dash-card chart-card" style="padding:18px">
              <h3 style="font-size:14px;font-weight:700;margin:0 0 12px;display:flex;align-items:center;gap:8px"><?= nu_lucide('bar-chart-3', 15) ?> Jobs Posted Per Month</h3>
              <div class="chart-box"><canvas id="jobsChart" aria-label="Jobs posted per month"></canvas></div>
            </div>
            <div class="nu-dash-card chart-card" style="padding:18px">
              <h3 style="font-size:14px;font-weight:700;margin:0 0 12px;display:flex;align-items:center;gap:8px"><?= nu_lucide('check-circle', 15) ?> Applications by Status</h3>
              <div class="chart-box"><canvas id="appsChart" aria-label="Applications by status"></canvas></div>
            </div>
          </div>

          <div class="nu-grid-2">
            <div class="nu-dash-card chart-card" style="padding:18px">
              <h3 style="font-size:14px;font-weight:700;margin:0 0 12px;display:flex;align-items:center;gap:8px"><?= nu_lucide('trending-up', 15) ?> User Growth</h3>
              <div class="chart-box"><canvas id="userGrowthChart" aria-label="User growth"></canvas></div>
            </div>
            <div class="nu-dash-card chart-card" style="padding:18px">
              <h3 style="font-size:14px;font-weight:700;margin:0 0 12px;display:flex;align-items:center;gap:8px"><?= nu_lucide('users', 15) ?> Jobs Per Client</h3>
              <div class="chart-box"><canvas id="jobsPerClientChart" aria-label="Jobs per client"></canvas></div>
            </div>
          </div>

          <div style="margin-top:8px">
            <div class="section-title" style="margin-top:0;margin-bottom:14px"><h2 style="font-size:1rem;margin:0">Pending Job Approvals</h2></div>
            <?php if (empty($pendingJobs)): ?>
              <?php nu_empty('check-circle-fill', 'No jobs awaiting approval.', 'You are all caught up. New job submissions will appear here.'); ?>
            <?php else: ?>
              <div class="grid grid-2">
              <?php foreach ($pendingJobs as $n => $job):
                  $foot = '<form method="POST" action="../actions/approve_job.php" class="inline-form">' . nu_csrf_field() . '<input type="hidden" name="job_id" value="' . htmlspecialchars($job['id']) . '"><button type="submit" class="btn btn-success-soft btn-sm">Approve</button></form>'
                        . '<form method="POST" action="../actions/reject_job.php" class="inline-form">' . nu_csrf_field() . '<input type="hidden" name="job_id" value="' . htmlspecialchars($job['id']) . '"><button type="submit" class="btn btn-danger-soft btn-sm">Reject</button></form>';
                  nu_job_card($job, ['footer' => $foot, 'i' => $n]);
              endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
<?php ob_start(); ?>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
          <div style="display:flex;align-items:center;gap:10px">
            <span style="width:40px;height:40px;border-radius:999px;background:rgba(255,255,255,.2);display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700"><?= nu_e(nu_initials($_SESSION['user_name'] ?? 'AD')) ?></span>
            <div>
              <div style="font-size:13px;font-weight:700"><?= nu_e(ucfirst($_SESSION['role'] ?? 'Admin')) ?> Console</div>
              <div style="font-size:11px;opacity:.82">Platform health &amp; moderation</div>
            </div>
          </div>
          <a href="operations.php" data-spa-link style="width:36px;height:36px;border-radius:999px;background:#fff;color:#14171F;display:inline-flex;align-items:center;justify-content:center" title="Operations"><?= nu_lucide('sliders', 15) ?></a>
        </div>

        <div class="nu-dash-spot__box" style="display:flex;flex-direction:column;gap:8px">
          <div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;opacity:.78;font-weight:600">Admin Shortcuts</div>
          <a href="admin/manage_users.php" data-spa-link style="color:#fff;text-decoration:none;font-size:13px;font-weight:600;display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid rgba(255,255,255,.15)"><span>Manage Users</span><?= nu_lucide('arrow-right', 13) ?></a>
          <a href="admin/analytics_dashboard.php" data-spa-link style="color:#fff;text-decoration:none;font-size:13px;font-weight:600;display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid rgba(255,255,255,.15)"><span>Admin Analytics</span><?= nu_lucide('arrow-right', 13) ?></a>
          <a href="admin/subscriptions.php" style="color:#fff;text-decoration:none;font-size:13px;font-weight:600;display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid rgba(255,255,255,.15)"><span>Subscriptions</span><?= nu_lucide('arrow-right', 13) ?></a>
          <a href="admin/notifications.php" style="color:#fff;text-decoration:none;font-size:13px;font-weight:600;display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid rgba(255,255,255,.15)"><span>Broadcast Notices</span><?= nu_lucide('arrow-right', 13) ?></a>
          <?php if (isRole('superadmin')): ?>
          <a href="admin/manage_admins.php" style="color:#fff;text-decoration:none;font-size:13px;font-weight:600;display:flex;justify-content:space-between;align-items:center;padding:6px 0"><span>Manage Staff</span><?= nu_lucide('arrow-right', 13) ?></a>
          <?php endif; ?>
        </div>

        <div style="display:flex;align-items:center;gap:8px">
          <span style="padding:10px 14px;border-radius:999px;background:rgba(0,0,0,.25);font-size:12px;font-weight:600" class="nu-tabnums"><?= count($pendingJobs) ?> pending</span>
          <a href="operations.php" data-spa-link style="flex:1;padding:10px 16px;border-radius:999px;background:#fff;color:#14171F;font-size:12px;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px">
            <span>Open Ops</span> <?= nu_lucide('arrow-right', 14) ?>
          </a>
        </div>
<?php nu_workspace_close(ob_get_clean()); ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
  if (typeof Chart === 'undefined') return;
  var css = getComputedStyle(document.documentElement);
  var accent = (css.getPropertyValue('--accent') || '#0F5E8C').trim();
  function tone() {
    var dark = document.documentElement.getAttribute('data-theme') === 'dark';
    Chart.defaults.color = dark ? '#9CA3AF' : '#64748B';
    Chart.defaults.borderColor = dark ? 'rgba(255,255,255,.08)' : 'rgba(20,23,31,.07)';
  }
  tone();
  Chart.defaults.font.family = css.getPropertyValue('--font');
  Chart.defaults.font.weight = 600;
  Chart.defaults.maintainAspectRatio = false;
  Chart.defaults.plugins.legend.labels.usePointStyle = true;
  Chart.defaults.plugins.tooltip.backgroundColor = '#14171F';
  Chart.defaults.plugins.tooltip.padding = 12;
  Chart.defaults.plugins.tooltip.cornerRadius = 12;
  var slate = '#38BDF8', soft = '#64748B';
  var charts = [];

  charts.push(new Chart(document.getElementById('jobsChart'), {
    type: 'bar',
    data: {
      labels: <?= json_encode(array_reverse(array_column($jobsPerMonth, 'month')), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
      datasets: [{ label: 'Jobs Posted', data: <?= json_encode(array_map('intval', array_reverse(array_column($jobsPerMonth, 'count'))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, backgroundColor: accent, borderRadius: 10, maxBarThickness: 32 }]
    },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } } }
  }));

  charts.push(new Chart(document.getElementById('appsChart'), {
    type: 'doughnut',
    data: {
      labels: <?= json_encode(array_map(function ($s) { return $s === '' || $s === null ? 'pending' : $s; }, array_column($appStatus, 'status')), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
      datasets: [{ label: 'Applications', data: <?= json_encode(array_map('intval', array_column($appStatus, 'count')), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, backgroundColor: [accent, slate, '#157A54', '#B76E08', '#DC3248'], borderWidth: 0, hoverOffset: 6 }]
    },
    options: { cutout: '68%', plugins: { legend: { position: 'bottom' } } }
  }));

  charts.push(new Chart(document.getElementById('userGrowthChart'), {
    type: 'line',
    data: {
      labels: <?= json_encode(array_reverse(array_column($userGrowth, 'month')), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
      datasets: [
        { label: 'Clients', data: <?= json_encode(array_map('intval', array_reverse(array_column($userGrowth, 'clients'))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, borderColor: accent, backgroundColor: 'rgba(15,94,140,.12)', fill: true, tension: 0.35, pointRadius: 3 },
        { label: 'Providers', data: <?= json_encode(array_map('intval', array_reverse(array_column($userGrowth, 'providers'))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, borderColor: soft, backgroundColor: 'rgba(100,116,139,.08)', fill: true, tension: 0.35, pointRadius: 3 }
      ]
    },
    options: { plugins: { legend: { position: 'top', align: 'end' } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } } }
  }));

  charts.push(new Chart(document.getElementById('jobsPerClientChart'), {
    type: 'bar',
    data: {
      labels: <?= json_encode(array_column($jobsPerClient, 'client_name'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
      datasets: [{ label: 'Jobs Posted', data: <?= json_encode(array_map('intval', array_column($jobsPerClient, 'job_count')), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, backgroundColor: accent, borderRadius: 10, maxBarThickness: 28 }]
    },
    options: { indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } }, y: { grid: { display: false } } } }
  }));

  function onThemeChange() {
    if (!document.getElementById('jobsChart')) {
      document.removeEventListener('nuahn:theme', onThemeChange);
      charts.forEach(function (c) { try { c.destroy(); } catch (_) {} });
      charts = [];
      return;
    }
    tone();
    charts.forEach(function (c) { c.update('none'); });
  }
  document.addEventListener('nuahn:theme', onThemeChange);
});
</script>

<?php include_once("../includes/footer.php"); ?>
