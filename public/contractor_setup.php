<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// public/contractor_setup.php: 5-tab contractor onboarding & verification hub (Contact & Profile,
// Government ID & Selfie, Trade Licence, Insurance, Google Reviews) + "Submit for verification".
// Nuahn staff review applications in operations.php (?view=vetting). Only approved contractors can send offers/quotes.
require_once("../config/init.php");
requireLogin('provider');
require_once("../includes/marketplace/view.php");
require_once("../includes/onboarding.php");
require_once("../services/StripeIdentityService.php");
require_once("../services/StripeConnectService.php");
ob_ensure_users_schema();
if (mk_ready()) StripeConnectService::ensureSchema(mk_db());

$uid    = mk_uid();
if (!mk_ready()) {
    include_once("../includes/header.php");
    echo '<div class="screen"><div class="sv-card"><h1>Verification hub is being set up</h1><p>Please refresh in a moment or ask an administrator to finish installing the marketplace tables.</p><p><a class="btn btn-primary" href="' . nu_e(nu_url('public/provider_home.php')) . '">Back to home</a></p></div></div>';
    include_once("../includes/footer.php");
    exit;
}
$user   = ob_user_get($uid);
$p      = mk_profile_ensure($uid);

// Sync Stripe Identity immediately when returning from verify.stripe.com (webhook also syncs asynchronously)
$idvSvc = new StripeIdentityService();
if (!empty($_GET['identity_return']) && $idvSvc->isConfigured()) {
    $sid = trim((string) ($user['stripe_identity_session_id'] ?? ''));
    if ((string) ($user['stripe_identity_status'] ?? '') === 'verified' && !empty($user['identity_verified'])) {
        flashSuccess('Identity verified via Stripe Identity! Your Verified badge is now live for clients.');
    } elseif ($sid !== '' && StripeIdentityService::isValidSessionId($sid)) {
        $ret = $idvSvc->retrieveVerificationSession($sid);
        if (!empty($ret['ok']) && is_array($ret['session'] ?? null)) {
            $sync = StripeIdentityService::applySessionResult(mk_db(), $uid, $ret['session'], 'return');
            if ($sync['status'] === 'verified') {
                flashSuccess('Identity verified via Stripe Identity! Your Verified badge is now live for clients.');
            } elseif ($sync['status'] === 'processing') {
                flashSuccess('Thanks! Stripe Identity is finishing your biometric ID & selfie check. This usually takes under a minute.');
            } elseif ($sync['reason'] !== '') {
                flashError($sync['reason']);
            } else {
                flashError('Your Stripe Identity check is not finished yet. Resume below whenever you are ready.');
            }
        } else {
            flashError('We could not refresh your Stripe Identity status right now. Please try again in a moment.');
        }
    }
    header('Location: ' . nu_url('public/contractor_setup.php?tab=identity'), true, 303);
    exit;
}

// Sync Stripe Connect Express bank account status immediately when returning from connect.stripe.com
$connectSvc = new StripeConnectService();
if ((!empty($_GET['connect_return']) || !empty($_GET['connect_refresh'])) && $connectSvc->isConfigured()) {
    $acctId = trim((string) ($p['stripe_account_id'] ?? ''));
    if (!empty($_GET['connect_refresh']) && $acctId !== '' && StripeConnectService::isValidAccountId($acctId)) {
        $lnk = $connectSvc->createAccountLink(
            $acctId,
            nu_app_url('public/contractor_setup.php') . '?tab=payouts&connect_refresh=1',
            nu_app_url('public/contractor_setup.php') . '?tab=payouts&connect_return=1'
        );
        if (!empty($lnk['ok']) && !empty($lnk['url'])) {
            header('Location: ' . $lnk['url'], true, 303);
            exit;
        }
        flashError($lnk['message'] ?? 'Your Stripe setup link expired. Click Connect bank account below to try again.');
    } elseif ($acctId !== '' && StripeConnectService::isValidAccountId($acctId)) {
        $ret = $connectSvc->retrieveAccount($acctId);
        if (!empty($ret['ok']) && is_array($ret['account'] ?? null)) {
            $sync = StripeConnectService::applyAccountState(mk_db(), $uid, $ret['account'], 'return');
            if (!empty($sync['payouts_enabled'])) {
                $swept = 0;
                try { $swept = mk_payout_sweep_contractor($uid); } catch (Throwable $e) { error_log('connect return sweep: ' . $e->getMessage()); }
                flashSuccess('Bank account connected! Automated Stripe payouts are now active.' . ($swept > 0 ? ' ' . $swept . ' pending payout' . ($swept === 1 ? ' was' : 's were') . ' transferred automatically.' : ''));
            } elseif (!empty($sync['details_submitted'])) {
                flashSuccess('Thanks! Stripe is verifying your bank details. Auto-payouts will activate automatically once verified.');
            } else {
                flashError('Your Stripe bank account setup is not finished yet. Click Resume bank setup below whenever you are ready.');
            }
        } else {
            flashError($ret['message'] ?? 'Could not refresh your Stripe payout status right now.');
        }
    }
    header('Location: ' . nu_url('public/contractor_setup.php?tab=payouts'), true, 303);
    exit;
}

$docs   = mk_documents($uid);
$trades = mk_trades($p);
$pd     = ob_prof_data($user);
$sum    = ob_verification_summary($user, $p);
$status = $p['vetting_status'];
$idvStatus = (string) ($user['stripe_identity_status'] ?? '');
$idvVerified = ob_provider_identity_verified($user, $p);
$idvStripeVerified = ($idvStatus === 'verified') && !empty($user['identity_verified']);
$idvLastErr = trim((string) ($pd['stripe_identity_last_error'] ?? ''));
$idvConfigured = $idvSvc->isConfigured();

$tab = (string) ($_GET['tab'] ?? 'contact');
if (!in_array($tab, ['contact', 'identity', 'licence', 'insurance', 'reviews', 'payouts'], true)) $tab = 'contact';
$connectConfigured = $connectSvc->isConfigured();
$connectAcctId = trim((string) ($p['stripe_account_id'] ?? ''));
$connectEnabled = !empty($p['stripe_payouts_enabled']);
$connectSubmitted = !empty($p['stripe_details_submitted']);
$connectStatus = (string) ($p['stripe_connect_status'] ?? ($connectEnabled ? 'active' : ($connectAcctId !== '' ? 'pending' : 'not_started')));
$payoutEmail = trim((string) ($p['payout_email'] ?? ''));
$needCat = trim((string) ($_GET['need'] ?? ''));

$labels = [
    'draft'             => ['Not submitted', 'chip--plain'],
    'pending'           => ['Waiting for review', 'chip--warning'],
    'in_review'         => ['In review', 'chip--warning'],
    'changes_requested' => ['Changes requested', 'chip--warning'],
    'approved'          => ['Approved', 'chip--success'],
    'rejected'          => ['Not approved', 'chip--danger'],
];
$chk = [
    'identity'  => ['Government ID', 'chk_identity'],
    'insurance' => ['Liability insurance', 'chk_insurance'],
    'licence'   => ['Trade licence (mechanics)', 'chk_licence'],
    'cert'      => ['Certificate (optional)', 'chk_cert'],
];
$chkWords = [
    'missing'  => 'Not uploaded',
    'review'   => 'Uploaded, waiting for review',
    'ok'       => 'Verified',
    'rejected' => 'Rejected — please upload again',
    'na'       => 'Not required',
];
$locked = in_array($status, ['pending', 'in_review'], true);

$docsByKind = ['identity' => [], 'insurance' => [], 'licence' => [], 'cert' => []];
foreach ($docs as $d) {
    $docsByKind[$d['kind']][] = $d;
}

$tabDefs = [
    'contact'   => ['Contact & Profile', $sum['contact_ok'] ? 'ok' : 'pending'],
    'identity'  => ['Government ID', $sum['id_status']],
    'licence'   => ['Trade Licence', $sum['needs_licence'] ? $sum['lic_status'] : ($p['chk_licence'] === 'ok' ? 'ok' : 'na')],
    'insurance' => ['Insurance', $sum['ins_status']],
    'payouts'   => ['Payouts & Bank', $connectEnabled ? 'ok' : ($connectStatus === 'restricted' ? 'rejected' : ($connectAcctId !== '' ? 'pending' : 'optional'))],
    'reviews'   => ['Google Reviews', $sum['gr_status'] ?: 'optional'],
];

$grStatus = $sum['gr_status'];
$grMessages = [
    'approved'  => ['chip--success', 'Approved', 'Your Google reviews are verified and linked to your profile.'],
    'in_review' => ['chip--warning', 'In review', 'Your Google Business listing is being verified. This usually takes less than 24 hours.'],
    'pending'   => ['chip--warning', 'Pending verification', 'Your Google Business submission is waiting for staff verification (usually within 24 hours).'],
    'rejected'  => ['chip--danger',  'Rejected', 'Your Google Business submission was rejected. Check the listing details below and resubmit.'],
    'skipped'   => ['chip--plain',   'Skipped', 'Optional — link your Google Business anytime to display verified client reviews.'],
];

include_once("../includes/header.php");
?>
<?php nu_workspace_open('provider', 'profile'); ?>
    <header class="pd-head">
      <div>
        <h1>Verification &amp; contractor profile</h1>
        <p>Complete your contact checks, Government ID, insurance, and trade licence to unlock job offers and quotes.</p>
      </div>
      <span class="chip <?= nu_e($labels[$status][1]) ?>"><?= nu_e($labels[$status][0]) ?></span>
    </header>

<?php if ($needCat === 'mobile-mechanics'): ?>
    <div class="mk-note mk-note--warn">
      <?= nu_icon('exclamation-circle') ?>
      <div><b>This category requires a trade licence to quote</b><p>Upload your mechanic trade licence or Red Seal certification below, then submit your profile for review.</p></div>
    </div>
<?php endif; ?>

<?php if (!empty($p['vet_note']) && in_array($status, ['changes_requested', 'rejected', 'approved'], true)): ?>
    <div class="mk-note<?= $status === 'approved' ? '' : ' mk-note--warn' ?>"><?= nu_icon($status === 'approved' ? 'check-circle-fill' : 'info-circle') ?><div><b>Note from Nuahn</b><p><?= nu_e($p['vet_note']) ?></p></div></div>
<?php endif; ?>

<?php if ($status === 'approved'): ?>
    <div class="mk-note"><?= nu_icon('shield-check') ?><div><b>You are approved.</b><p>You can send offers and quotes on open jobs. <a href="<?= nu_e(nu_url('public/open_jobs.php')) ?>">Browse open jobs</a></p></div></div>
<?php endif; ?>

    <!-- Verification readiness summary -->
    <section class="sv-card mk-sec">
      <div class="ob-progress-head">
        <div>
          <b>Verification readiness: <?= (int) $sum['required_done'] ?> of <?= (int) $sum['required_total'] ?> required documents uploaded</b>
          <small class="hint">Government ID + liability insurance<?= $sum['needs_licence'] ? ' + mobile mechanic trade licence' : '' ?> are required before approval.</small>
        </div>
        <span class="chip <?= $sum['pct'] >= 100 ? 'chip--success' : 'chip--warning' ?>"><?= (int) $sum['pct'] ?>%</span>
      </div>
      <div class="ob-progress" role="progressbar" aria-valuenow="<?= (int) $sum['pct'] ?>" aria-valuemin="0" aria-valuemax="100">
        <span style="width:<?= (int) $sum['pct'] ?>%"></span>
      </div>
    </section>

    <!-- 5-Tab Navigation (Nuahn native .op-tabs) -->
    <nav class="op-tabs" aria-label="Verification sections">
<?php foreach ($tabDefs as $tk => [$tl, $tst]):
        $badge = '';
        if ($tst === 'ok' || $tst === 'approved') $badge = ' ✓';
        elseif ($tst === 'rejected') $badge = ' !';
?>
      <a href="?tab=<?= nu_e($tk) ?>"<?= $tk === $tab ? ' aria-current="page"' : '' ?>><?= nu_e($tl . $badge) ?></a>
<?php endforeach; ?>
    </nav>

<?php if ($tab === 'contact'): ?>
    <!-- PREMIUM SERVICE PROVIDER OPT-IN -->
    <?php $isPremProv = mk_is_premium_provider($uid); ?>
    <section class="sv-card mk-sec" id="premium-provider">
      <div class="ob-progress-head">
        <div>
          <h2 style="margin:0 0 var(--s1)"><?= nu_icon('star-fill') ?> Premium Service Provider</h2>
          <p class="mk-sub" style="margin:0">Opt in to accept <strong>Premium residential contracts</strong> (2-month, 3-month, full winter, monthly mechanic &amp; car wash) and <strong>Business Premium projects</strong> (group homes, apartments, gas stations, strip malls, restaurants, motels &amp; more). Standard marketplace commission is <?= (int) MK_COMMISSION_PCT ?>%; Premium contracts carry the designated Premium platform commission (currently <?= (int) MK_PREMIUM_COMMISSION_PCT ?>%).</p>
        </div>
        <span class="chip <?= $isPremProv ? 'chip--success' : 'chip--plain' ?>"><?= $isPremProv ? 'Premium active' : 'General only' ?></span>
      </div>
      <?= mk_form('premium_provider_toggle', ['premium_provider' => $isPremProv ? '0' : '1'], 'style="margin-top:var(--s3)"', 'contractor_setup.php?tab=contact#premium-provider') ?>
        <button type="submit" class="btn <?= $isPremProv ? 'btn-outline' : 'btn-primary' ?> btn-sm"><?= $isPremProv ? 'Switch back to General only' : 'Enable Premium Service Provider status' ?></button>
      </form>
    </section>

    <!-- TAB 1: CONTACT VERIFICATION + PROFILE + SOCIAL LINKS -->
    <section class="sv-card mk-sec">
      <h2>Contact verification</h2>
      <p class="mk-sub">Verified phone and email details let homeowners and Nuahn reach you quickly for roadside and scheduled jobs.</p>
      <ul class="mk-docs">
        <li>
          <span>
            <b>Email address</b>
            <small><?= nu_e($user['email'] ?? '') ?></small>
          </span>
          <?php if ($sum['email_ok']): ?>
            <span class="chip chip--success">Verified</span>
          <?php else: ?>
            <div class="nu-verify-stack">
              <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" class="mk-inline">
                <?= nu_csrf_field() ?>
                <input type="hidden" name="do" value="resend_email">
                <input type="hidden" name="back" value="public/contractor_setup.php?tab=contact">
                <button type="submit" class="btn btn-outline btn-sm">Send 6-digit email code</button>
              </form>
              <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" class="mk-inline nu-input-group nu-input-group--sm">
                <?= nu_csrf_field() ?>
                <input type="hidden" name="do" value="verify_email_otp">
                <input type="hidden" name="back" value="public/contractor_setup.php?tab=contact">
                <input type="text" class="input input--sm" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="6-digit code" value="" required>
                <button type="submit" class="btn btn-primary btn-sm">Verify</button>
              </form>
            </div>
          <?php endif; ?>
        </li>
        <li>
          <span>
            <b>Phone number</b>
            <small><?= nu_e(($user['phone'] ?? '') ?: 'Not verified yet') ?></small>
          </span>
          <span class="chip <?= $sum['phone_ok'] ? 'chip--success' : 'chip--warning' ?>"><?= $sum['phone_ok'] ? 'Verified' : 'Unverified' ?></span>
        </li>
      </ul>

      <?php if (!$sum['phone_ok']): ?>
        <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" class="mk-form" id="hubPhoneForm" style="margin-top:var(--s4)">
          <?= nu_csrf_field() ?>
          <input type="hidden" name="do" value="verify_phone">
          <input type="hidden" name="back" value="public/contractor_setup.php?tab=contact">
          <div class="ob-phone-row">
            <select class="input ob-cc" name="phone_code" id="h-cc"><option value="+1" selected>+1</option></select>
            <input type="tel" class="input" name="phone" id="h-phone" value="<?= nu_e(preg_replace('/^\+1/', '', (string) ($user['phone'] ?? ''))) ?>" placeholder="780 555 1234" required>
          </div>
          <div class="nu-verify-stack">
            <button type="button" class="btn btn-outline btn-sm" id="h-get-code">Send SMS code</button>
            <div class="nu-input-group">
              <input type="text" class="input" name="otp" id="h-otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="Enter 6-digit code" required>
              <button type="submit" class="btn btn-primary btn-sm">Verify phone</button>
            </div>
          </div>
          <p class="hint" id="h-otp-status" aria-live="polite"></p>
        </form>
      <?php endif; ?>
    </section>

    <section class="sv-card mk-sec">
      <h2>Services and base</h2>
      <?= mk_form('profile_save', [], 'class="mk-form"', 'contractor_setup.php?tab=contact') ?>
        <fieldset class="fld"><legend class="label">Services you offer</legend>
          <label class="mk-check"><input type="checkbox" name="trades[]" value="snow-removal" <?= in_array('snow-removal', $trades, true) ? 'checked' : '' ?>><span><b>Winter snow removal</b></span></label>
          <label class="mk-check"><input type="checkbox" name="trades[]" value="mobile-mechanics" <?= in_array('mobile-mechanics', $trades, true) ? 'checked' : '' ?>><span><b>Mobile mechanics</b><small>Requires trade licence</small></span></label>
        </fieldset>
        <label class="fld"><span class="label">Headline</span><input class="input" name="headline" maxlength="160" value="<?= nu_e($p['headline'] ?? '') ?>" placeholder="e.g. Reliable driveway clearing, 6 years in Edmonton"></label>
        <label class="fld"><span class="label">About you</span><textarea class="input" name="about" rows="3" maxlength="1500"><?= nu_e($p['about'] ?? ($p['bio'] ?? '')) ?></textarea></label>
        <label class="fld"><span class="label">Equipment</span><input class="input" name="equipment" maxlength="255" value="<?= nu_e($p['equipment'] ?? '') ?>" placeholder="e.g. 2 trucks with plows, snow blowers, ice melt"></label>
        <?= nu_map_picker(['name' => 'base', 'label' => 'Base address (where you start from)', 'address' => $p['base_address'] ?? ($p['service_city'] ?? ''), 'lat' => $p['base_lat'] ?? 53.4891, 'lng' => $p['base_lng'] ?? -113.5262, 'placeholder' => 'Your yard, shop or home address']) ?>
        <label class="fld"><span class="label">How far will you travel? (km)</span><input class="input" type="number" name="radius_km" min="1" max="100" value="<?= (int) ($p['radius_km'] ?? 25) ?>"></label>
        <button class="btn btn-primary" type="submit"><?= nu_icon('check2') ?> Save services &amp; base</button>
      </form>
    </section>

    <section class="sv-card mk-sec">
      <h2>Profile photo &amp; social links</h2>
      <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" enctype="multipart/form-data" class="mk-form">
        <?= nu_csrf_field() ?>
        <input type="hidden" name="do" value="save_social">
        <input type="hidden" name="back" value="public/contractor_setup.php?tab=contact">
        <div class="ob-avatar-row">
          <div class="ob-avatar-preview" id="hub-avatar-preview">
            <?php if (nu_upload_exists($user['photo'] ?? '')): ?>
              <img src="<?= nu_e(nu_upload_url($user['photo'])) ?>" alt="Profile photo">
            <?php else: ?>
              <span><?= nu_e(nu_initials($user['name'] ?? 'P')) ?></span>
            <?php endif; ?>
          </div>
          <div class="ob-avatar-meta">
            <label class="btn btn-outline btn-sm" for="hub-avatar"><?= nu_icon('upload') ?> Change photo</label>
            <input type="file" id="hub-avatar" name="avatar" accept="image/jpeg,image/png,image/webp" hidden>
            <small class="hint" id="hub-avatar-hint">JPG, PNG or WebP up to 10 MB.</small>
          </div>
        </div>
        <script>
        (function () {
          var inp = document.getElementById('hub-avatar');
          var prev = document.getElementById('hub-avatar-preview');
          var hint = document.getElementById('hub-avatar-hint');
          if (!inp || !prev) return;
          inp.addEventListener('change', function () {
            var f = inp.files && inp.files[0];
            if (!f) return;
            if (hint) hint.textContent = 'Selected: ' + f.name + ' — click Save photo & links to apply.';
            var r = new FileReader();
            r.onload = function (ev) {
              prev.innerHTML = '';
              var img = document.createElement('img');
              img.src = ev.target.result;
              img.alt = 'Selected profile photo';
              prev.appendChild(img);
            };
            r.readAsDataURL(f);
          });
        })();
        </script>
        <div class="ob-grid-2">
          <label class="fld"><span class="label">Website URL</span><input class="input" type="url" name="website_url" value="<?= nu_e($pd['website_url'] ?? '') ?>" placeholder="https://yourbusiness.ca"></label>
          <label class="fld"><span class="label">Instagram username</span><input class="input" type="text" name="instagram_url" value="<?= nu_e(preg_replace('#^https?://(www\.)?instagram\.com/#i', '', (string) ($pd['instagram_url'] ?? ''))) ?>" placeholder="yourhandle"></label>
          <label class="fld"><span class="label">Facebook URL</span><input class="input" type="url" name="facebook_url" value="<?= nu_e($pd['facebook_url'] ?? '') ?>" placeholder="https://facebook.com/yourpage"></label>
          <label class="fld"><span class="label">HomeStars URL</span><input class="input" type="url" name="homestars_url" value="<?= nu_e($pd['homestars_url'] ?? '') ?>" placeholder="https://homestars.com/companies/..."></label>
          <label class="fld"><span class="label">TikTok URL</span><input class="input" type="url" name="tiktok_url" value="<?= nu_e($pd['tiktok_url'] ?? '') ?>" placeholder="https://tiktok.com/@yourhandle"></label>
        </div>
        <button class="btn btn-outline" type="submit"><?= nu_icon('check2') ?> Save photo &amp; links</button>
      </form>
    </section>

<?php elseif ($tab === 'identity'): ?>
    <!-- TAB 2: STRIPE IDENTITY BIOMETRIC VERIFICATION + MANUAL FALLBACK -->
    <section class="sv-card mk-sec" id="stripe-identity">
      <div class="ob-progress-head">
        <div>
          <h2>Biometric Identity Verification <small class="ob-sub-inline">(unlocks your Verified badge)</small></h2>
          <p class="mk-sub">Confirm you are a real human with a live government ID scan and biometric selfie via Stripe Identity. Verified pros earn a <b>Verified</b> badge visible to clients across search, profiles, offers, and quotes.</p>
        </div>
        <?php
          $idvChip = ['chip--plain', 'Not started'];
          if ($idvStripeVerified) {
              $idvChip = ['chip--success', 'Verified'];
          } elseif ($idvStatus === 'processing') {
              $idvChip = ['chip--warning', 'Processing'];
          } elseif ($idvStatus === 'requires_input') {
              $idvChip = [$idvLastErr !== '' ? 'chip--danger' : 'chip--warning', $idvLastErr !== '' ? 'Action required' : 'In progress'];
          } elseif ($idvStatus === 'canceled') {
              $idvChip = ['chip--plain', 'Canceled'];
          }
        ?>
        <span class="chip <?= nu_e($idvChip[0]) ?>"><?= nu_e($idvChip[1]) ?></span>
      </div>

      <?php if ($idvStripeVerified): ?>
        <div class="mk-note" style="margin-top:var(--s3)">
          <?= nu_icon('patch-check-fill') ?>
          <div>
            <b>Identity &amp; live selfie verified</b>
            <p>
              Your government ID and biometric selfie match were confirmed via Stripe Identity<?= !empty($user['stripe_identity_verified_at']) ? ' on ' . nu_e(mk_dt($user['stripe_identity_verified_at'], 'M j, Y')) : '' ?>.
              Your <b>ID Verified</b> badge is now active on your public profile and client search results.
            </p>
          </div>
        </div>
      <?php else: ?>
        <?php if ($idvStatus === 'processing'): ?>
          <div class="mk-note mk-note--warn" style="margin-top:var(--s3)">
            <?= nu_icon('hourglass-split') ?>
            <div>
              <b>Stripe Identity is reviewing your capture</b>
              <p>Your government ID and live selfie are being verified. This usually finishes within a minute — refresh status below or check back shortly.</p>
            </div>
          </div>
          <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" style="margin-top:var(--s3)">
            <?= nu_csrf_field() ?>
            <input type="hidden" name="do" value="stripe_identity_refresh">
            <input type="hidden" name="back" value="public/contractor_setup.php?tab=identity">
            <button class="btn btn-outline" type="submit"><?= nu_icon('arrow-clockwise') ?> Refresh verification status</button>
          </form>
        <?php else: ?>
          <?php if ($idvLastErr !== ''): ?>
            <div class="mk-note mk-note--warn" style="margin-top:var(--s3)">
              <?= nu_icon('exclamation-circle') ?>
              <div><b>Previous attempt needs attention</b><p><?= nu_e($idvLastErr) ?></p></div>
            </div>
          <?php endif; ?>

          <ul class="ob-rules" style="margin-top:var(--s3)">
            <li><?= nu_icon('check-circle-fill') ?><span>Accepted Canadian photo IDs: <b>Driver’s licence, Canadian passport, or provincial photo ID card</b> (unexpired).</span></li>
            <li><?= nu_icon('camera') ?><span><b>Live biometric selfie check:</b> Stripe compares a real-time selfie with your ID photo to confirm a live human (desktop users can scan a QR code to finish on their phone).</span></li>
            <li><?= nu_icon('patch-check-fill') ?><span><b>Instant client trust badge:</b> Once verified, your account automatically receives the <b>ID Verified</b> badge on the client side and marks your ID check complete.</span></li>
            <li><?= nu_icon('shield-lock') ?><span><b>Privacy first:</b> Biometric matching is processed securely by Stripe Identity. Nuahn never stores raw biometric templates on our servers.</span></li>
          </ul>

          <?php if ($idvConfigured): ?>
            <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" class="mk-form" style="margin-top:var(--s4)">
              <?= nu_csrf_field() ?>
              <input type="hidden" name="do" value="stripe_identity_start">
              <input type="hidden" name="back" value="public/contractor_setup.php?tab=identity">
              <?php if ($idvLastErr !== '' || $idvStatus === 'canceled'): ?>
                <input type="hidden" name="force_new" value="1">
              <?php endif; ?>
              <label class="mk-check" style="margin-bottom:var(--s3)">
                <input type="checkbox" name="biometric_consent" value="1" required>
                <span><b>Biometric verification consent</b><small>I consent to Stripe Identity capturing and processing images of my government ID and live facial biometrics to verify my identity on Nuahn Seasonal Hub.</small></span>
              </label>
              <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <button class="btn btn-primary" type="submit">
                  <?= nu_icon('shield-check') ?>
                  <?= $idvLastErr !== '' || $idvStatus === 'canceled' ? 'Retry verification with Stripe' : ($idvStatus === 'requires_input' ? 'Continue verification with Stripe' : 'Verify identity with Stripe') ?>
                </button>
                <?php if ($idvSvc->isTestMode()): ?>
                  <span class="chip chip--warning">Stripe Test Mode</span>
                <?php endif; ?>
              </div>
            </form>
          <?php else: ?>
            <div class="mk-note mk-note--warn" style="margin-top:var(--s3)">
              <?= nu_icon('info-circle') ?>
              <div>
                <b>Instant Stripe Identity is not connected yet</b>
                <p>Until Stripe API keys are enabled in Operations &rarr; Settings, you can upload your Government ID and selfie below for manual staff vetting.</p>
              </div>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
    </section>

    <section class="sv-card mk-sec">
      <div class="ob-progress-head">
        <div>
          <h2>Manual ID upload <small class="ob-sub-inline">(backup for staff review)</small></h2>
          <p class="mk-sub">Only needed if you cannot complete live Stripe Identity verification or if staff requested a copy.</p>
        </div>
        <span class="chip <?= $p['chk_identity'] === 'ok' ? 'chip--success' : ($p['chk_identity'] === 'rejected' ? 'chip--danger' : 'chip--warning') ?>"><?= nu_e($chkWords[$p['chk_identity']] ?? $p['chk_identity']) ?></span>
      </div>

      <ul class="ob-rules">
        <li><?= nu_icon('check-circle-fill') ?><span>Accepted Canadian IDs: <b>Driver’s licence, Canadian passport, provincial photo ID, or Certificate of Indian Status</b> (please do not upload provincial health cards).</span></li>
        <li><?= nu_icon('check-circle-fill') ?><span><b>Name must match your profile name</b> (<?= nu_e($user['name'] ?? '') ?>).</span></li>
        <li><?= nu_icon('check-circle-fill') ?><span><b>Expired documents are not accepted.</b> You must be authorized to work in Canada.</span></li>
        <li><?= nu_icon('shield-lock') ?><span>Files are stored privately — only Nuahn vetting reviewers can open them.</span></li>
      </ul>

<?php if (!$locked && $status !== 'approved' && !$idvStripeVerified): ?>
      <?= mk_form('doc_upload', ['kind' => 'identity'], 'class="mk-form mk-form--row" enctype="multipart/form-data"', 'contractor_setup.php?tab=identity') ?>
        <label class="fld"><span class="label">Government ID file (PDF, JPG or PNG, max 10 MB)</span><input class="input" type="file" name="doc[]" accept="application/pdf,image/jpeg,image/png" required></label>
        <label class="fld"><span class="label">ID expiry date *</span><input class="input" type="date" name="expires_on" required></label>
        <button class="btn btn-outline" type="submit"><?= nu_icon('upload') ?> Upload ID proof</button>
      </form>
<?php endif; ?>

<?php if ($docsByKind['identity']): ?>
      <ul class="mk-docs mk-docs--files" style="margin-top:var(--s4)">
<?php foreach ($docsByKind['identity'] as $d): ?>
        <li><span><?= nu_icon('file-earmark-text') ?> Government ID <small>uploaded <?= nu_e(mk_dt($d['created_at'])) ?><?= $d['expires_on'] ? ' · expires ' . nu_e($d['expires_on']) : '' ?></small></span>
          <a class="linkbtn" href="<?= nu_e(nu_url('public/media.php?d=' . (int) $d['id'])) ?>" target="_blank" rel="noopener">View</a></li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
    </section>

<?php if (!$idvStripeVerified): ?>
    <section class="sv-card mk-sec">
      <div class="ob-progress-head">
        <div>
          <h2>Manual selfie photo <small class="ob-sub-inline">(optional fallback)</small></h2>
          <p class="mk-sub">If you uploaded a manual ID above, add a clear front-facing selfie for Nuahn reviewers.</p>
        </div>
        <?php $fv = (string) ($user['face_verified'] ?? 'pending'); ?>
        <span class="chip <?= $fv === 'verified' ? 'chip--success' : ($fv === 'failed' ? 'chip--danger' : 'chip--plain') ?>"><?= !empty($user['selfie_photo']) ? nu_e(ucfirst($fv)) : 'Not uploaded' ?></span>
      </div>
<?php if (!$locked && $status !== 'approved'): ?>
      <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" enctype="multipart/form-data" class="mk-form mk-form--row">
        <?= nu_csrf_field() ?>
        <input type="hidden" name="do" value="upload_selfie">
        <input type="hidden" name="back" value="public/contractor_setup.php?tab=identity">
        <label class="fld"><span class="label">Selfie photo (JPG or PNG)</span><input class="input" type="file" name="selfie" accept="image/jpeg,image/png,image/webp" required></label>
        <button class="btn btn-outline" type="submit"><?= nu_icon('camera') ?> Upload selfie</button>
      </form>
<?php endif; ?>
      <?php if (!empty($user['selfie_photo'])): ?>
        <p class="hint" style="margin-top:var(--s3)">Selfie on file — <a href="<?= nu_e(nu_url('public/media.php?selfie=' . (int) $uid)) ?>" target="_blank" rel="noopener">view private copy</a>.</p>
      <?php endif; ?>
    </section>
<?php endif; ?>

<?php elseif ($tab === 'licence'): ?>
    <!-- TAB 3: TRADE LICENCE & CERTIFICATION (CATEGORY-GATED) -->
    <section class="sv-card mk-sec">
      <div class="ob-progress-head">
        <div>
          <h2>Trade licence &amp; certification</h2>
          <p class="mk-sub">
            <?php if ($sum['needs_licence']): ?>
              <b>Required for Mobile Mechanics:</b> upload your active provincial automotive technician licence or Red Seal certificate before quoting.
            <?php else: ?>
              Optional for Winter Snow Removal. Upload any trade certificate if you also plan to offer Mobile Mechanics or regulated trades.
            <?php endif; ?>
          </p>
        </div>
        <span class="chip <?= $p['chk_licence'] === 'ok' ? 'chip--success' : ($p['chk_licence'] === 'rejected' ? 'chip--danger' : ($sum['needs_licence'] ? 'chip--warning' : 'chip--plain')) ?>">
          <?= nu_e($chkWords[$p['chk_licence']] ?? $p['chk_licence']) ?>
        </span>
      </div>

      <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" class="mk-form" style="margin-bottom:var(--s5)">
        <?= nu_csrf_field() ?>
        <input type="hidden" name="do" value="save_credentials">
        <input type="hidden" name="tab" value="licence">
        <input type="hidden" name="back" value="public/contractor_setup.php?tab=licence">
        <div class="ob-grid-2">
          <label class="fld"><span class="label">Licence number</span><input class="input" name="license_number" maxlength="100" value="<?= nu_e($user['license_number'] ?? '') ?>" placeholder="e.g. AB-AST-123456"></label>
          <label class="fld"><span class="label">Issuing authority</span><input class="input" name="issuing_authority" maxlength="255" value="<?= nu_e($user['issuing_authority'] ?? '') ?>" placeholder="e.g. Alberta AIT / Skilled Trades Ontario"></label>
          <label class="fld"><span class="label">Red Seal / certification number (optional)</span><input class="input" name="certification_number" maxlength="100" value="<?= nu_e($user['certification_number'] ?? '') ?>"></label>
          <label class="fld"><span class="label">Licence expiry date</span><input class="input" type="date" name="license_expiry" value="<?= nu_e($user['license_expiry'] ?? '') ?>"></label>
        </div>
        <button class="btn btn-outline" type="submit"><?= nu_icon('check2') ?> Save licence details</button>
      </form>

<?php if (!$locked && ($status !== 'approved' || ($p['chk_licence'] ?? '') !== 'ok')): ?>
      <?= mk_form('doc_upload', [], 'class="mk-form mk-form--row" enctype="multipart/form-data"', 'contractor_setup.php?tab=licence') ?>
        <label class="fld"><span class="label">Document type</span>
          <select class="input" name="kind">
            <option value="licence">Trade licence</option>
            <option value="cert">Trade certificate (optional)</option>
          </select>
        </label>
        <label class="fld"><span class="label">Document file (PDF, JPG or PNG)</span><input class="input" type="file" name="doc[]" accept="application/pdf,image/jpeg,image/png" required></label>
        <label class="fld"><span class="label">Expires</span><input class="input" type="date" name="expires_on" value="<?= nu_e($user['license_expiry'] ?? '') ?>"></label>
        <button class="btn btn-primary" type="submit"><?= nu_icon('upload') ?> Upload document</button>
      </form>
<?php endif; ?>

<?php $licDocs = array_merge($docsByKind['licence'], $docsByKind['cert']); if ($licDocs): ?>
      <ul class="mk-docs mk-docs--files" style="margin-top:var(--s4)">
<?php foreach ($licDocs as $d): ?>
        <li><span><?= nu_icon('file-earmark-text') ?> <?= nu_e($chk[$d['kind']][0] ?? ucfirst($d['kind'])) ?> <small>uploaded <?= nu_e(mk_dt($d['created_at'])) ?><?= $d['expires_on'] ? ' · expires ' . nu_e($d['expires_on']) : '' ?></small></span>
          <a class="linkbtn" href="<?= nu_e(nu_url('public/media.php?d=' . (int) $d['id'])) ?>" target="_blank" rel="noopener">View</a></li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
    </section>

<?php elseif ($tab === 'insurance'): ?>
    <!-- TAB 4: LIABILITY INSURANCE -->
    <section class="sv-card mk-sec">
      <div class="ob-progress-head">
        <div>
          <h2>Liability insurance</h2>
          <p class="mk-sub">Active commercial general liability coverage protects both you and homeowners on every booking.</p>
        </div>
        <span class="chip <?= $p['chk_insurance'] === 'ok' ? 'chip--success' : ($p['chk_insurance'] === 'rejected' ? 'chip--danger' : 'chip--warning') ?>"><?= nu_e($chkWords[$p['chk_insurance']] ?? $p['chk_insurance']) ?></span>
      </div>

      <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" class="mk-form mk-form--row" style="margin-bottom:var(--s5)">
        <?= nu_csrf_field() ?>
        <input type="hidden" name="do" value="save_credentials">
        <input type="hidden" name="tab" value="insurance">
        <input type="hidden" name="back" value="public/contractor_setup.php?tab=insurance">
        <label class="fld"><span class="label">Policy number</span><input class="input" name="insurance_number" maxlength="100" value="<?= nu_e($user['insurance_number'] ?? '') ?>" placeholder="e.g. CGL-98980980"></label>
        <button class="btn btn-outline" type="submit"><?= nu_icon('check2') ?> Save policy #</button>
      </form>

<?php if (!$locked && $status !== 'approved'): ?>
      <?= mk_form('doc_upload', ['kind' => 'insurance'], 'class="mk-form mk-form--row" enctype="multipart/form-data"', 'contractor_setup.php?tab=insurance') ?>
        <label class="fld"><span class="label">Certificate of insurance (PDF, JPG or PNG)</span><input class="input" type="file" name="doc[]" accept="application/pdf,image/jpeg,image/png" required></label>
        <label class="fld"><span class="label">Policy expiry date *</span><input class="input" type="date" name="expires_on" required></label>
        <button class="btn btn-primary" type="submit"><?= nu_icon('upload') ?> Upload insurance</button>
      </form>
<?php endif; ?>

<?php if ($docsByKind['insurance']): ?>
      <ul class="mk-docs mk-docs--files" style="margin-top:var(--s4)">
<?php foreach ($docsByKind['insurance'] as $d): ?>
        <li><span><?= nu_icon('file-earmark-text') ?> Liability insurance <small>uploaded <?= nu_e(mk_dt($d['created_at'])) ?><?= $d['expires_on'] ? ' · expires ' . nu_e($d['expires_on']) : '' ?></small></span>
          <a class="linkbtn" href="<?= nu_e(nu_url('public/media.php?d=' . (int) $d['id'])) ?>" target="_blank" rel="noopener">View</a></li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
    </section>

<?php elseif ($tab === 'payouts'): ?>
    <!-- TAB 5: PAYOUTS & BANK ACCOUNT (STRIPE CONNECT EXPRESS + INTERAC FALLBACK) -->
    <section class="sv-card mk-sec">
      <div class="ob-progress-head">
        <div>
          <h2>Bank account &amp; automatic payouts</h2>
          <p class="mk-sub">Connect your Canadian bank account via Stripe Express so approved jobs transfer directly to your bank automatically.</p>
        </div>
        <?php
          $cChip = $connectEnabled ? ['chip--success', 'Auto-Payouts Active']
                 : ($connectStatus === 'restricted' ? ['chip--danger', 'Action Required']
                 : ($connectAcctId !== '' ? ['chip--warning', 'Setup Pending'] : ['chip--plain', 'Not Connected']));
        ?>
        <span class="chip <?= nu_e($cChip[0]) ?>"><?= nu_e($cChip[1]) ?></span>
      </div>

      <div class="mk-note<?= $connectStatus === 'restricted' ? ' mk-note--warn' : '' ?>" style="margin-bottom:var(--s5)">
        <?= nu_icon($connectEnabled ? 'check-circle-fill' : 'shield-lock-fill') ?>
        <div>
<?php if ($connectEnabled): ?>
          <b>Connected to Stripe Express (<?= nu_e(substr($connectAcctId, 0, 12)) ?>…)</b>
          <p>When a client approves your finished job (or after the 48-hour auto-release), Nuahn automatically transfers your net payout straight to your connected bank account.</p>
<?php elseif ($connectAcctId !== ''): ?>
          <b>Stripe bank setup in progress</b>
          <p><?= $connectStatus === 'restricted' ? 'Stripe needs additional information before payouts can be sent to your bank.' : 'Finish entering your Canadian bank transit, institution, and account details on Stripe to turn on automatic payouts.' ?></p>
<?php else: ?>
          <b>Get paid directly to your bank account</b>
          <p>Nuahn uses <b>Stripe Connect Express</b> so your banking details stay encrypted with Stripe and never touch our servers. Takes about 2 minutes.</p>
<?php endif; ?>
        </div>
      </div>

      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:var(--s5)">
<?php if ($connectConfigured): ?>
<?php if ($connectEnabled): ?>
        <?= mk_form('stripe_connect_dashboard', [], '', 'contractor_setup.php?tab=payouts') ?>
          <button class="btn btn-primary" type="submit"><?= nu_icon('box-arrow-up-right') ?> Open Stripe Payout Dashboard</button>
        </form>
        <a class="btn btn-outline" href="<?= nu_e(nu_url('public/contractor_setup.php?tab=payouts&connect_return=1')) ?>"><?= nu_icon('arrow-clockwise') ?> Refresh status</a>
<?php else: ?>
        <?= mk_form('stripe_connect_start', [], '', 'contractor_setup.php?tab=payouts') ?>
          <button class="btn btn-primary" type="submit"><?= nu_icon('bank2') ?> <?= $connectAcctId !== '' ? 'Resume bank account setup' : 'Connect bank account with Stripe' ?></button>
        </form>
<?php if ($connectAcctId !== ''): ?>
        <a class="btn btn-outline" href="<?= nu_e(nu_url('public/contractor_setup.php?tab=payouts&connect_return=1')) ?>"><?= nu_icon('arrow-clockwise') ?> Refresh status</a>
<?php endif; ?>
<?php endif; ?>
<?php else: ?>
        <p class="mk-sub">Live Stripe keys are not active on this environment yet. Save your Interac e-Transfer email below for manual payouts.</p>
<?php endif; ?>
      </div>

      <hr style="border:none;border-top:1px solid var(--border);margin:var(--s5) 0">
      <h3 style="margin:0 0 6px;font-size:16px">Interac e-Transfer fallback (optional)</h3>
      <p class="mk-sub" style="margin-bottom:var(--s3)">If you have not finished Stripe Connect yet, Nuahn Ops can send manual Interac e-Transfer payouts to this email.</p>
      <?= mk_form('payout_email_save', [], 'class="mk-form mk-form--row"', 'contractor_setup.php?tab=payouts') ?>
        <label class="fld"><span class="label">Interac e-Transfer email</span><input class="input" type="email" name="payout_email" maxlength="190" value="<?= nu_e($payoutEmail) ?>" placeholder="payouts@yourbusiness.ca"></label>
        <button class="btn btn-outline" type="submit"><?= nu_icon('check2') ?> Save payout email</button>
      </form>
    </section>

<?php else: // TAB 6: GOOGLE REVIEWS ?>
    <section class="sv-card mk-sec">
      <div class="ob-progress-head">
        <div>
          <h2>Google Reviews</h2>
          <p class="mk-sub">Optional — link your Canadian Google Business listing to showcase verified reviews on your profile.</p>
        </div>
        <?php $grBadge = $grMessages[$grStatus] ?? ['chip--plain', 'Not linked', 'Link your Google Business below to display verified client reviews.']; ?>
        <span class="chip <?= nu_e($grBadge[0]) ?>"><?= nu_e($grBadge[1]) ?></span>
      </div>

      <div class="mk-note<?= $grStatus === 'rejected' ? ' mk-note--warn' : '' ?>" style="margin-bottom:var(--s5)">
        <?= nu_icon($grStatus === 'approved' ? 'check-circle-fill' : 'info-circle') ?>
        <div>
          <b><?= nu_e($pd['google_business_name'] ?? 'Google Business Profile') ?></b>
          <p><?= nu_e($grBadge[2]) ?></p>
        </div>
      </div>

<?php if (!in_array($grStatus, ['approved', 'in_review'], true)): ?>
      <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" class="mk-form">
        <?= nu_csrf_field() ?>
        <input type="hidden" name="do" value="save_google_reviews">
        <input type="hidden" name="back" value="public/contractor_setup.php?tab=reviews">
        <label class="fld"><span class="label">Google Business name *</span><input class="input" name="google_business_name" value="<?= nu_e($pd['google_business_name'] ?? '') ?>" placeholder="Exact business name on Google Maps" required></label>
        <label class="fld"><span class="label">Google Maps / Business link</span><input class="input" type="url" name="google_maps_url" value="<?= nu_e($pd['google_maps_url'] ?? '') ?>" placeholder="https://maps.google.com/?cid=..."></label>
        <p class="hint">You can only link one Google Business per account once verified — choose carefully.</p>
        <button class="btn btn-primary" type="submit"><?= nu_icon('star-fill') ?> <?= $grStatus === 'rejected' ? 'Resubmit for verification' : 'Submit Google Business' ?></button>
      </form>
<?php endif; ?>
    </section>
<?php endif; ?>

    <!-- Submit for Staff Vetting -->
<?php if (in_array($status, ['draft', 'changes_requested', 'rejected'], true)): ?>
    <section class="sv-card mk-sec">
      <h2>Submit for review</h2>
      <p class="mk-sub">Save your services &amp; base address and upload your Government ID and liability insurance first. Mobile mechanics also need a trade licence.</p>
      <?= mk_form('profile_submit', [], '', 'contractor_setup.php?tab=' . $tab) ?>
        <button class="btn btn-primary" type="submit"><?= nu_icon('send') ?> Submit my application for approval</button>
      </form>
    </section>
<?php endif; ?>
<?php nu_workspace_close(); ?>

<?php if ($tab === 'contact'): ?>
<script src="<?= nu_e(nu_asset('public/assets/map-picker.js')) ?>" defer></script>
<script>
(function () {
  var btn = document.getElementById('h-get-code');
  var form = document.getElementById('hubPhoneForm');
  if (!btn || !form) return;
  var status = document.getElementById('h-otp-status');
  var csrf = form.querySelector('input[name="_csrf"]');
  btn.addEventListener('click', function () {
    btn.disabled = true;
    status.textContent = 'Sending code...';
    var fd = new FormData();
    fd.append('_csrf', csrf ? csrf.value : '');
    fd.append('do', 'otp_send');
    fd.append('purpose', 'verify');
    fd.append('phone_code', document.getElementById('h-cc').value);
    fd.append('phone', document.getElementById('h-phone').value.trim());
    fetch('<?= nu_e(nu_url('actions/onboarding.php')) ?>', { method: 'POST', headers: { 'Accept': 'application/json' }, body: fd })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) { status.textContent = d.error || 'Could not send code.'; status.style.color = 'var(--danger)'; btn.disabled = false; return; }
        status.textContent = (d.sandbox && d.sandbox_code) ? ('Beta mode — your code is: ' + d.sandbox_code) : ('Code sent to ' + d.phone);
        status.style.color = 'var(--pine)';
        setTimeout(function () { btn.disabled = false; }, 30000);
      })
      .catch(function () { status.textContent = 'Network error.'; status.style.color = 'var(--danger)'; btn.disabled = false; });
  });
})();
</script>
<?php endif; ?>
<?php include_once("../includes/footer.php"); ?>
