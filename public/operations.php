<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// public/operations.php: Operations console for the independent-contractor marketplace, on live data. STAFF ONLY (superadmin / manager).
// ?view=overview | open (open jobs, nudge) | vetting (approve / reject / request changes, persisted; only approved contractors can offer)
//      | disputes (resolve by release / refund / split) | payouts (mark payouts paid) | snow (record a snowfall event for seasonal plans) | audit (append-only log).
// Every change posts to actions/marketplace.php (CSRF + staff role check there as well).
require_once("../config/init.php");
requireLogin(['manager', 'superadmin', 'admin']);
require_once("../includes/marketplace/view.php");
if (!mk_ready()) {
    include_once("../includes/header.php");
    echo '<div class="screen"><div class="sv-card"><h1>Marketplace tables are not installed</h1><p>Click below to apply <code>database/migrations.sql</code> safely to this database.</p>'
       . '<form action="' . nu_e(nu_url('actions/onboarding.php')) . '" method="POST">' . nu_csrf_field()
       . '<input type="hidden" name="do" value="run_migrations"><button class="btn btn-primary" type="submit">Apply database migrations now</button></form></div></div>';
    include_once("../includes/footer.php");
    exit;
}

$isSuperadmin = (($_SESSION['role'] ?? '') === 'superadmin');
$view = (string) ($_GET['view'] ?? 'overview');
$allowedViews = ['overview', 'open', 'vetting', 'disputes', 'payouts', 'snow', 'audit'];
if ($isSuperadmin) {
    $allowedViews[] = 'settings';
}
if (!in_array($view, $allowedViews, true)) $view = 'overview';
$nav = nu_ops_nav();
$titles = ['overview' => 'Operations overview', 'open' => 'Open jobs', 'vetting' => 'Vetting queue', 'disputes' => 'Disputes', 'payouts' => 'Payouts', 'snow' => 'Snow events', 'audit' => 'Audit log'];
if ($isSuperadmin) {
    $titles = ['overview' => 'Operations overview', 'open' => 'Open jobs', 'vetting' => 'Vetting queue', 'disputes' => 'Disputes', 'payouts' => 'Payouts', 'snow' => 'Snow events', 'settings' => 'Integrations & Settings', 'audit' => 'Audit log'];
}
$cnt = mk_ops_counts();
$chk = ['chk_identity' => 'Identity', 'chk_insurance' => 'Insurance', 'chk_licence' => 'Licence', 'chk_cert' => 'Mechanic certification'];
$chkOpt = ['missing' => 'Missing', 'review' => 'Needs review', 'ok' => 'Verified', 'rejected' => 'Rejected', 'na' => 'Not required'];
$chkTone = ['ok' => 'success', 'review' => 'warning', 'missing' => 'danger', 'rejected' => 'danger', 'na' => ''];
$svcName = ['snow-removal' => 'Winter snow removal', 'mobile-mechanics' => 'Mobile mechanics'];
$db = mk_db();
$kp = [
    ['megaphone', $cnt['open'], 'Open jobs', 'blue'],
    ['person-vcard', $cnt['vetting'], 'To vet', 'warning'],
    ['flag-fill', $cnt['disputes'], 'Disputes open', 'danger'],
    ['wallet2', $cnt['payouts'], 'Payouts pending', 'success'],
];
if ($view === 'open') $openJobs = mk_ops_open_jobs();
if ($view === 'vetting') $queue = mk_vetting_queue();
if ($view === 'disputes') { $dOpen = mk_disputes_list('open'); $dDone = array_slice(mk_disputes_list('resolved'), 0, 10); }
if ($view === 'payouts') $payouts = mk_ops_payouts();
if ($view === 'audit') { $aq = trim((string) ($_GET['q'] ?? '')); $audit = mk_ops_audit(150, $aq); }
if ($view === 'snow') $events = $db->query('SELECT * FROM snow_events ORDER BY id DESC LIMIT 20')->fetchAll();
if ($view === 'overview') {
    $ov = array_slice(mk_ops_open_jobs(), 0, 3);
    $ovq = array_slice(mk_vetting_queue(), 0, 3);
    $ovd = array_slice(mk_disputes_list('open'), 0, 3);
    $online = $db->query("SELECT p.user_id, u.name, p.trades FROM contractor_profiles p JOIN users u ON u.id = p.user_id WHERE p.is_online = 1 AND p.vetting_status = 'approved' AND COALESCE(u.status, 'active') != 'suspended' ORDER BY u.name LIMIT 8")->fetchAll();
    $payStates = $db->query("SELECT state, COUNT(*) n FROM payments GROUP BY state")->fetchAll(PDO::FETCH_KEY_PAIR);
}
include_once("../includes/header.php");
?>
<?php nu_workspace_open('admin', $view === 'settings' ? 'settings' : 'operations', ['content_class' => 'op', 'content_id' => 'ops']); ?>
    <header class="op-head">
      <div><h1><?= nu_e($titles[$view]) ?></h1><?php if ($view === 'overview'): ?><p class="op-sub">Contractors pick their own jobs. Operations keeps the marketplace safe: who may offer, and what happens when work is contested.</p><?php endif; ?></div>
    </header>
    <?= mk_test_note() ?>
    <nav class="op-tabs" aria-label="Operations views">
<?php foreach ($titles as $k => $l): ?>
      <a href="?view=<?= $k ?>"<?= $k === $view ? ' aria-current="page"' : '' ?>><?= nu_e($l) ?><?php if ($k === 'open' && $cnt['open']): ?> <b><?= (int) $cnt['open'] ?></b><?php elseif ($k === 'vetting' && $cnt['vetting']): ?> <b><?= (int) $cnt['vetting'] ?></b><?php elseif ($k === 'disputes' && $cnt['disputes']): ?> <b><?= (int) $cnt['disputes'] ?></b><?php elseif ($k === 'payouts' && $cnt['payouts']): ?> <b><?= (int) $cnt['payouts'] ?></b><?php endif; ?></a>
<?php endforeach; ?>
    </nav>

<?php if ($view === 'overview'): ?>
    <div class="op-kpis">
<?php foreach ($kp as $k): ?>
      <div class="op-kpi op-kpi--<?= $k[3] ?>"><span class="op-kpi__ic"><?= nu_icon($k[0]) ?></span><span><b><?= (int) $k[1] ?></b><?= nu_e($k[2]) ?></span></div>
<?php endforeach; ?>
    </div>
    <div class="op-row">
      <section class="op-card">
        <h2 class="op-h2">Open jobs <a class="op-more" href="?view=open">View all</a></h2>
        <ul class="op-mini-list"><?php foreach ($ov as $j): ?><li><span><b><?= nu_e($j['title']) ?></b><small><?= nu_e(mk_area($j['address'])) ?> · <?= (int) $j['offers'] ?> offer<?= (int) $j['offers'] === 1 ? '' : 's' ?> · <?= nu_e(mk_ago($j['age_min'] * 60)) ?></small></span><?= nu_booking_chip($j['status']) ?></li><?php endforeach; ?><?php if (!$ov): ?><li><span>Nothing open right now.</span></li><?php endif; ?></ul>
      </section>
      <section class="op-card">
        <h2 class="op-h2">Vetting queue <a class="op-more" href="?view=vetting">Review</a></h2>
        <ul class="op-mini-list"><?php foreach ($ovq as $a): ?><li><span><b><?= nu_e($a['name']) ?></b><small><?= nu_e($a['trades']) ?> · <?= $a['waiting_h'] !== null ? (int) $a['waiting_h'] . ' h waiting' : 'draft' ?></small></span><span class="chip chip--warning"><?= nu_e(str_replace('_', ' ', $a['vetting_status'])) ?></span></li><?php endforeach; ?><?php if (!$ovq): ?><li><span>Queue is empty.</span></li><?php endif; ?></ul>
      </section>
      <section class="op-card">
        <h2 class="op-h2">Disputes <a class="op-more" href="?view=disputes">Open</a></h2>
        <ul class="op-mini-list"><?php foreach ($ovd as $d): ?><li><span><b>DSP-<?= 1000 + (int) $d['id'] ?> · <?= nu_e($d['reason']) ?></b><small>$<?= number_format((float) $d['pay_total'], 2) ?> held · <?= nu_e(mk_ago($d['age_h'] * 3600)) ?></small></span><?= nu_payment_chip('disputed') ?></li><?php endforeach; ?><?php if (!$ovd): ?><li><span>No open disputes.</span></li><?php endif; ?></ul>
      </section>
    </div>
    <div class="op-row">
      <section class="op-card">
        <h2 class="op-h2">Contractors online</h2>
        <ul class="op-teams"><?php foreach ($online as $t): ?><li><?= nu_icon('person-check') ?><span><?= nu_e($t['name']) ?> <small><?= nu_e($t['trades']) ?></small></span><a class="linkbtn" href="<?= nu_e(nu_url('public/contractor.php')) ?>?id=<?= (int) $t['user_id'] ?>">Profile</a></li><?php endforeach; ?><?php if (!$online): ?><li><span>No approved contractors are online.</span></li><?php endif; ?></ul>
      </section>
      <section class="op-card">
        <h2 class="op-h2">Snow events <a class="op-more" href="?view=snow">Record</a></h2>
        <div class="op-wx"><?= nu_icon('cloud-snow') ?><div><b>Seasonal plans trigger at <?= (int) MK_SEASONAL_TRIGGER_CM ?> cm</b><span>Record a snowfall event and a visit is created for every confirmed plan. A forecast feed is not connected yet.</span></div></div>
      </section>
      <section class="op-card">
        <h2 class="op-h2">Service settings</h2>
        <ul class="op-svcs"><?php foreach (nu_services_by_status('live') as $k => $s): ?><li><a href="<?= nu_e(nu_url('public/service_settings.php') . '?s=' . $k) ?>"><?= nu_icon($s['icon']) ?><span><?= nu_e($s['name']) ?></span></a></li><?php endforeach; ?></ul>
      </section>
    </div>
    <section class="op-card op-pay" id="payments">
      <h2 class="op-h2">Payments <small>Separate from job status</small></h2>
      <div class="op-paylist"><?php foreach ($payStates as $st => $n): ?><span><?= nu_payment_chip($st) ?><b><?= (int) $n ?></b></span><?php endforeach; ?></div>
      <p class="op-mini"><?= nu_icon('shield-lock') ?> Card entry is handled by the payment processor’s hosted fields: Nuahn only stores a token. Commission: <?= (int) MK_COMMISSION_PCT ?>% of the pre-tax job amount, set in includes/marketplace/config.php.</p>
    </section>

<?php elseif ($view === 'open'): ?>
    <section class="op-card op-queue" id="queue">
      <h2 class="op-h2">Open jobs <small>Contractors accept or counter-bid; operations only watches and can nudge</small></h2>
      <div class="op-tblwrap">
      <table class="op-tbl mk-tbl">
        <thead><tr><th>Task</th><th>Service</th><th>Area</th><th>Budget</th><th>Offers</th><th>Posted</th><th>Action</th></tr></thead>
        <tbody>
<?php foreach ($openJobs as $j): ?>
          <tr><td><a href="<?= nu_e(nu_url('public/track.php')) ?>?id=<?= (int) $j['id'] ?>"><b><?= nu_e(mk_ref($j)) ?></b></a><small class="op-sm"><?= nu_e($j['title']) ?> · <?= nu_e($j['client_name']) ?></small></td><td><?= nu_e($svcName[$j['service']] ?? $j['service']) ?></td><td><?= nu_e(mk_area($j['address'])) ?></td><td><?= $j['target_budget'] ? '$' . (int) $j['target_budget'] : 'Quote' ?><?= (int) $j['boost'] ? ' <span class="chip chip--blue">+$' . (int) $j['boost'] . ' boost</span>' : '' ?></td><td><?= (int) $j['offers'] ?> · <?= nu_booking_chip($j['status'], false) ?></td><td><?= nu_e(mk_ago($j['age_min'] * 60)) ?></td>
            <td><?= mk_form('nudge', ['task_id' => $j['id']], 'class="mk-inline"', 'operations.php?view=open') ?><button class="btn btn-outline btn-sm" type="submit">Nudge</button></form></td></tr>
<?php endforeach; ?>
        </tbody>
      </table>
      </div>
<?php if (!$openJobs): nu_empty('megaphone', 'No open jobs', 'Posted tasks waiting for offers or quotes show here.'); endif; ?>
    </section>

<?php elseif ($view === 'vetting'): ?>
    <section class="op-card" id="vetting">
      <h2 class="op-h2">Applications to review <small>Identity, insurance, licence and mechanic certification</small></h2>
      <div class="vet-list">
<?php require_once("../includes/onboarding.php"); foreach ($queue as $a): $docs = mk_documents($a['user_id']); $isMech = strpos((string) $a['trades'], 'mobile-mechanics') !== false; $uRow = ob_user_get($a['user_id']); $uPd = ob_prof_data($uRow); ?>
        <article class="vet">
          <header><div><b><?= nu_e($a['name']) ?></b><span>ID <?= (int) $a['user_id'] ?> · <?= nu_e($a['trades']) ?> · <?= $a['waiting_h'] !== null ? (int) $a['waiting_h'] . ' h waiting' : 'draft' ?></span></div><span class="chip chip--warning"><?= nu_e(str_replace('_', ' ', $a['vetting_status'])) ?></span></header>
          <div class="ob-vet-meta">
            <span class="chip <?= !empty($uRow['email_verified']) ? 'chip--success' : 'chip--plain' ?>">Email: <?= !empty($uRow['email_verified']) ? 'Verified' : 'Unverified' ?></span>
            <span class="chip <?= !empty($uRow['phone_verified']) ? 'chip--success' : 'chip--plain' ?>">Phone: <?= !empty($uRow['phone_verified']) ? nu_e($uRow['phone'] ?? 'Verified') : 'Unverified' ?></span>
            <?php $stIdv = (string) ($uRow['stripe_identity_status'] ?? ''); ?>
            <?php if ($stIdv !== ''): ?>
              <span class="chip <?= $stIdv === 'verified' ? 'chip--success' : ($stIdv === 'processing' ? 'chip--warning' : ($stIdv === 'requires_input' ? 'chip--danger' : 'chip--plain')) ?>">Stripe Identity: <?= nu_e(ucfirst(str_replace('_', ' ', $stIdv))) ?></span>
            <?php endif; ?>
            <?php if (!empty($uRow['license_number'])): ?><span class="chip chip--plain">Licence #: <?= nu_e($uRow['license_number']) ?><?= !empty($uRow['issuing_authority']) ? ' (' . nu_e($uRow['issuing_authority']) . ')' : '' ?></span><?php endif; ?>
            <?php if (!empty($uRow['insurance_number'])): ?><span class="chip chip--plain">Policy #: <?= nu_e($uRow['insurance_number']) ?></span><?php endif; ?>
            <?php if (!empty($uRow['selfie_photo'])): ?><a class="chip chip--blue" href="<?= nu_e(nu_url('public/media.php?selfie=' . (int) $a['user_id'])) ?>" target="_blank" rel="noopener">View selfie</a><?php endif; ?>
          </div>
          <?php if (!empty($a['headline'])): ?><p class="vet__note"><?= nu_icon('person') ?><?= nu_e($a['headline']) ?></p><?php endif; ?>
          <?php if ($docs): ?><ul class="mk-docs"><?php foreach ($docs as $dc): ?><li><?= nu_icon('file-earmark-text') ?> <a href="<?= nu_e(nu_url('public/media.php')) ?>?d=<?= (int) $dc['id'] ?>" target="_blank" rel="noopener"><?= nu_e(ucfirst($dc['kind'])) ?></a><small><?= $dc['expires_on'] ? 'expires ' . nu_e($dc['expires_on']) : '' ?></small></li><?php endforeach; ?></ul><?php else: ?><p class="vet__note"><?= nu_icon('exclamation-circle') ?>No documents uploaded yet.</p><?php endif; ?>
          <?php if (!empty($uPd['google_business_name'])): $grs = (string) ($uPd['google_reviews_status'] ?? 'pending'); ?>
            <div class="ob-vet-gr">
              <div><b>Google Business:</b> <?= nu_e($uPd['google_business_name']) ?><?php if (!empty($uPd['google_maps_url'])): ?> · <a href="<?= nu_e($uPd['google_maps_url']) ?>" target="_blank" rel="noopener">Open Maps</a><?php endif; ?> <span class="chip <?= $grs === 'approved' ? 'chip--success' : ($grs === 'rejected' ? 'chip--danger' : 'chip--warning') ?>"><?= nu_e(str_replace('_', ' ', $grs)) ?></span></div>
              <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" class="mk-inline">
                <?= nu_csrf_field() ?>
                <input type="hidden" name="do" value="google_reviews_decide">
                <input type="hidden" name="user_id" value="<?= (int) $a['user_id'] ?>">
                <button class="btn btn-outline btn-sm" name="gr_decision" value="approved" type="submit">Approve reviews</button>
                <button class="btn btn-ghost btn-sm" name="gr_decision" value="rejected" type="submit">Reject</button>
              </form>
            </div>
          <?php endif; ?>
          <?= mk_form('vetting_decide', ['user_id' => $a['user_id']], 'class="mk-form"', 'operations.php?view=vetting') ?>
            <ul class="vet__checks">
<?php foreach ($chk as $ck => $cl): ?>
              <li class="vet__c"><label for="<?= $ck . $a['user_id'] ?>"><?= nu_e($cl) ?></label>
                <select class="input" id="<?= $ck . $a['user_id'] ?>" name="<?= $ck ?>"><?php foreach ($chkOpt as $v => $l): ?><option value="<?= $v ?>"<?= $a[$ck] === $v ? ' selected' : '' ?>><?= nu_e($l) ?></option><?php endforeach; ?></select></li>
<?php endforeach; ?>
            </ul>
            <label class="vet__note" for="note<?= (int) $a['user_id'] ?>"><?= nu_icon('chat-left-text') ?> Note to the applicant (required for reject or changes)</label>
            <textarea class="input" id="note<?= (int) $a['user_id'] ?>" name="note" rows="2" maxlength="1000"><?= nu_e($a['vet_note'] ?? '') ?></textarea>
            <div class="op-acts">
              <button class="btn btn-primary btn-sm" name="decision" value="approve" type="submit">Approve</button>
              <button class="btn btn-outline btn-sm" name="decision" value="changes" type="submit">Request changes</button>
              <button class="btn btn-ghost btn-sm" name="decision" value="reject" type="submit">Reject</button>
              <button class="btn btn-ghost btn-sm" name="decision" value="review" type="submit">Mark in review</button>
            </div>
          </form>
        </article>
<?php endforeach; ?>
      </div>
<?php if (!$queue): nu_empty('person-vcard', 'Queue is empty', 'Submitted contractor applications show here.'); endif; ?>
      <p class="op-mini"><?= nu_icon('shield-check') ?> Only approved contractors see open jobs and can send offers. Every check must be Verified or Not required before Approve works.</p>
    </section>

<?php elseif ($view === 'disputes'): ?>
    <section class="op-card" id="disputes">
      <h2 class="op-h2">Disputes <small>Funds stay held until a decision</small></h2>
      <div class="vet-list">
<?php foreach ($dOpen as $d): $wl = ['redo' => 'Redo the work', 'partial' => 'Partial refund', 'refund' => 'Full refund'][$d['wanted']] ?? $d['wanted']; ?>
        <article class="vet">
          <header><div><b>DSP-<?= 1000 + (int) $d['id'] ?> · <?= nu_e($d['reason']) ?></b><span><?= nu_e($svcName[$d['service']] ?? '') ?> · <a href="<?= nu_e(nu_url('public/track.php')) ?>?id=<?= (int) $d['task_id'] ?>"><?= nu_e(mk_ref(['service' => $d['service'], 'mode' => $d['mode'], 'id' => $d['task_id']])) ?></a> · opened <?= nu_e(mk_ago($d['age_h'] * 3600)) ?></span></div><?= nu_payment_chip('disputed') ?></header>
          <dl class="vet__dl">
            <div><dt>Client</dt><dd><?= nu_e($d['client_name']) ?></dd></div>
            <div><dt>Contractor</dt><dd><?php if ($d['contractor_id']): ?><a href="<?= nu_e(nu_url('public/contractor.php')) ?>?id=<?= (int) $d['contractor_id'] ?>"><?= nu_e($d['contractor_name']) ?></a><?php endif; ?></dd></div>
            <div><dt>Held</dt><dd>$<?= number_format((float) $d['pay_total'], 2) ?> (job $<?= number_format((float) $d['pay_subtotal'], 2) ?> + tax)</dd></div>
            <div><dt>Client wants</dt><dd><?= nu_e($wl) ?></dd></div>
          </dl>
          <?php if (!empty($d['details'])): ?><p class="vet__note"><?= nu_icon('chat-left-text') ?><?= nu_e($d['details']) ?></p><?php endif; ?>
          <?= mk_photo_grid($d['task_id'], 'before', 'No before photos') ?><?= mk_photo_grid($d['task_id'], 'after', 'No after photos') ?><?= mk_photo_grid($d['task_id'], 'dispute', '') ?>
          <?= mk_form('dispute_resolve', ['dispute_id' => $d['id']], 'class="mk-form"', 'operations.php?view=disputes') ?>
            <label for="dn<?= (int) $d['id'] ?>">Decision note (sent to both sides)</label>
            <textarea class="input" id="dn<?= (int) $d['id'] ?>" name="note" rows="2" maxlength="500" required></textarea>
            <label for="ds<?= (int) $d['id'] ?>">Contractor share for a split, before tax ($)</label>
            <input class="input" id="ds<?= (int) $d['id'] ?>" name="share" type="number" step="0.01" min="0" max="<?= nu_e($d['pay_subtotal']) ?>" placeholder="e.g. <?= nu_e(number_format((float) $d['pay_subtotal'] / 2, 2, '.', '')) ?>">
            <div class="op-acts">
              <button class="btn btn-primary btn-sm" name="resolution" value="release" type="submit">Release to contractor</button>
              <button class="btn btn-outline btn-sm" name="resolution" value="refund" type="submit">Refund client</button>
              <button class="btn btn-outline btn-sm" name="resolution" value="split" type="submit">Split</button>
            </div>
          </form>
        </article>
<?php endforeach; ?>
      </div>
<?php if (!$dOpen): nu_empty('flag', 'No open disputes', 'Disputes opened by clients show here with their evidence.'); endif; ?>
<?php if ($dDone): ?>
      <h3 class="pd-h3">Recently resolved</h3>
      <ul class="op-mini-list"><?php foreach ($dDone as $d): ?><li><span><b>DSP-<?= 1000 + (int) $d['id'] ?> · <?= nu_e($d['reason']) ?></b><small><?= nu_e(ucfirst((string) $d['resolution'])) ?><?= $d['contractor_share'] !== null ? ' · contractor share $' . number_format((float) $d['contractor_share'], 2) : '' ?> · <?= nu_e((string) $d['resolution_note']) ?></small></span><span class="chip chip--success">Resolved</span></li><?php endforeach; ?></ul>
<?php endif; ?>
      <p class="op-mini"><?= nu_icon('lock-fill') ?> Release = captured and paid out. Refund = hold voided, client pays nothing. Split = contractor receives the share (commission applies to it), the rest returns to the client.</p>
    </section>

<?php elseif ($view === 'payouts'): ?>
    <section class="op-card" id="payouts">
      <h2 class="op-h2">Payouts <small>Approved jobs waiting to be paid to the contractor</small></h2>
      <div class="op-tblwrap">
      <table class="op-tbl mk-tbl">
        <thead><tr><th>Job</th><th>Contractor</th><th>Payout Account</th><th>Captured</th><th>Commission</th><th>Payout</th><th>Action</th></tr></thead>
        <tbody>
<?php foreach ($payouts as $p):
        $canStripeTransfer = !empty($p['stripe_payouts_enabled']) && !empty($p['stripe_account_id']) && ($p['provider'] ?? '') === 'stripe';
?>
          <tr>
            <td><a href="<?= nu_e(nu_url('public/track.php')) ?>?id=<?= (int) $p['task_id'] ?>"><?= nu_e($p['title']) ?></a></td>
            <td><?= nu_e($p['contractor_name']) ?></td>
            <td>
              <?php if (!empty($p['stripe_payouts_enabled'])): ?>
                <span class="chip chip--success">Stripe Connect Active</span>
              <?php elseif (!empty($p['stripe_account_id'])): ?>
                <span class="chip chip--warning">Bank Setup Pending</span>
              <?php else: ?>
                <span class="chip chip--warning">Bank Not Connected</span>
              <?php endif; ?>
            </td>
            <td>$<?= number_format((float) $p['captured_amount'], 2) ?></td>
            <td>$<?= number_format((float) $p['commission'], 2) ?></td>
            <td><b>$<?= number_format((float) $p['payout_amount'], 2) ?></b></td>
            <td style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
<?php if ($canStripeTransfer): ?>
              <?= mk_form('payout_send_stripe', ['task_id' => $p['task_id']], 'class="mk-inline"', 'operations.php?view=payouts') ?><button class="btn btn-primary btn-sm" type="submit">Send via Stripe</button></form>
<?php endif; ?>
              <?= mk_form('payout_paid', ['task_id' => $p['task_id']], 'class="mk-inline nu-input-group nu-input-group--sm"', 'operations.php?view=payouts') ?><input class="input input--sm" name="ref" maxlength="100" placeholder="Reference" aria-label="Payout reference"><button class="btn btn-outline btn-sm" type="submit">Mark Paid</button></form>
            </td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
      </div>
<?php if (!$payouts): nu_empty('wallet2', 'No payouts pending', 'Approved jobs transfer automatically to the contractor’s connected bank account via Stripe Connect Express.'); endif; ?>
      <p class="op-mini"><?= nu_icon('info-circle') ?> Payouts are bank-only via Stripe Connect Express. Automated bank transfers fire immediately when a job is approved; jobs for contractors who have not finished connecting their bank account queue here until they complete Stripe bank setup.</p>
    </section>

<?php elseif ($view === 'snow'): ?>
    <section class="op-card" id="weather-reminder" style="margin-bottom:16px">
      <h2 class="op-h2"><?= nu_icon('cloud-snow') ?> Send weather booking reminder <small>Alert clients to book ahead of snowfall or providers to plan routes</small></h2>
      <?= mk_form('weather_reminder', [], 'class="mk-form"', 'operations.php?view=snow') ?>
        <div class="mk-form--row" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
          <label>Audience
            <select class="input" name="audience">
              <option value="both">Clients &amp; Providers</option>
              <option value="client">Clients only (book ahead)</option>
              <option value="provider">Providers only (plan schedule)</option>
            </select>
          </label>
          <label>Target date
            <input class="input" type="date" name="forecast_date" value="<?= nu_e(date('Y-m-d', strtotime('+1 day'))) ?>">
          </label>
          <label>City / Area
            <input class="input" name="area" maxlength="80" value="Edmonton, AB" placeholder="Edmonton, AB">
          </label>
        </div>
        <label class="mt-2">Reminder title
          <input class="input" name="title" maxlength="160" value="Snowfall Alert: Book Snow Removal Ahead" required>
        </label>
        <label class="mt-2">Message
          <textarea class="input" name="body" rows="2" maxlength="400" required>Snowfall is in the forecast. Clients: book your driveway &amp; walkway clearing early to lock in a local pro. Providers: review the live weather calendar and plan your route.</textarea>
        </label>
        <div class="row-flex mt-3" style="gap:8px">
          <button class="btn btn-primary" type="submit"><?= nu_icon('bell') ?> Send weather reminder</button>
          <a class="btn btn-outline btn-sm" href="<?= nu_e(nu_url('public/calendar.php')) ?>"><?= nu_icon('calendar3') ?> Open live weather calendar</a>
        </div>
      </form>
    </section>

    <section class="op-card" id="snow">
      <h2 class="op-h2">Record a snow event <small>Creates one visit per confirmed seasonal plan</small></h2>
      <?= mk_form('snow_event', [], 'class="mk-form mk-form--row"', 'operations.php?view=snow') ?>
        <label>Event name or date<input class="input" name="event_key" maxlength="60" placeholder="2026-11-03 AM" required></label>
        <label>Snowfall (cm)<input class="input" name="snowfall_cm" type="number" step="0.1" min="0" max="200" required></label>
        <label>Area (optional)<input class="input" name="area" maxlength="80" placeholder="Edmonton"></label>
        <button class="btn btn-primary" type="submit">Create visits</button>
      </form>
      <p class="op-mini"><?= nu_icon('info-circle') ?> Below <?= (int) MK_SEASONAL_TRIGGER_CM ?> cm no visits are created. Each event can only be recorded once.</p>
<?php if ($events): ?>
      <table class="op-tbl mk-tbl"><thead><tr><th>Event</th><th>Snowfall</th><th>Area</th><th>Visits</th><th>Recorded</th></tr></thead><tbody>
<?php foreach ($events as $e): ?><tr><td><?= nu_e($e['event_key']) ?></td><td><?= nu_e($e['snowfall_cm']) ?> cm</td><td><?= nu_e($e['area']) ?></td><td><?= (int) $e['visits_created'] ?></td><td><?= nu_e(mk_dt($e['created_at'])) ?></td></tr><?php endforeach; ?>
      </tbody></table>
<?php endif; ?>
    </section>

<?php elseif ($view === 'settings' && $isSuperadmin):
    require_once("../includes/settings.php");
    require_once("../includes/onboarding.php");
    $payCfg = mk_pay_config(true);
    try {
        $payMode = mk_pay_mode();
    } catch (Throwable $e) {
        $payMode = 'misconfigured';
    }
    $isStripeLive = ($payMode === 'stripe' && (bool) preg_match('/^(sk|rk)_live_/', (string) ($payCfg['secret'] ?? '')));
    $payLabel = $payMode === 'stripe' ? ($isStripeLive ? 'Stripe Live' : 'Stripe Test') : ($payMode === 'misconfigured' ? 'Stripe Error' : 'Sandbox');
    $payTone  = $payMode === 'stripe' ? ($isStripeLive ? 'success' : 'blue') : ($payMode === 'misconfigured' ? 'danger' : 'warning');
    $smsLive = ob_sms_live();
    $resendKey = ob_cfg('resend_api_key');
    $mailFrom = ob_cfg('mail_from', 'no-reply@nuahnseasonalhub.com');
    $twSid = ob_cfg('twilio_sid');
    $twApiKeySid = ob_cfg('twilio_api_key_sid');
    $twApiKeySecret = ob_cfg('twilio_api_key_secret');
    $twTok = ob_cfg('twilio_token');
    $twFrom = ob_cfg('twilio_from');
    $twMsgSvc = ob_cfg('twilio_messaging_service_sid');
    $gpKey = ob_cfg('google_places_key');
    $mapCfg = nu_map_config();
    $gmKey = (string) ($mapCfg['google_maps_key'] ?? '');
    $gmMapId = (string) ($mapCfg['google_map_id'] ?? 'DEMO_MAP_ID');
    $jawgTok = (string) ($mapCfg['jawg_token'] ?? '');
    $activeMapLabel = ($mapCfg['provider'] ?? 'osm') === 'google'
        ? ('Google Maps (Primary)' . ($jawgTok !== '' ? ' · Jawg Fallback Ready' : ''))
        : (($mapCfg['provider'] ?? 'osm') === 'jawg' ? 'Jawg Maps (Fallback Active)' : 'OpenStreetMap');
    $azEnd = getenv('AZURE_FACE_ENDPOINT') ?: nu_setting_get('azure_face_endpoint');
    $azKey = getenv('AZURE_FACE_KEY') ?: nu_setting_get('azure_face_key');
    $webhookUrl = nu_app_url('public/stripe_webhook.php');
    $cronLast = nu_setting_get('cron_last_run_at');
    $cronTs = $cronLast !== '' ? strtotime($cronLast) : false;
    $cronHealthy = ($cronTs !== false && (time() - $cronTs) <= 900);
    $cronLabel = $cronTs ? ($cronHealthy ? 'Healthy' : 'Stale (' . mk_ago(time() - $cronTs) . ')') : 'Not recorded';
?>
    <!-- Live Status Overview -->
    <div class="op-kpis">
      <div class="op-kpi op-kpi--<?= $payTone ?>"><span class="op-kpi__ic"><?= nu_icon('credit-card') ?></span><span><b><?= nu_e($payLabel) ?></b>Payments</span></div>
      <div class="op-kpi op-kpi--<?= $smsLive ? 'success' : 'warning' ?>"><span class="op-kpi__ic"><?= nu_icon('phone') ?></span><span><b><?= $smsLive ? 'Twilio Live' : 'Disabled' ?></b>SMS OTP</span></div>
      <div class="op-kpi op-kpi--<?= $resendKey !== '' ? 'success' : 'warning' ?>"><span class="op-kpi__ic"><?= nu_icon('envelope-check') ?></span><span><b><?= $resendKey !== '' ? 'Resend Live' : 'Fallback' ?></b>Email Delivery</span></div>
      <div class="op-kpi op-kpi--<?= $cronHealthy ? 'success' : 'warning' ?>"><span class="op-kpi__ic"><?= nu_icon('globe') ?></span><span><b><?= nu_e($cronLabel) ?></b>Auto-Release Cron</span></div>
    </div>

    <!-- Stripe Payments & Identity -->
    <section class="op-card" id="stripe">
      <h2 class="op-h2"><?= nu_icon('credit-card') ?> Stripe Payments &amp; Identity <span class="chip <?= $payMode === 'stripe' ? 'chip--success' : 'chip--warning' ?>"><?= $payMode === 'stripe' ? 'Connected' : 'Test sandbox mode' ?></span></h2>
      <p class="op-sub" style="margin-bottom:var(--s4)">Enter your Stripe keys below to enable real card holds, escrow capture, and <b>Stripe Identity</b> biometric provider verification. Secret keys are stored securely in the database and never echoed back in plain text. Leave secret fields blank to keep existing keys.</p>
      <?= mk_form('settings_save', ['group' => 'stripe'], 'class="mk-form"', 'operations.php?view=settings#stripe') ?>
        <div class="fld-row">
          <label class="fld">
            <span class="label">Stripe Publishable Key (<code>pk_test_...</code> or <code>pk_live_...</code>)</span>
            <input class="input" type="text" name="stripe_publishable" value="<?= nu_e($payCfg['publishable']) ?>" placeholder="pk_live_...">
          </label>
          <label class="fld">
            <span class="label">Payment Mode</span>
            <select class="input" name="payments_mode">
              <option value=""<?= $payCfg['force'] === '' ? ' selected' : '' ?>>Automatic (Stripe when keys are set)</option>
              <option value="stripe"<?= $payCfg['force'] === 'stripe' ? ' selected' : '' ?>>Force Stripe</option>
              <option value="sandbox"<?= $payCfg['force'] === 'sandbox' ? ' selected' : '' ?>>Force Sandbox (Test payments)</option>
            </select>
          </label>
        </div>
        <div class="fld-row">
          <label class="fld">
            <span class="label">Stripe Secret Key <?php if ($payCfg['secret'] !== ''): ?><span class="chip chip--success">Saved: <?= nu_e(nu_setting_mask($payCfg['secret'])) ?></span><?php endif; ?></span>
            <input class="input" type="password" name="stripe_secret" autocomplete="new-password" placeholder="<?= $payCfg['secret'] !== '' ? 'Leave blank to keep saved key' : 'sk_live_...' ?>">
          </label>
          <label class="fld">
            <span class="label">Stripe Webhook Secret <?php if ($payCfg['webhook'] !== ''): ?><span class="chip chip--success">Saved: <?= nu_e(nu_setting_mask($payCfg['webhook'])) ?></span><?php endif; ?></span>
            <input class="input" type="password" name="stripe_webhook_secret" autocomplete="new-password" placeholder="<?= $payCfg['webhook'] !== '' ? 'Leave blank to keep saved secret' : 'whsec_...' ?>">
          </label>
        </div>
        <label class="fld">
          <span class="label">Stripe Identity Webhook Secret <small>(optional — only if Identity events use a separate webhook endpoint)</small> <?php if (!empty($payCfg['identity_webhook'])): ?><span class="chip chip--success">Saved: <?= nu_e(nu_setting_mask($payCfg['identity_webhook'])) ?></span><?php endif; ?></span>
          <input class="input" type="password" name="stripe_identity_webhook_secret" autocomplete="new-password" placeholder="<?= !empty($payCfg['identity_webhook']) ? 'Leave blank to keep saved secret' : 'whsec_... (optional)' ?>">
        </label>
        <p class="op-mini"><?= nu_icon('info-circle') ?> Stripe Webhook endpoint URL: <code><?= nu_e($webhookUrl) ?></code> — enable <code>identity.verification_session.verified</code>, <code>processing</code>, <code>requires_input</code>, and <code>canceled</code> events in Stripe Dashboard.</p>
        <div class="row-flex mt-3" style="gap:12px;align-items:center;flex-wrap:wrap">
          <button class="btn btn-primary" type="submit">Save Stripe settings</button>
<?php if ($payCfg['secret'] !== ''): ?>
          <label class="check"><input type="checkbox" name="clear_stripe_secret" value="1"><span class="check__box"><?= nu_icon('check-lg') ?></span><span class="check__t">Clear saved secret key</span></label>
<?php endif; ?>
<?php if ($payCfg['webhook'] !== ''): ?>
          <label class="check"><input type="checkbox" name="clear_stripe_webhook_secret" value="1"><span class="check__box"><?= nu_icon('check-lg') ?></span><span class="check__t">Clear webhook secret</span></label>
<?php endif; ?>
<?php if (!empty($payCfg['identity_webhook'])): ?>
          <label class="check"><input type="checkbox" name="clear_stripe_identity_webhook_secret" value="1"><span class="check__box"><?= nu_icon('check-lg') ?></span><span class="check__t">Clear Identity webhook secret</span></label>
<?php endif; ?>
        </div>
      </form>
    </section>

    <!-- Twilio SMS Notifications & OTP -->
    <section class="op-card" id="twilio">
      <h2 class="op-h2"><?= nu_icon('phone') ?> Twilio SMS Notifications &amp; OTP <span class="chip <?= $smsLive ? 'chip--success' : 'chip--warning' ?>"><?= $smsLive ? 'Live SMS' : 'Needs From Number' ?></span></h2>
      <p class="op-sub" style="margin-bottom:var(--s4)">Powers live provider arrival alerts, booking updates, and 6-digit SMS verification codes. Supports API Key auth (recommended) or Auth Token.</p>
      <?= mk_form('settings_save', ['group' => 'twilio'], 'class="mk-form"', 'operations.php?view=settings#twilio') ?>
        <div class="fld-row">
          <label class="fld">
            <span class="label">Twilio Account SID</span>
            <input class="input" type="text" name="twilio_sid" value="<?= nu_e($twSid) ?>" placeholder="ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
          </label>
          <label class="fld">
            <span class="label">Twilio From Number (E.164)</span>
            <input class="input" type="text" name="twilio_from" value="<?= nu_e($twFrom) ?>" placeholder="+15875551234">
          </label>
        </div>
        <div class="fld-row">
          <label class="fld">
            <span class="label">API Key SID (recommended)</span>
            <input class="input" type="text" name="twilio_api_key_sid" value="<?= nu_e($twApiKeySid) ?>" placeholder="SKxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
          </label>
          <label class="fld">
            <span class="label">API Key Secret <?php if ($twApiKeySecret !== ''): ?><span class="chip chip--success">Saved: <?= nu_e(nu_setting_mask($twApiKeySecret)) ?></span><?php endif; ?></span>
            <input class="input" type="password" name="twilio_api_key_secret" autocomplete="new-password" placeholder="<?= $twApiKeySecret !== '' ? 'Leave blank to keep saved secret' : 'Enter API Key Secret' ?>">
          </label>
        </div>
        <div class="fld-row">
          <label class="fld">
            <span class="label">Auth Token (fallback) <?php if ($twTok !== ''): ?><span class="chip chip--success">Saved: <?= nu_e(nu_setting_mask($twTok)) ?></span><?php endif; ?></span>
            <input class="input" type="password" name="twilio_token" autocomplete="new-password" placeholder="<?= $twTok !== '' ? 'Leave blank to keep saved token' : 'Enter Twilio Auth Token' ?>">
          </label>
          <label class="fld">
            <span class="label">Messaging Service SID (optional)</span>
            <input class="input" type="text" name="twilio_messaging_service_sid" value="<?= nu_e($twMsgSvc) ?>" placeholder="MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
          </label>
        </div>
        <div class="row-flex mt-3" style="gap:12px;align-items:center;flex-wrap:wrap">
          <button class="btn btn-primary" type="submit">Save Twilio settings</button>
<?php if ($twApiKeySecret !== ''): ?>
          <label class="check"><input type="checkbox" name="clear_twilio_api_key_secret" value="1"><span class="check__box"><?= nu_icon('check-lg') ?></span><span class="check__t">Clear API secret</span></label>
<?php endif; ?>
<?php if ($twTok !== ''): ?>
          <label class="check"><input type="checkbox" name="clear_twilio_token" value="1"><span class="check__box"><?= nu_icon('check-lg') ?></span><span class="check__t">Clear auth token</span></label>
<?php endif; ?>
        </div>
      </form>
      <div class="mt-3" style="padding-top:14px;border-top:1px solid var(--line)">
        <?= mk_form('sms_test', [], 'class="mk-form mk-form--row"', 'operations.php?view=settings#twilio') ?>
          <input class="input" type="tel" name="test_phone" placeholder="Test phone number (e.g. +17805551234)" required style="max-width:280px">
          <button class="btn btn-outline" type="submit"<?= $smsLive ? '' : ' disabled' ?>>Send test SMS</button>
        </form>
<?php if (!$smsLive): ?>
        <p class="mk-sub" style="margin-top:6px">Add a Twilio From Number or Messaging Service SID above and save to enable live SMS testing.</p>
<?php endif; ?>
      </div>
    </section>

    <!-- Resend Email Delivery -->
    <section class="op-card" id="email">
      <h2 class="op-h2"><?= nu_icon('envelope-check') ?> Email Delivery (Resend) <span class="chip <?= $resendKey !== '' ? 'chip--success' : 'chip--warning' ?>"><?= $resendKey !== '' ? 'Resend API active' : 'PHP mail() fallback' ?></span></h2>
      <p class="op-sub" style="margin-bottom:var(--s4)">Add a Resend API key so verification emails deliver reliably from your verified domain.</p>
      <?= mk_form('settings_save', ['group' => 'email'], 'class="mk-form"', 'operations.php?view=settings#email') ?>
        <div class="fld-row">
          <label class="fld">
            <span class="label">Resend API Key <?php if ($resendKey !== ''): ?><span class="chip chip--success">Saved: <?= nu_e(nu_setting_mask($resendKey)) ?></span><?php endif; ?></span>
            <input class="input" type="password" name="resend_api_key" autocomplete="new-password" placeholder="<?= $resendKey !== '' ? 'Leave blank to keep saved key' : 're_...' ?>">
          </label>
          <label class="fld">
            <span class="label">Sender Email (<code>From</code>)</span>
            <input class="input" type="email" name="mail_from" value="<?= nu_e($mailFrom) ?>" placeholder="no-reply@nuahnseasonalhub.com">
          </label>
        </div>
        <div class="row-flex mt-3" style="gap:12px;align-items:center">
          <button class="btn btn-primary" type="submit">Save Email settings</button>
<?php if ($resendKey !== ''): ?>
          <label class="check"><input type="checkbox" name="clear_resend_api_key" value="1"><span class="check__box"><?= nu_icon('check-lg') ?></span><span class="check__t">Clear saved API key</span></label>
<?php endif; ?>
        </div>
      </form>
      <div class="mt-3" style="padding-top:14px;border-top:1px solid var(--line)">
        <?= mk_form('email_test', [], 'class="mk-form mk-form--row"', 'operations.php?view=settings#email') ?>
          <input class="input" type="email" name="test_email" placeholder="Test email address (e.g. you@example.com)" required style="max-width:280px">
          <button class="btn btn-outline" type="submit"<?= $resendKey !== '' ? '' : ' disabled' ?>>Send test email</button>
        </form>
<?php if ($resendKey === ''): ?>
        <p class="mk-sub" style="margin-top:6px">Add and save a Resend API Key above (or set <code>RESEND_API_KEY</code> in Railway) to enable live email testing.</p>
<?php endif; ?>
      </div>
    </section>

    <!-- Maps, Places & Identity -->
    <section class="op-card" id="extras">
      <h2 class="op-h2"><?= nu_icon('pin-map') ?> Google Maps (Primary), Jawg Maps (Fallback) &amp; Identity</h2>
      <p class="op-sub" style="margin-bottom:14px">Active map engine: <b><?= nu_e($activeMapLabel) ?></b>. Google Maps is used first when a key is configured; Jawg Maps automatically takes over as fallback if Google Maps is unavailable.</p>
      <?= mk_form('settings_save', ['group' => 'extras'], 'class="mk-form"', 'operations.php?view=settings#extras') ?>
        <div class="fld-row">
          <label class="fld">
            <span class="label">Google Maps API Key (Primary) <?php if ($gmKey !== ''): ?><span class="chip chip--success">Active: <?= nu_e(nu_setting_mask($gmKey)) ?></span><?php endif; ?></span>
            <input class="input" type="password" name="google_maps_api_key" autocomplete="new-password" placeholder="<?= $gmKey !== '' ? 'Leave blank to keep active Google Maps key' : 'AIza... (Maps JS, Places New, Geocoding)' ?>">
          </label>
          <label class="fld">
            <span class="label">Google Maps Map ID (optional)</span>
            <input class="input" type="text" name="google_maps_map_id" value="<?= nu_e($gmMapId) ?>" placeholder="DEMO_MAP_ID">
          </label>
        </div>
        <label class="fld">
          <span class="label">Jawg Maps Access Token (Fallback) <?php if ($jawgTok !== ''): ?><span class="chip chip--<?= $gmKey !== '' ? 'blue' : 'success' ?>"><?= $gmKey !== '' ? 'Fallback Ready' : 'Active' ?>: <?= nu_e(nu_setting_mask($jawgTok)) ?></span><?php endif; ?></span>
          <input class="input" type="password" name="jawg_access_token" autocomplete="new-password" placeholder="<?= $jawgTok !== '' ? 'Leave blank to keep saved Jawg fallback token' : 'Paste Jawg Maps fallback access token…' ?>">
        </label>
        <label class="fld">
          <span class="label">Google Places API Key (Reviews Lookup) <?php if ($gpKey !== ''): ?><span class="chip chip--success">Saved: <?= nu_e(nu_setting_mask($gpKey)) ?></span><?php endif; ?></span>
          <input class="input" type="password" name="google_places_key" autocomplete="new-password" placeholder="<?= $gpKey !== '' ? 'Leave blank to keep saved key' : 'AIza...' ?>">
        </label>
        <div class="fld-row">
          <label class="fld">
            <span class="label">Azure Face Endpoint (optional)</span>
            <input class="input" type="url" name="azure_face_endpoint" value="<?= nu_e($azEnd) ?>" placeholder="https://your-resource.cognitiveservices.azure.com">
          </label>
          <label class="fld">
            <span class="label">Azure Face Key <?php if ($azKey !== ''): ?><span class="chip chip--success">Saved: <?= nu_e(nu_setting_mask($azKey)) ?></span><?php endif; ?></span>
            <input class="input" type="password" name="azure_face_key" autocomplete="new-password" placeholder="<?= $azKey !== '' ? 'Leave blank to keep saved key' : 'Optional' ?>">
          </label>
        </div>
        <div class="row-flex mt-3" style="gap:12px;align-items:center;flex-wrap:wrap">
          <button class="btn btn-outline" type="submit">Save optional integrations</button>
<?php if (nu_setting_get('google_maps_api_key') !== ''): ?>
          <label class="check"><input type="checkbox" name="clear_google_maps_api_key" value="1"><span class="check__box"><?= nu_icon('check-lg') ?></span><span class="check__t">Clear Google Maps key</span></label>
<?php endif; ?>
<?php if ($jawgTok !== ''): ?>
          <label class="check"><input type="checkbox" name="clear_jawg_access_token" value="1"><span class="check__box"><?= nu_icon('check-lg') ?></span><span class="check__t">Clear Jawg token</span></label>
<?php endif; ?>
<?php if ($gpKey !== ''): ?>
          <label class="check"><input type="checkbox" name="clear_google_places_key" value="1"><span class="check__box"><?= nu_icon('check-lg') ?></span><span class="check__t">Clear Google Places key</span></label>
<?php endif; ?>
<?php if ($azKey !== ''): ?>
          <label class="check"><input type="checkbox" name="clear_azure_face_key" value="1"><span class="check__box"><?= nu_icon('check-lg') ?></span><span class="check__t">Clear Azure Face key</span></label>
<?php endif; ?>
        </div>
      </form>
    </section>

    <!-- Custom Domain & Hosting Reference -->
    <section class="op-card" id="domain">
      <h2 class="op-h2"><?= nu_icon('globe') ?> Custom Domain &amp; Environment</h2>
      <p class="op-sub" style="margin-bottom:0">Manage DNS verification tokens and custom domain routing directly in your hosting provider dashboard (Hostinger / Fly.io / Railway). Set <code>NUAHN_APP_URL</code> and <code>APP_ENV=production</code> as server environment variables.</p>
    </section>

<?php else: ?>
    <section class="op-card" id="audit">
      <h2 class="op-h2">Audit log <small>Who changed what. Entries cannot be edited here.</small></h2>
      <form class="mk-form mk-form--row" method="get"><input type="hidden" name="view" value="audit"><label class="op-search"><?= nu_icon('search') ?><span class="sr-only">Search the log</span><input class="input" type="search" name="q" value="<?= nu_e($aq) ?>" placeholder="Action, detail or task id"></label><button class="btn btn-outline btn-sm" type="submit">Search</button></form>
      <div class="op-tblwrap">
      <table class="op-tbl mk-tbl">
        <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Item</th><th>Detail</th></tr></thead>
        <tbody>
<?php foreach ($audit as $a): ?>
          <tr><td><?= nu_e(mk_ago($a['age_s'])) ?><small class="op-sm"><?= nu_e(mk_dt($a['created_at'], 'M j, H:i')) ?></small></td><td><?= nu_e($a['actor_name'] ?: $a['actor_role']) ?><small class="op-sm"><?= nu_e($a['actor_role']) ?></small></td><td><code><?= nu_e($a['action']) ?></code></td><td><?= nu_e($a['entity']) ?><?= $a['entity_id'] ? ' #' . (int) $a['entity_id'] : '' ?></td><td><?= nu_e($a['detail']) ?></td></tr>
<?php endforeach; ?>
        </tbody>
      </table>
      </div>
<?php if (!$audit): nu_empty('journal-text', 'No entries', 'Actions on jobs, payments, vetting and disputes are recorded here.'); endif; ?>
    </section>
<?php endif; ?>
<?php nu_workspace_close(); ?>
<?php include_once("../includes/footer.php"); ?>
