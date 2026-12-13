<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// public/provider_home.php: contractor home ("My jobs") on live data.
require_once("../config/init.php");
requireLogin('provider');
require_once("../includes/marketplace/view.php");
require_once("../includes/onboarding.php");
ob_ensure_users_schema();
$uid = mk_uid();
$meUser = ob_user_get($uid);
$prof = mk_profile($uid);
$approved = $prof && $prof['vetting_status'] === 'approved';
$idVerified = ob_provider_identity_verified($meUser, $prof);
$idvStatus = (string) ($meUser['stripe_identity_status'] ?? '');
$ctr = mk_contractor_card($uid);
$first = explode(' ', (string) ($ctr['name'] ?? ($_SESSION['user_name'] ?? 'there')))[0];
$board = $approved ? mk_board($uid) : [];
$mine = mk_contractor_tasks($uid, false);
$earn = mk_contractor_earnings($uid);
$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
include_once("../includes/header.php");
$comingToYou = (float) ($earn['sum']['held'] ?? 0) + (float) ($earn['sum']['pending'] ?? 0);
$spotJob = $mine[0] ?? null;
?>

<?php nu_workspace_open('provider', 'home', ['has_spot' => true]); ?>
    <h1 class="sr-only">Contractor Dashboard</h1>
    <?php if (!$approved): ?>
      <div class="nu-alert-strip" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:10px;font-size:13px">
          <?= nu_lucide('alert-triangle', 17) ?>
          <span>Your application is <strong><?= nu_e(str_replace('_', ' ', $prof['vetting_status'] ?? 'draft')) ?></strong>. You can see and send offers on open jobs once Nuahn approves you.</span>
        </div>
        <a class="btn btn-primary btn-sm" href="contractor_setup.php" data-spa-link>Open application <?= nu_lucide('arrow-right', 13) ?></a>
      </div>
    <?php endif; ?>
    <?php if (!$idVerified): ?>
      <div class="nu-alert-strip" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:10px;font-size:13px">
          <?= nu_lucide('badge-check', 17) ?>
          <span>
            <?php if ($idvStatus === 'processing'): ?>
              <strong>Stripe Identity check is processing.</strong> Your <strong>Verified</strong> badge will appear for clients as soon as verification completes.
            <?php else: ?>
              <strong>Unlock your Verified badge:</strong> complete a quick live government ID &amp; biometric selfie check with Stripe Identity so clients trust and book you faster.
            <?php endif; ?>
          </span>
        </div>
        <a class="btn btn-primary btn-sm" href="contractor_setup.php?tab=identity" data-spa-link><?= $idvStatus === 'processing' ? 'Check Status' : 'Verify Identity' ?> <?= nu_lucide('arrow-right', 13) ?></a>
      </div>
    <?php endif; ?>

          <div class="nu-dash-kpi-row">
            <a class="nu-dash-kpi" href="open_jobs.php">
              <div class="nu-dash-kpi__lbl"><span>Open Near You</span><span class="nu-pill"><?= nu_lucide('briefcase', 12) ?></span></div>
              <div class="nu-dash-kpi__val"><?= count($board) ?></div>
              <div class="nu-dash-kpi__sub">Available to bid</div>
            </a>
            <a class="nu-dash-kpi" href="provider_dashboard.php#today-list">
              <div class="nu-dash-kpi__lbl"><span>Active Jobs</span><span class="nu-pill nu-pill--ok"><?= nu_lucide('check-circle', 12) ?></span></div>
              <div class="nu-dash-kpi__val"><?= count($mine) ?></div>
              <div class="nu-dash-kpi__sub">Escrow confirmed</div>
            </a>
            <a class="nu-dash-kpi" href="provider_dashboard.php#earnings">
              <div class="nu-dash-kpi__lbl"><span>Coming to You</span><span class="nu-pill"><?= nu_lucide('wallet', 12) ?></span></div>
              <div class="nu-dash-kpi__val">$<?= number_format($comingToYou, 0) ?></div>
              <div class="nu-dash-kpi__sub">Held &amp; pending</div>
            </a>
          </div>

          <div>
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
              <h2 style="font-size:1rem;margin:0">Quick Actions</h2>
              <a href="provider_dashboard.php" style="font-size:12px;font-weight:600;color:var(--accent);text-decoration:none">Open Full Console &rarr;</a>
            </div>
            <div class="nu-dash-progrid">
              <a class="nu-dash-card" href="open_jobs.php" style="text-decoration:none;color:inherit;display:flex;align-items:center;justify-content:space-between;gap:12px">
                <div style="display:flex;align-items:center;gap:12px">
                  <span style="width:38px;height:38px;border-radius:14px;background:var(--accent-bg);color:var(--accent);display:inline-flex;align-items:center;justify-content:center;flex-shrink:0"><?= nu_lucide('briefcase', 17) ?></span>
                  <div>
                    <div style="font-size:13px;font-weight:700">Open jobs near you</div>
                    <div style="font-size:11.5px;color:var(--muted)">Accept at target price or counter-bid</div>
                  </div>
                </div>
                <?= nu_lucide('arrow-up-right', 15) ?>
              </a>
              <a class="nu-dash-card" href="provider_dashboard.php#today-list" style="text-decoration:none;color:inherit;display:flex;align-items:center;justify-content:space-between;gap:12px">
                <div style="display:flex;align-items:center;gap:12px">
                  <span style="width:38px;height:38px;border-radius:14px;background:var(--accent-bg);color:var(--accent);display:inline-flex;align-items:center;justify-content:center;flex-shrink:0"><?= nu_lucide('check-circle', 17) ?></span>
                  <div>
                    <div style="font-size:13px;font-weight:700">Completion reports</div>
                    <div style="font-size:11.5px;color:var(--muted)">Upload before &amp; after photo proof</div>
                  </div>
                </div>
                <?= nu_lucide('arrow-up-right', 15) ?>
              </a>
              <a class="nu-dash-card" href="provider_dashboard.php#earnings" style="text-decoration:none;color:inherit;display:flex;align-items:center;justify-content:space-between;gap:12px">
                <div style="display:flex;align-items:center;gap:12px">
                  <span style="width:38px;height:38px;border-radius:14px;background:var(--accent-bg);color:var(--accent);display:inline-flex;align-items:center;justify-content:center;flex-shrink:0"><?= nu_lucide('wallet', 17) ?></span>
                  <div>
                    <div style="font-size:13px;font-weight:700">Earnings &amp; payouts</div>
                    <div style="font-size:11.5px;color:var(--muted)">Commission &amp; escrow breakdown</div>
                  </div>
                </div>
                <?= nu_lucide('arrow-up-right', 15) ?>
              </a>
              <a class="nu-dash-card" href="contractor.php?id=<?= (int) $uid ?>" style="text-decoration:none;color:inherit;display:flex;align-items:center;justify-content:space-between;gap:12px">
                <div style="display:flex;align-items:center;gap:12px">
                  <span style="width:38px;height:38px;border-radius:14px;background:var(--accent-bg);color:var(--accent);display:inline-flex;align-items:center;justify-content:center;flex-shrink:0"><?= nu_lucide('shield-check', 17) ?></span>
                  <div>
                    <div style="font-size:13px;font-weight:700">Public profile</div>
                    <div style="font-size:11.5px;color:var(--muted)">Badges, ratings &amp; client reviews</div>
                  </div>
                </div>
                <?= nu_lucide('arrow-up-right', 15) ?>
              </a>
            </div>
          </div>

          <div>
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
              <h2 style="font-size:1rem;margin:0">Open Jobs Near You</h2>
              <a href="open_jobs.php" style="font-size:12px;font-weight:600;color:var(--accent);text-decoration:none">See all &rarr;</a>
            </div>
            <div class="nu-dash-table">
              <div class="nu-dash-thead">
                <span>Job</span><span>Area</span><span style="text-align:right">Target</span><span style="text-align:right">Distance</span>
              </div>
              <?php if (!$board): ?>
                <div style="text-align:center;padding:24px;color:var(--muted);font-size:12.5px">No open jobs right now. New tasks appear here as clients post them.</div>
              <?php else: ?>
                <?php foreach (array_slice($board, 0, 5) as $job): ?>
                  <a class="nu-dash-trow" href="open_jobs.php">
                    <span style="font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= nu_e($job['title']) ?></span>
                    <span style="color:var(--muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= nu_e($job['area']) ?></span>
                    <span style="text-align:right;font-weight:700" class="nu-tabnums"><?= $job['price'] > 0 ? '$' . (int) $job['price'] : 'Quote' ?></span>
                    <span style="text-align:right;color:var(--muted)" class="nu-tabnums"><?= $job['km'] !== null ? nu_e(number_format((float) $job['km'], 1)) . ' km' : '—' ?></span>
                  </a>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
<?php ob_start(); ?>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
          <div style="display:flex;align-items:center;gap:10px">
            <span style="width:42px;height:42px;border-radius:999px;background:rgba(255,255,255,.2);display:inline-flex;align-items:center;justify-content:center;font-size:13px;font-weight:700"><?= nu_e(nu_initials($ctr['name'] ?? $first)) ?></span>
            <div>
              <div style="font-size:13.5px;font-weight:700;display:flex;align-items:center;gap:5px"><?= nu_e($greet . ', ' . $first) ?><?php if ($idVerified): ?> <span title="Identity Verified" style="display:inline-flex"><?= nu_lucide('badge-check', 15) ?></span><?php endif; ?></div>
              <div style="font-size:11.5px;opacity:.82"><?= $approved ? (!empty($prof['is_online']) ? 'Online · receiving alerts' : 'Approved Pro') : 'Vetting in progress' ?><?= $idVerified ? ' · ID Verified' : '' ?></div>
            </div>
          </div>
          <a href="contractor_setup.php" data-spa-link style="width:36px;height:36px;border-radius:999px;background:#fff;color:#14171F;display:inline-flex;align-items:center;justify-content:center" title="Settings"><?= nu_lucide('settings', 15) ?></a>
        </div>

        <div class="nu-dash-spot__box">
          <?php if ($spotJob): ?>
            <div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;opacity:.78;font-weight:600">Next Active Job #<?= (int) $spotJob['id'] ?></div>
            <div style="font-size:1.15rem;font-weight:800;margin-top:4px"><?= nu_e($spotJob['title']) ?></div>
            <div style="font-size:12px;opacity:.84;margin-top:4px"><?= nu_e(mk_area($spotJob['address'])) ?> · <?= nu_e(mk_when($spotJob)) ?></div>
          <?php else: ?>
            <div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;opacity:.78;font-weight:600">Provider Status</div>
            <div style="font-size:1.2rem;font-weight:800;margin-top:4px"><?= $ctr && $ctr['reviews'] ? number_format((float) $ctr['rating'], 1) . ' ★ Rating' : 'Ready for Dispatch' ?></div>
            <div style="font-size:12px;opacity:.84;margin-top:4px"><?= (int) ($ctr['jobs'] ?? 0) ?> completed jobs · $<?= number_format((float) ($earn['sum']['paid'] ?? 0), 2) ?> paid out</div>
          <?php endif; ?>
        </div>

        <div style="display:flex;align-items:center;gap:8px">
          <span style="padding:10px 14px;border-radius:999px;background:rgba(0,0,0,.25);font-size:12px;font-weight:600" class="nu-tabnums">$<?= number_format($comingToYou, 0) ?> CAD</span>
          <a href="<?= $spotJob ? 'track.php?id=' . (int) $spotJob['id'] : 'provider_dashboard.php' ?>" style="flex:1;padding:10px 16px;border-radius:999px;background:#fff;color:#14171F;font-size:12px;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px">
            <span><?= $spotJob ? 'Open Job' : 'Today Board' ?></span> <?= nu_lucide('arrow-right', 14) ?>
          </a>
        </div>
<?php nu_workspace_close(ob_get_clean()); ?>

<?php include "../includes/footer.php"; ?>
