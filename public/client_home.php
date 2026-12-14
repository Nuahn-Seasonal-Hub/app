<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// public/client_home.php: client home on live data (the signed-in client's own tasks, offers and updates).
require_once("../config/init.php"); // handles session, db, auth, flash helpers

// Only clients can view this page
requireLogin('client');

require_once("../includes/marketplace/view.php");
require_once("../includes/onboarding.php");
ob_ensure_users_schema();
$mkReady = mk_ready();

$uid = mk_uid();
$me = ob_user_get($uid);
$ver = ob_client_verification_status($me);
$active = $mkReady ? mk_client_tasks($uid, false) : [];
$past = $mkReady ? mk_client_tasks($uid, true, 10) : [];
$next = null; foreach ($active as $t) { if (in_array($t['status'], ['confirmed', 'on_the_way', 'arrived', 'in_progress'], true)) { $next = $t; break; } }
$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$recentBookings = $mkReady ? array_slice(array_merge($active, $past), 0, 5) : [];
$spotBooking = $next ?: ($active[0] ?? null);
$nearbyPros = [];
try {
    $pSt = $pdo->query("
        SELECT u.id,
               COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname,''),' ',COALESCE(u.lastname,''))),''), u.name, 'Provider') AS display_name,
               COALESCE(NULLIF(u.profession,''), 'Seasonal Service Pro') AS profession,
               u.identity_verified,
               u.face_verified,
               u.stripe_identity_status,
               cp.chk_identity,
               COALESCE(NULLIF(cp.rating_avg, 0), AVG(pr.rating), 0) AS rating
        FROM users u
        JOIN contractor_profiles cp ON cp.user_id = u.id AND cp.vetting_status = 'approved'
        LEFT JOIN provider_reviews pr ON pr.provider_id = u.id
        WHERE u.role = 'provider' AND COALESCE(u.status, 'active') != 'suspended'
        GROUP BY u.id
        ORDER BY rating DESC, u.id DESC
        LIMIT 2
    ");
    $nearbyPros = $pSt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}
include "../includes/header.php";
?>

<?php nu_workspace_open('client', 'home', ['has_spot' => true]); ?>
          <h1 class="sr-only">Client Workspace Overview</h1>
          <?php if (empty($ver['email_ok'])): ?>
            <div class="mk-note mk-note--warn" style="margin-bottom:14px">
              <?= nu_icon('envelope') ?>
              <div><b>Verify your email address</b><p>Confirm your email to receive booking updates and receipts. <a href="profile.php#verification">Verify in Profile</a></p></div>
            </div>
          <?php endif; ?>
          <div>
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
              <h2 style="font-size:1rem;margin:0">Nearby Vetted Pros</h2>
              <a href="provider_directory.php" style="font-size:12px;font-weight:600;color:var(--accent);text-decoration:none">View Directory &rarr;</a>
            </div>
            <div class="nu-dash-progrid">
              <?php foreach ($nearbyPros as $pr):
                $pInit = strtoupper(mb_substr(trim((string) $pr['display_name']), 0, 2));
              ?>
                <div class="nu-dash-card">
                  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px">
                    <div style="display:flex;align-items:center;gap:10px;min-width:0">
                      <span style="width:36px;height:36px;border-radius:999px;background:var(--accent);color:var(--accent-ink);display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:600;flex-shrink:0"><?= nu_e($pInit) ?></span>
                      <div style="min-width:0">
                        <div style="font-size:13px;font-weight:700;display:flex;align-items:center;gap:5px">
                          <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= nu_e($pr['display_name']) ?></span>
                          <?php if (ob_provider_identity_verified($pr, $pr)): ?>
                            <span style="color:var(--accent);display:inline-flex" title="ID Verified provider"><?= nu_lucide('badge-check', 14) ?></span>
                          <?php endif; ?>
                        </div>
                        <div style="font-size:11px;color:var(--muted)"><?= nu_e($pr['profession']) ?></div>
                      </div>
                    </div>
                    <a href="chat.php?user_id=<?= (int) $pr['id'] ?>" class="icon-btn" style="width:32px;height:32px" title="Message"><?= nu_lucide('message-circle', 14) ?></a>
                  </div>
                  <div style="display:flex;align-items:center;justify-content:space-between">
                    <a href="provider_profile.php?id=<?= (int) $pr['id'] ?>" class="nu-pill nu-pill--muted" style="text-decoration:none">View profile</a>
                    <span style="font-size:12px;font-weight:600;color:var(--accent);display:inline-flex;align-items:center;gap:4px" class="nu-tabnums"><?= nu_lucide('star', 13) ?> <?= (float) $pr['rating'] > 0 ? number_format((float) $pr['rating'], 1) : 'New' ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <div>
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
              <h2 style="font-size:1rem;margin:0">Recent Bookings</h2>
              <div style="display:flex;gap:12px;font-size:12px;font-weight:600">
                <a href="bookings.php" style="color:var(--ink);text-decoration:none">All</a>
                <a href="bookings.php?tab=upcoming" style="color:var(--muted);text-decoration:none">Active</a>
                <a href="bookings.php?tab=past" style="color:var(--muted);text-decoration:none">Completed</a>
              </div>
            </div>
            <div class="nu-dash-table">
              <div class="nu-dash-thead">
                <span>Service</span><span>Status</span><span style="text-align:right">Amount</span><span style="text-align:right">Date</span>
              </div>
              <?php if (!$recentBookings): ?>
                <div style="text-align:center;padding:24px;color:var(--muted);font-size:12px">No bookings yet. <a href="post_task.php" style="color:var(--accent);font-weight:600">Post your first task</a></div>
              <?php else: ?>
                <?php foreach ($recentBookings as $rb): ?>
                  <a class="nu-dash-trow" href="<?= nu_e(nu_booking_href($rb)) ?>">
                    <span style="font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= nu_e($rb['title']) ?></span>
                    <span><span class="nu-pill"><?= nu_e(str_replace('_', ' ', (string) $rb['status'])) ?></span></span>
                    <span style="text-align:right;font-weight:600" class="nu-tabnums">$<?= number_format((float) ($rb['agreed_amount'] ?: $rb['target_budget'] ?: 0), 2) ?></span>
                    <span style="text-align:right;color:var(--muted)" class="nu-tabnums"><?= nu_e(date('M j', strtotime($rb['created_at']))) ?></span>
                  </a>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
<?php ob_start(); ?>
        <?php if ($spotBooking):
          $cName = $spotBooking['contractor_name'] ?: 'Awaiting Pro';
          $cInit = strtoupper(mb_substr(trim((string) $cName), 0, 2));
          $amt = (float) ($spotBooking['agreed_amount'] ?: $spotBooking['target_budget'] ?: 0);
        ?>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
            <div style="display:flex;align-items:center;gap:10px">
              <span style="width:40px;height:40px;border-radius:999px;background:rgba(255,255,255,.2);display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:600"><?= nu_e($cInit) ?></span>
              <div>
                <div style="font-size:13px;font-weight:600"><?= nu_e($cName) ?></div>
                <div style="font-size:11px;opacity:.8"><?= nu_e(ucfirst(str_replace('_', ' ', (string) $spotBooking['status']))) ?></div>
              </div>
            </div>
            <a href="<?= nu_e(nu_url('public/track.php')) ?>?id=<?= (int) $spotBooking['id'] ?>#messages" style="width:36px;height:36px;border-radius:999px;background:#fff;color:#14171F;display:inline-flex;align-items:center;justify-content:center" title="Message"><?= nu_lucide('message-circle', 15) ?></a>
          </div>
          <div class="nu-dash-spot__box">
            <div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;opacity:.75;font-weight:600">Active Booking #<?= (int) $spotBooking['id'] ?></div>
            <div style="font-size:1.15rem;font-weight:800;margin-top:4px"><?= nu_e($spotBooking['title']) ?></div>
            <div style="font-size:12px;opacity:.82;margin-top:4px"><?= nu_e($spotBooking['address'] ?? '') ?></div>
          </div>
          <div style="display:flex;align-items:center;gap:8px">
            <span style="padding:10px 16px;border-radius:999px;background:rgba(0,0,0,.25);font-size:12px;font-weight:600" class="nu-tabnums">$<?= number_format($amt, 2) ?> CAD</span>
            <a href="<?= nu_e(nu_booking_href($spotBooking)) ?>" style="flex:1;padding:10px 16px;border-radius:999px;background:#fff;color:#14171F;font-size:12px;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px">
              <span>Track Live</span> <?= nu_lucide('arrow-right', 14) ?>
            </a>
          </div>
        <?php else: ?>
          <div style="display:flex;align-items:center;justify-content:space-between">
            <span class="nu-pill" style="background:rgba(255,255,255,.18)!important;color:#fff!important">Ready to Book</span>
            <span style="width:36px;height:36px;border-radius:999px;background:rgba(255,255,255,.18);display:inline-flex;align-items:center;justify-content:center"><?= nu_lucide('calendar', 16) ?></span>
          </div>
          <div class="nu-dash-spot__box">
            <div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;opacity:.75;font-weight:600"><?= nu_e($greet) ?></div>
            <div style="font-size:1.2rem;font-weight:800;margin-top:4px">Need a seasonal pro today?</div>
            <div style="font-size:12px;opacity:.82;margin-top:4px">Post a snow clearing or mobile mechanic request with escrow protection.</div>
          </div>
          <a href="post_task.php" style="padding:11px 18px;border-radius:999px;background:#fff;color:#14171F;font-size:12px;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px">
            <span>Post a Task</span> <?= nu_lucide('arrow-right', 14) ?>
          </a>
        <?php endif; ?>
<?php nu_workspace_close(ob_get_clean()); ?>

<?php include "../includes/footer.php"; ?>
