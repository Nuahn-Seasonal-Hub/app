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
$allCount = $mkReady ? (count($active) + count(mk_client_tasks($uid, true))) : 0;
$myOpen = 0; $received = 0; $attn = [];
foreach ($active as $t) {
    if (in_array($t['status'], ['open_for_bids', 'quote_pending', 'searching'], true)) $myOpen++;
    $received += (int) $t['offer_count'];
    if ($t['status'] === 'pending_approval') $attn[] = ['check2-all', 'Approve the work to release payment', ($t['contractor_name'] ?: 'Your contractor') . ' finished ' . $t['title'] . '. Review the before and after photos.', nu_booking_href($t)];
    elseif ($t['status'] === 'open_for_bids' && $t['offer_count'] > 0) $attn[] = ['chat-square-text', $t['offer_count'] . ' offer' . ($t['offer_count'] > 1 ? 's' : '') . ' on your task', $t['title'], nu_booking_href($t)];
    elseif ($t['status'] === 'quote_pending') $attn[] = ['receipt', 'Review mechanic quotes', $t['title'], nu_booking_href($t)];
    elseif ($t['status'] === 'awaiting_payment') $attn[] = ['credit-card', 'Finish the payment hold', $t['title'], nu_booking_href($t)];
    elseif ($t['status'] === 'paused') $attn[] = ['exclamation-triangle', 'Extra work needs your approval', $t['title'], nu_url('public/track.php') . '?id=' . (int) $t['id'] . '#revision'];
}
$next = null; foreach ($active as $t) { if (in_array($t['status'], ['confirmed', 'on_the_way', 'arrived', 'in_progress'], true)) { $next = $t; break; } }
$notes = [];
if ($mkReady) {
    try {
        $nst = mk_db()->prepare('SELECT title, type FROM job_notifications WHERE user_id = ? ORDER BY id DESC LIMIT 3');
        $nst->execute([$uid]);
        $notes = $nst->fetchAll();
    } catch (Throwable $e) {
        error_log('client_home notifications: ' . $e->getMessage());
    }
}
$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$recentBookings = $mkReady ? array_slice(array_merge($active, mk_client_tasks($uid, true)), 0, 5) : [];
$spotBooking = $next ?: ($active[0] ?? null);
$nearbyPros = [];
try {
    $pSt = $pdo->query("
        SELECT u.id,
               COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname,''),' ',COALESCE(u.lastname,''))),''), u.name, 'Provider') AS display_name,
               COALESCE(NULLIF(u.profession,''), 'Seasonal Service Pro') AS profession,
               COALESCE(AVG(pr.rating), 4.9) AS rating
        FROM users u
        LEFT JOIN provider_reviews pr ON pr.provider_id = u.id
        WHERE u.role = 'provider'
        GROUP BY u.id
        ORDER BY rating DESC, u.id DESC
        LIMIT 2
    ");
    $nearbyPros = $pSt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}
include "../includes/header.php";
?>

<div class="wrap">
  <section class="nu-dash-shell">
    <div class="nu-dash-top">
      <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
        <span style="font-size:1.1rem;font-weight:800;letter-spacing:-0.02em">nuahn.</span>
        <div class="nu-dash-seg">
          <a href="client_home.php" class="is-on">Client</a>
          <a href="provider_directory.php">Providers</a>
        </div>
      </div>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <form action="provider_directory.php" method="get" style="display:flex;align-items:center;gap:8px;padding:7px 14px;border-radius:999px;background:var(--surface);border:1px solid var(--line);color:var(--muted)">
          <?= nu_lucide('search', 14) ?>
          <input type="search" name="search" placeholder="Search jobs, providers…" style="border:0;background:transparent;color:var(--ink);font-size:12px;outline:none;width:170px">
        </form>
        <a class="btn btn-primary btn-sm" href="post_task.php" style="padding:8px 16px;display:inline-flex;align-items:center;gap:6px">+ Post Task</a>
      </div>
    </div>

    <div class="nu-dash-grid">
      <div class="nu-dash-main">
        <nav class="nu-dash-rail" aria-label="Workspace">
          <div class="nu-dash-rail__g">
            <a href="client_home.php" class="is-on" title="Home"><?= nu_lucide('briefcase', 16) ?></a>
            <a href="schedule.php" title="Schedule"><?= nu_lucide('calendar', 16) ?></a>
            <a href="inbox.php" title="Inbox"><?= nu_lucide('message-circle', 16) ?></a>
            <a href="notifications.php" title="Notifications"><?= nu_lucide('bell', 16) ?></a>
          </div>
          <a href="profile.php" style="background:var(--accent);color:#fff;border-color:transparent;font-size:12px;font-weight:600" title="Profile"><?= nu_e(nu_initials($_SESSION['user_name'] ?? 'C')) ?></a>
        </nav>

        <div style="flex:1;min-width:0;display:flex;flex-direction:column;gap:20px">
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
                      <span style="width:36px;height:36px;border-radius:999px;background:var(--accent);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:600;flex-shrink:0"><?= nu_e($pInit) ?></span>
                      <div style="min-width:0">
                        <div style="font-size:13px;font-weight:700;display:flex;align-items:center;gap:5px">
                          <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= nu_e($pr['display_name']) ?></span>
                          <span style="color:var(--accent)"><?= nu_lucide('badge-check', 14) ?></span>
                        </div>
                        <div style="font-size:11px;color:var(--muted)"><?= nu_e($pr['profession']) ?></div>
                      </div>
                    </div>
                    <a href="chat.php?user_id=<?= (int) $pr['id'] ?>" class="icon-btn" style="width:32px;height:32px" title="Message"><?= nu_lucide('message-circle', 14) ?></a>
                  </div>
                  <div style="display:flex;align-items:center;justify-content:space-between">
                    <a href="provider_profile.php?id=<?= (int) $pr['id'] ?>" class="nu-pill nu-pill--muted" style="text-decoration:none">View profile</a>
                    <span style="font-size:12px;font-weight:600;color:var(--accent);display:inline-flex;align-items:center;gap:4px" class="nu-tabnums"><?= nu_lucide('star', 13) ?> <?= number_format((float) $pr['rating'], 1) ?></span>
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
        </div>
      </div>

      <aside class="nu-dash-spot">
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
      </aside>
    </div>
  </section>
</div>

<?php if (false): // Legacy lower client_home sections hidden pending placement instructions ?>
<main class="wrap page-body">
    <!-- Quick Alerts -->
    <?php if(isset($_GET['success']) && $_GET['success'] === 'profile_updated'): ?>
        <div class="alert alert-success"><?= nu_icon('check-circle-fill') ?> Your profile has been updated successfully.</div>
    <?php endif; ?>

<?php if ($ver['pending_count'] > 0): ?>
    <section class="card cl-verify" data-reveal aria-label="Account verification">
      <div class="cl-verify__top">
        <div>
          <h2 class="cl-verify__h"><?= nu_icon('shield-check') ?> <?= nu_e($ver['label']) ?></h2>
          <p class="mk-sub">You can post tasks right away. Confirming your contact details speeds up contractor responses and unlocks SMS offer alerts.</p>
        </div>
        <div class="cl-verify__chips">
          <span class="chip <?= $ver['email_ok'] ? 'chip--success' : 'chip--warning' ?>"><?= $ver['email_ok'] ? 'Email verified' : ($ver['has_real_email'] ? 'Email pending' : 'No email yet') ?></span>
          <span class="chip <?= $ver['phone_ok'] ? 'chip--success' : 'chip--soft' ?>"><?= $ver['phone_ok'] ? 'Phone verified' : 'Phone optional' ?></span>
        </div>
      </div>
      <div class="cl-verify__acts">
<?php if (!$ver['email_ok'] && $ver['has_real_email']): ?>
        <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" class="d-inline">
          <?= nu_csrf_field() ?>
          <input type="hidden" name="do" value="resend_email">
          <input type="hidden" name="back" value="public/client_home.php">
          <button type="submit" class="btn btn-outline btn-sm"><?= nu_icon('envelope') ?> Resend verification email</button>
        </form>
<?php elseif (!$ver['has_real_email']): ?>
        <a class="btn btn-outline btn-sm" href="profile.php#verification"><?= nu_icon('envelope') ?> Add email address</a>
<?php endif; ?>
<?php if (!$ver['phone_ok']): ?>
        <a class="btn btn-soft btn-sm" href="profile.php#verification"><?= nu_icon('phone') ?> Verify phone (optional)</a>
<?php endif; ?>
<?php if (!$ver['email_ok'] && !empty($_SESSION['ob_last_verify_link'])): ?>
        <a class="btn btn-primary btn-sm" href="<?= nu_e($_SESSION['ob_last_verify_link']) ?>"><?= nu_icon('check-circle-fill') ?> Beta: verify email now</a>
<?php endif; ?>
      </div>
    </section>
<?php endif; ?>

<?php $svcs = nu_fixture('services'); ?>
<?php if ($attn): ?>
    <section class="mk-action" data-reveal aria-label="Needs your attention">
<?php foreach (array_slice($attn, 0, 4) as $x): ?>
      <a class="mk-action__row" href="<?= nu_e($x[3]) ?>"><span class="mk-action__ic"><?= nu_icon($x[0]) ?></span><span><b><?= nu_e($x[1]) ?></b><small><?= nu_e($x[2]) ?></small></span><?= nu_icon('chevron-right') ?></a>
<?php endforeach; ?>
    </section>
<?php endif; ?>
    <div class="grid grid-2" style="margin-bottom:var(--s5)">
<?php if ($next): $nsv = $svcs[$next['service']] ?? ['name' => $next['title'], 'icon' => 'briefcase']; ?>
      <section class="card nb" data-reveal>
        <div class="wx__top"><h2 class="lside__h">Your next booking</h2><?= nu_booking_chip($next['status']) ?></div>
        <div class="nb__row"><span class="nb__icon"><?= nu_icon($nsv['icon']) ?></span><div><div class="nb__title"><?= nu_e($next['title']) ?></div><div class="nb__when"><?= nu_e(mk_when($next)) ?></div><div class="nb__team"><?= nu_e($next['contractor_name'] ?: 'Contractor to be confirmed') ?> · <?= nu_e(mk_area($next['address'])) ?></div></div></div>
        <div class="nb__actions"><a class="btn btn-primary btn-sm" href="track.php?id=<?= (int) $next['id'] ?>">Track</a><a class="btn btn-outline btn-sm" href="track.php?id=<?= (int) $next['id'] ?>#messages"><?= nu_icon('chat-dots') ?> Message</a></div>
      </section>
<?php endif; ?>
      <section class="card nb" data-reveal style="--i:1">
        <div class="wx__top"><h2 class="lside__h">Latest updates</h2><a class="btn btn-ghost btn-sm" href="updates.php">All</a></div>
<?php foreach ($notes as $n): ?>
        <div class="notif" style="padding:8px 0"><span class="notif__ic"><?= nu_icon('bell') ?></span><div><p class="notif__t" style="font-size:.92rem"><?= nu_e($n['title']) ?></p></div></div>
<?php endforeach; ?>
<?php if (!$notes): ?><p class="muted">Offers, payments and job progress show up here.</p><?php endif; ?>
        <a class="btn btn-soft btn-sm btn-block mt-2" href="bookings.php">My bookings <?= nu_icon('arrow-right') ?></a>
      </section>
    </div>

    <div class="grid grid-stats">
        <div class="stat" data-reveal style="--i:0"><span class="stat__icon"><?= nu_icon('briefcase-fill') ?></span><div><div class="stat__label">Tasks posted</div><div class="stat__value" data-count="<?= $allCount ?>"><?= $allCount ?></div></div></div>
        <div class="stat" data-reveal style="--i:1"><span class="stat__icon stat__icon--success"><?= nu_icon('lightning-charge-fill') ?></span><div><div class="stat__label">Open now</div><div class="stat__value" data-count="<?= $myOpen ?>"><?= $myOpen ?></div></div></div>
        <div class="stat" data-reveal style="--i:2"><span class="stat__icon stat__icon--navy"><?= nu_icon('people-fill') ?></span><div><div class="stat__label">Offers received</div><div class="stat__value" data-count="<?= $received ?>"><?= $received ?></div></div></div>
    </div>

    <div class="section-title"><h2>Start a task</h2></div>
    <div class="grid grid-2 ch-svcs">
<?php $ti = 0; foreach (nu_services_by_status('live') as $sl => $sv): ?>
        <a class="tile" href="<?= nu_e(nu_book_url($sl)) ?>" data-reveal style="--i:<?= $ti++ ?>">
            <span class="tile__icon"><?= nu_icon($sv['icon']) ?></span>
            <span><span class="tile__title" style="display:block"><?= nu_e($sv['name']) ?></span><span class="tile__text"><?= nu_e($sv['blurb']) ?></span></span>
            <span class="tile__chev"><?= nu_icon('chevron-right') ?></span>
        </a>
<?php endforeach; foreach (nu_services_by_status('coming_soon') as $sl => $sv): ?>
        <a class="tile tile--soon" href="<?= nu_e(nu_book_url($sl)) ?>" data-reveal style="--i:<?= $ti++ ?>">
            <span class="tile__icon tile__icon--soft"><?= nu_icon($sv['icon']) ?></span>
            <span><span class="tile__title" style="display:block"><?= nu_e($sv['name']) ?> <?= nu_soon_chip() ?></span><span class="tile__text">Not bookable yet. Get notified when it launches.</span></span>
            <span class="tile__chev"><?= nu_icon('chevron-right') ?></span>
        </a>
<?php endforeach; ?>
    </div>

    <div class="section-title"><h2>Quick actions</h2></div>
    <div class="grid grid-2">
        <a class="tile" href="jobs.php#post" data-reveal style="--i:0">
            <span class="tile__icon"><?= nu_icon('plus-lg') ?></span>
            <span><span class="tile__title" style="display:block">Post a seasonal job</span><span class="tile__text">Describe the work, drop a pin and set the pay.</span></span>
            <span class="tile__chev"><?= nu_icon('chevron-right') ?></span>
        </a>
        <a class="tile" href="my_jobs.php" data-reveal style="--i:1">
            <span class="tile__icon tile__icon--navy"><?= nu_icon('briefcase') ?></span>
            <span><span class="tile__title" style="display:block">My posted jobs</span><span class="tile__text">Edit, update status or remove your listings.</span></span>
            <span class="tile__chev"><?= nu_icon('chevron-right') ?></span>
        </a>
        <a class="tile" href="client_applications.php" data-reveal style="--i:2">
            <span class="tile__icon"><?= nu_icon('people') ?></span>
            <span><span class="tile__title" style="display:block">My Applications</span><span class="tile__text">Review providers who applied and approve the right fit.</span></span>
            <span class="tile__chev"><?= nu_icon('chevron-right') ?></span>
        </a>
        <a class="tile" href="jobs.php" data-reveal style="--i:3">
            <span class="tile__icon tile__icon--soft"><?= nu_icon('search') ?></span>
            <span><span class="tile__title" style="display:block">Browse Seasonal Jobs</span><span class="tile__text">See what’s open on the marketplace right now.</span></span>
            <span class="tile__chev"><?= nu_icon('chevron-right') ?></span>
        </a>
        <a class="tile" href="profile.php" data-reveal style="--i:4">
            <span class="tile__icon tile__icon--soft"><?= nu_icon('gear') ?></span>
            <span><span class="tile__title" style="display:block">Profile Settings</span><span class="tile__text">Update your personal details and preferences.</span></span>
            <span class="tile__chev"><?= nu_icon('chevron-right') ?></span>
        </a>
        <a class="tile" href="chat.php?thread=support" data-reveal style="--i:5">
            <span class="tile__icon tile__icon--soft"><?= nu_icon('envelope') ?></span>
            <span><span class="tile__title" style="display:block">Support</span><span class="tile__text">Need help? Contact our support team for assistance.</span></span>
            <span class="tile__chev"><?= nu_icon('chevron-right') ?></span>
        </a>
    </div>
</main>
<?php endif; ?>

<?php include "../includes/footer.php"; ?>
