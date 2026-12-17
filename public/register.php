<?php
// Launch gate: public domain shows only the Coming Soon page until launch (includes/gate.php).
require_once __DIR__ . '/../includes/gate.php';
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/onboarding.php';
ob_ensure_users_schema();

$next = mk_safe_next($_GET['next'] ?? '');
$rawMode = (string) ($_GET['mode'] ?? 'email');
$mode = in_array($rawMode, ['email', 'email_otp', 'otp'], true) ? $rawMode : 'email';
$cities = ob_canadian_cities();
$hasDraft = $next !== '' && (strpos($next, 'post_task') !== false || strpos($next, 'mechanic_request') !== false);
$backUrl = 'public/register.php' . ($next !== '' ? '?next=' . rawurlencode($next) : '');

include "../includes/header.php";
?>

<div class="auth">
  <?php nu_auth_aside(
      $hasDraft ? 'Almost there — your request is saved.' : 'Join Nuahn in under a minute.',
      $hasDraft
          ? 'Create your free client account in three quick steps and we’ll take you straight back to send your saved request.'
          : 'Create a free account to post seasonal jobs, compare quotes from vetted local pros, or onboard as a service provider.'
  ); ?>
  <section class="auth__main">
    <div class="auth-card auth-card--wide">
      <?php nu_auth_head('Create your account', 'It’s free. Pick how you’ll use Nuahn.', 'stars', true); ?>

      <!-- Legacy query-param alerts (if redirected from actions/register.php) -->
      <?php if (isset($_GET['error'])): ?>
        <?php if ($_GET['error'] === 'email_taken'): ?>
          <div class="alert alert-danger"><?= nu_icon('x-circle') ?> This email is already registered.</div>
        <?php elseif ($_GET['error'] === 'weak_password' && isset($_SESSION['register_errors'])): ?>
          <div class="alert alert-danger">
            <div><strong>Password requirements not met:</strong>
              <ul class="mb-0">
                <?php foreach ($_SESSION['register_errors'] as $err): ?>
                  <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
          <?php unset($_SESSION['register_errors']); ?>
        <?php elseif ($_GET['error'] === 'nomatch'): ?>
          <div class="alert alert-danger"><?= nu_icon('x-circle') ?> Passwords do not match.</div>
        <?php endif; ?>
      <?php endif; ?>

      <!-- Role switcher: 3-step Client Signup Wizard vs 3-step Provider Onboarding Wizard (Step 1 only) -->
      <fieldset class="field ob-fieldset" id="roleSwitcherField">
        <legend class="label">I want to</legend>
        <div class="roles">
          <label class="role-opt"><input type="radio" name="reg_mode" value="client" checked><span><?= nu_lucide('briefcase', 15) ?> Hire help</span></label>
          <label class="role-opt"><input type="radio" name="reg_mode" value="provider"><span><?= nu_lucide('user-check', 15) ?> Work as a provider</span></label>
        </div>
      </fieldset>

      <!-- Provider onboarding callout (shown when "Work as a provider" is selected) -->
      <div id="providerCallout" class="sv-card" hidden style="margin-bottom:var(--s5)">
        <h2 class="sv-card__h"><?= nu_lucide('shield-check', 18) ?> Provider 3-step onboarding</h2>
        <p class="mk-sub">Providers verify their phone, choose their trades &amp; service city, add a profile photo, optionally link Google reviews, and upload ID/insurance for approval.</p>
        <a class="nu-cta-pill nu-auth-submit" href="<?= nu_e(nu_url('public/provider_onboarding.php')) ?>"><span>Start provider onboarding</span><span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span></a>
      </div>

      <!-- 3-Step Client Signup Wizard -->
      <div id="clientWizardWrap">
        <ol class="ob-stepper" id="clientStepper" aria-label="Client signup steps">
          <li class="is-active" data-s="1" aria-current="step">
            <span class="ob-stepper__dot">1</span>
            <span class="ob-stepper__lbl">Account</span>
          </li>
          <li data-s="2">
            <span class="ob-stepper__dot">2</span>
            <span class="ob-stepper__lbl">Your Area</span>
          </li>
          <li data-s="3">
            <span class="ob-stepper__dot">3</span>
            <span class="ob-stepper__lbl">Verify &amp; Go</span>
          </li>
        </ol>

        <form action="<?= nu_e(nu_url('actions/onboarding.php')) ?>" method="POST" class="auth-form" id="clientRegisterForm" novalidate>
          <?= nu_csrf_field() ?>
          <?= ob_bot_guard_fields() ?>
          <?= nu_recaptcha_field('register_client') ?>
          <input type="hidden" name="do" value="client_signup">
          <input type="hidden" name="signup_mode" id="c-signup-mode" value="<?= nu_e($mode) ?>">
          <input type="hidden" name="skip_phone" id="c-skip-phone" value="0">
          <input type="hidden" name="back" value="<?= nu_e($backUrl) ?>">

          <p class="ob-step-err" id="cStepErr" role="alert" aria-live="polite"></p>

          <!-- STEP 1: Account Method -->
          <div class="ob-step-pane" data-pane="1">
            <div class="ob-mode-tabs" role="tablist" aria-label="Sign-up method">
              <button type="button" class="ob-mode-tab<?= $mode === 'email' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $mode === 'email' ? 'true' : 'false' ?>" data-cmode="email"><?= nu_lucide('lock', 14) ?> <span>Password</span></button>
              <button type="button" class="ob-mode-tab<?= $mode === 'email_otp' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $mode === 'email_otp' ? 'true' : 'false' ?>" data-cmode="email_otp"><?= nu_lucide('mail', 14) ?> <span>Email code</span></button>
              <button type="button" class="ob-mode-tab<?= $mode === 'otp' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $mode === 'otp' ? 'true' : 'false' ?>" data-cmode="otp"><?= nu_lucide('smartphone', 14) ?> <span>Text code</span></button>
            </div>

            <div class="ob-grid-2">
              <label class="field" for="c-name">
                <span class="label">Full name *</span>
                <span class="input-icon"><?= nu_lucide('user', 16) ?><input type="text" class="input" id="c-name" name="name" placeholder="Jane Doe" autocomplete="name" required></span>
              </label>

              <label class="field" for="c-email" id="cEmailAddrWrap"<?= $mode === 'email' ? '' : ' hidden' ?>>
                <span class="label">Email address *</span>
                <span class="input-icon"><?= nu_lucide('mail', 16) ?><input type="email" class="input" id="c-email" name="email" placeholder="you@example.com" autocomplete="email"></span>
              </label>

              <label class="field" for="c-email-otp-in" id="cEmailOtpAddrWrap"<?= $mode === 'email_otp' ? '' : ' hidden' ?>>
                <span class="label">Email address *</span>
                <span class="input-icon"><?= nu_lucide('mail', 16) ?><input type="email" class="input" id="c-email-otp-in" placeholder="you@example.com" autocomplete="email"></span>
              </label>

              <label class="field" for="c-email-opt" id="cEmailOptWrap"<?= $mode === 'otp' ? '' : ' hidden' ?>>
                <span class="label">Email <small class="ob-sub-inline">(optional)</small></span>
                <span class="input-icon"><?= nu_lucide('mail', 16) ?><input type="email" class="input" id="c-email-opt" placeholder="you@example.com" autocomplete="email"></span>
              </label>
            </div>

            <!-- Email OTP passwordless mode hint -->
            <div id="cEmailOtpFields"<?= $mode === 'email_otp' ? '' : ' hidden' ?>>
              <p class="hint" style="margin-bottom:8px">We’ll send a 6-digit email verification code on Step 3 — no password needed.</p>
            </div>

            <!-- Email & Password mode fields -->
            <div id="cEmailFields"<?= $mode === 'email' ? '' : ' hidden' ?>>
              <div class="ob-grid-2">
                <?php nu_password_field('password', 'password', 'Password *', 'new-password', 'aria-describedby="pw-reqs"'); ?>
                <?php nu_password_field('confirm_password', 'confirm_password', 'Confirm password *', 'new-password'); ?>
              </div>
              <div class="field" style="margin-top:-2px">
                <div class="meter" aria-hidden="true"><span id="password-strength"></span></div>
                <ul class="reqs" id="pw-reqs">
                  <li id="req-length">8+ characters</li>
                  <li id="req-upper">Uppercase</li>
                  <li id="req-lower">Lowercase</li>
                  <li id="req-number">Number</li>
                  <li id="req-symbol">Symbol</li>
                </ul>
                <p id="matchMessage" class="hint"></p>
              </div>
            </div>

            <!-- SMS OTP mode fields -->
            <div id="cOtpFields"<?= $mode === 'otp' ? '' : ' hidden' ?>>
              <div class="field">
                <span class="label">Mobile phone number *</span>
                <div class="ob-phone-row">
                  <select class="input ob-cc" name="phone_code" id="c-cc-otp" aria-label="Country code" data-native-select="1">
                    <option value="+1" selected>+1</option>
                  </select>
                  <input type="tel" class="input" id="c-phone-otp" placeholder="780 555 1234" maxlength="16" autocomplete="tel-national">
                </div>
                <p class="hint">We’ll text you a 6-digit verification code on Step 3 — no password needed.</p>
              </div>
            </div>

            <label class="mk-check ob-terms">
              <input type="checkbox" name="agree_terms" id="c-terms" value="1" required>
              <span>I agree to Nuahn’s Terms &amp; Conditions and Privacy Policy.</span>
            </label>

            <div class="ob-step-nav">
              <button type="button" class="nu-cta-pill nu-auth-submit" data-next="2"><span>Continue</span><span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span></button>
            </div>
          </div>

          <!-- STEP 2: Service Area & Optional Phone -->
          <div class="ob-step-pane" data-pane="2" hidden>
            <p class="mk-sub" style="margin-bottom:var(--s4)">Tell us where you usually need help so we can pre-fill your tasks and match nearby local pros. Both fields are optional.</p>

            <div class="ob-grid-2">
              <label class="field" for="c-city">
                <span class="label">City <small class="ob-sub-inline">(optional)</small></span>
                <span class="input-icon"><?= nu_icon('geo-alt') ?><input type="text" class="input" id="c-city" name="city" list="nu-ca-cities" placeholder="e.g. Edmonton, AB" autocomplete="address-level2"></span>
                <datalist id="nu-ca-cities">
<?php foreach ($cities as $c): ?>
                  <option value="<?= nu_e($c) ?>">
<?php endforeach; ?>
                </datalist>
              </label>

              <label class="field" for="c-postal">
                <span class="label">Postal code <small class="ob-sub-inline">(optional)</small></span>
                <input type="text" class="input" id="c-postal" name="postal_code" placeholder="T5J 0N3" maxlength="7" autocomplete="postal-code" style="text-transform:uppercase">
              </label>
            </div>

            <div class="field" id="cOptPhoneWrap"<?= $mode === 'otp' ? ' hidden' : '' ?>>
              <span class="label">Mobile phone <small class="ob-sub-inline">(optional — for SMS offer alerts)</small></span>
              <div class="ob-phone-row">
                <select class="input ob-cc" id="c-cc-email" aria-label="Country code" data-native-select="1">
                  <option value="+1" selected>+1</option>
                </select>
                <input type="tel" class="input" id="c-phone-email" placeholder="780 555 1234" maxlength="16" autocomplete="tel-national">
              </div>
              <p class="hint">Phone verification is optional for clients. You can verify now or skip and verify later in Profile Settings.</p>
            </div>

            <!-- Canonical hidden phone input synced before submit -->
            <input type="hidden" name="phone" id="c-phone-canonical" value="">

            <div class="ob-step-nav">
              <button type="button" class="btn btn-outline btn-lg" data-prev="1">Back</button>
              <button type="button" class="nu-cta-pill nu-auth-submit" style="flex:1;margin-top:0" data-next="3"><span>Continue</span><span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span></button>
            </div>
          </div>

          <!-- STEP 3: Email OTP / Optional Phone Verification / SMS OTP & Finish -->
          <div class="ob-step-pane" data-pane="3" hidden>
            <!-- Shown when Email OTP signup mode is selected -->
            <div id="cVerifyEmailOtpBox" hidden>
              <div class="mk-note" style="margin-bottom:var(--s4)">
                <?= nu_icon('envelope-check') ?>
                <div>
                  <strong>Verify your email to create your account</strong>
                  <p class="mb-0" id="cVerifyEmailSub" style="font-size:.84rem;margin-top:2px"></p>
                </div>
              </div>
              <div class="field">
                <span class="label">6-digit email verification code</span>
                <div class="ob-otp-row">
                  <input type="text" class="input" id="c-eotp" name="email_otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="Enter 6-digit code">
                  <button type="button" class="btn btn-outline" id="c-get-ecode">Send code</button>
                </div>
                <p class="hint" id="c-eotp-status" aria-live="polite" style="min-height:1.3em;margin-top:6px"></p>
              </div>
            </div>

            <!-- Shown when phone verification is active -->
            <div id="cVerifyPhoneBox">
              <div class="mk-note" style="margin-bottom:var(--s4)">
                <?= nu_icon('shield-check') ?>
                <div>
                  <strong id="cVerifyHeading">Verify your phone number</strong>
                  <p class="mb-0" id="cVerifySub" style="font-size:.84rem;margin-top:2px"></p>
                </div>
              </div>

              <div class="field">
                <span class="label">6-digit text verification code</span>
                <div class="ob-otp-row">
                  <input type="text" class="input" id="c-otp" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="Enter 6-digit code">
                  <button type="button" class="btn btn-outline" id="c-get-code">Send code</button>
                </div>
                <p class="hint" id="c-otp-status" aria-live="polite" style="min-height:1.3em;margin-top:6px"></p>
              </div>
            </div>

            <!-- Shown when email signup has no phone entered -->
            <div id="cNoPhoneBox" hidden>
              <ul class="ob-rules">
                <li><?= nu_icon('check-circle-fill') ?><span><b>Instant access:</b> You’ll be signed in right away—no second login screen.</span></li>
                <li><?= nu_icon('envelope') ?><span><b>Email verification:</b> We’ll send a quick confirmation link to <strong id="cSummaryEmail"></strong>.</span></li>
                <li><?= nu_icon('phone') ?><span><b>Phone optional:</b> Add and verify a mobile number anytime from Profile Settings.</span></li>
              </ul>
            </div>

            <div class="ob-step-nav">
              <button type="button" class="btn btn-outline btn-lg" data-prev="2">Back</button>
              <button type="submit" class="nu-cta-pill nu-auth-submit" style="flex:1;margin-top:0" id="cSubmitBtn"><span><?= $hasDraft ? 'Create account & return to task' : 'Create client account' ?></span><span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span></button>
            </div>

            <button type="button" class="btn btn-ghost btn-sm btn-block mt-2" id="cSkipPhoneBtn" hidden>Skip phone verification &amp; finish for now</button>
          </div>
        </form>
      </div>

      <div class="nu-auth-foot">
        <p class="auth-alt">Already have an account? <a href="login.php<?= $next !== '' ? '?next=' . rawurlencode($next) : '' ?>">Sign in</a><span id="regProviderFootLink"> &middot; <a href="provider_onboarding.php">Become a provider</a></span></p>
        <div class="nu-rc-note"><?= nu_lucide('shield-check', 13) ?> <span>Protected by Google reCAPTCHA v3</span></div>
      </div>
    </div>
  </section>
</div>

<script>
(function () {
  var form      = document.getElementById('clientRegisterForm');
  var wrap      = document.getElementById('clientWizardWrap');
  var pBox      = document.getElementById('providerCallout');
  var modeInput = document.getElementById('c-signup-mode');
  var skipInput = document.getElementById('c-skip-phone');
  var errEl     = document.getElementById('cStepErr');
  var panes     = Array.from(form.querySelectorAll('.ob-step-pane'));
  var dots      = Array.from(document.querySelectorAll('#clientStepper li'));
  var modeTabs  = Array.from(form.querySelectorAll('[data-cmode]'));

  var emailFields       = document.getElementById('cEmailFields');
  var emailOtpFields    = document.getElementById('cEmailOtpFields');
  var otpFields         = document.getElementById('cOtpFields');
  var emailAddrWrap     = document.getElementById('cEmailAddrWrap');
  var emailOtpAddrWrap  = document.getElementById('cEmailOtpAddrWrap');
  var emailOptWrap      = document.getElementById('cEmailOptWrap');
  var optPhoneWrap      = document.getElementById('cOptPhoneWrap');

  var nameIn     = document.getElementById('c-name');
  var emailIn    = document.getElementById('c-email');
  var emailOtpIn = document.getElementById('c-email-otp-in');
  var emailOptIn = document.getElementById('c-email-opt');
  var pw         = document.getElementById('password');
  var cf         = document.getElementById('confirm_password');
  var bar        = document.getElementById('password-strength');
  var msg        = document.getElementById('matchMessage');
  var termsIn    = document.getElementById('c-terms');
  var phoneOtpIn = document.getElementById('c-phone-otp');
  var phoneEmIn  = document.getElementById('c-phone-email');
  var phoneCanon = document.getElementById('c-phone-canonical');
  var postalIn   = document.getElementById('c-postal');

  var verifyEmailBox = document.getElementById('cVerifyEmailOtpBox');
  var verifyEmailSub = document.getElementById('cVerifyEmailSub');
  var eotpIn     = document.getElementById('c-eotp');
  var eotpBtn    = document.getElementById('c-get-ecode');
  var eotpStatus = document.getElementById('c-eotp-status');
  var verifyBox  = document.getElementById('cVerifyPhoneBox');
  var noPhoneBox = document.getElementById('cNoPhoneBox');
  var verifyHead = document.getElementById('cVerifyHeading');
  var verifySub  = document.getElementById('cVerifySub');
  var sumEmail   = document.getElementById('cSummaryEmail');
  var otpIn      = document.getElementById('c-otp');
  var otpBtn     = document.getElementById('c-get-code');
  var otpStatus  = document.getElementById('c-otp-status');
  var skipBtn    = document.getElementById('cSkipPhoneBtn');
  var submitBtn  = document.getElementById('cSubmitBtn');
  var currentStep = 1;

  // Role toggle (Hire help vs Work as a provider)
  document.querySelectorAll('input[name="reg_mode"]').forEach(function (r) {
    r.addEventListener('change', function () {
      var isProv = r.value === 'provider' && r.checked;
      wrap.hidden = isProv;
      pBox.hidden = !isProv;
    });
  });

  // Signup mode toggle (Email & Password vs Email OTP vs SMS OTP)
  function setMode(m) {
    modeInput.value = m;
    var isEmailPw  = m === 'email';
    var isEmailOtp = m === 'email_otp';
    var isSmsOtp   = m === 'otp';
    emailFields.hidden       = !isEmailPw;
    emailAddrWrap.hidden     = !isEmailPw;
    emailOtpFields.hidden    = !isEmailOtp;
    emailOtpAddrWrap.hidden  = !isEmailOtp;
    otpFields.hidden         = !isSmsOtp;
    emailOptWrap.hidden      = !isSmsOtp;
    optPhoneWrap.hidden      = isSmsOtp;
    emailIn.name    = isEmailPw ? 'email' : '';
    emailOtpIn.name = isEmailOtp ? 'email' : '';
    emailOptIn.name = isSmsOtp ? 'email' : '';
    modeTabs.forEach(function (t) {
      var on = t.dataset.cmode === m;
      t.classList.toggle('is-active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    showErr('');
    window.scrollTo(0, 0);
  }
  modeTabs.forEach(function (t) {
    t.addEventListener('click', function () { setMode(t.dataset.cmode); });
  });
  setMode(modeInput.value);

  // Password strength meter & match check
  var rules = [
    ['req-length', function (v) { return v.length >= 8; }],
    ['req-upper',  function (v) { return /[A-Z]/.test(v); }],
    ['req-lower',  function (v) { return /[a-z]/.test(v); }],
    ['req-number', function (v) { return /[0-9]/.test(v); }],
    ['req-symbol', function (v) { return /[^A-Za-z0-9]/.test(v); }]
  ];
  function strength() {
    var v = pw.value, s = 0;
    rules.forEach(function (r) {
      var ok = r[1](v);
      if (ok) s++;
      document.getElementById(r[0]).classList.toggle('ok', ok);
    });
    bar.style.width = (s * 20) + '%';
    bar.style.background = s <= 2 ? 'var(--danger)' : (s <= 4 ? 'var(--warning)' : 'var(--success)');
    return s;
  }
  function match() {
    if (!cf.value) { msg.textContent = ''; return false; }
    var ok = cf.value === pw.value;
    msg.textContent = ok ? '✓ Passwords match' : 'Passwords do not match';
    msg.style.color = ok ? 'var(--success)' : 'var(--danger)';
    return ok;
  }
  pw.addEventListener('input', function () { strength(); match(); });
  cf.addEventListener('input', match);

  function showErr(text) { errEl.textContent = text || ''; }
  function digitsOf(v) {
    var d = String(v || '').replace(/\D+/g, '');
    if (d.length === 11 && d[0] === '1') d = d.slice(1);
    return d;
  }
  function activePhone() {
    return modeInput.value === 'otp' ? phoneOtpIn.value.trim() : phoneEmIn.value.trim();
  }

  function validateStep(step) {
    showErr('');
    if (step === 1) {
      if (nameIn.value.trim().length < 2) { showErr('Enter your full name to continue.'); nameIn.focus(); return false; }
      if (modeInput.value === 'email') {
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailIn.value.trim())) { showErr('Enter a valid email address.'); emailIn.focus(); return false; }
        if (strength() < 5) { showErr('Make sure your password meets all 5 requirements.'); pw.focus(); return false; }
        if (pw.value !== cf.value) { showErr('Passwords do not match.'); cf.focus(); return false; }
      } else if (modeInput.value === 'email_otp') {
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailOtpIn.value.trim())) { showErr('Enter a valid email address.'); emailOtpIn.focus(); return false; }
      } else {
        if (digitsOf(phoneOtpIn.value).length !== 10) { showErr('Enter a valid 10-digit Canadian/US mobile phone number.'); phoneOtpIn.focus(); return false; }
        var oe = emailOptIn.value.trim();
        if (oe && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(oe)) { showErr('Enter a valid email address, or leave it blank.'); emailOptIn.focus(); return false; }
      }
      if (!termsIn.checked) { showErr('Please agree to the Terms & Conditions and Privacy Policy.'); termsIn.focus(); return false; }
      return true;
    }
    if (step === 2) {
      var pc = postalIn.value.replace(/\s+/g, '').toUpperCase();
      if (pc && !/^[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z]\d[ABCEGHJ-NPRSTV-Z]\d$/.test(pc)) {
        showErr('Enter a valid 6-character Canadian postal code (e.g. T5J 0N3), or leave it blank.');
        postalIn.focus();
        return false;
      }
      if (pc) postalIn.value = pc.slice(0, 3) + ' ' + pc.slice(3, 6);
      if (modeInput.value !== 'otp') {
        var ph = phoneEmIn.value.trim();
        if (ph && digitsOf(ph).length !== 10) {
          showErr('Enter a valid 10-digit mobile number, or leave it blank.');
          phoneEmIn.focus();
          return false;
        }
      }
      return true;
    }
    return true;
  }

  function prepareStep3() {
    var isSmsOtp   = modeInput.value === 'otp';
    var isEmailOtp = modeInput.value === 'email_otp';
    var ph = activePhone();
    phoneCanon.value = ph;
    skipInput.value = '0';

    if (isEmailOtp) {
      verifyEmailBox.hidden = false;
      verifyBox.hidden      = true;
      noPhoneBox.hidden     = true;
      skipBtn.hidden        = true;
      verifyEmailSub.textContent = 'Tap Get Code to receive a customized 6-digit verification email at ' + emailOtpIn.value.trim() + '.';
      submitBtn.innerHTML = '<span>Verify email &amp; create account</span><span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span>';
    } else if (isSmsOtp || ph !== '') {
      verifyEmailBox.hidden = true;
      verifyBox.hidden      = false;
      noPhoneBox.hidden     = true;
      verifyHead.textContent = isSmsOtp ? 'Verify your phone to create your account' : 'Verify your phone number (optional)';
      verifySub.textContent  = isSmsOtp
        ? 'Tap Get Code to receive a 6-digit SMS code at +1 ' + ph + '.'
        : 'Tap Get Code to confirm +1 ' + ph + ' now, or skip and verify later in Profile Settings.';
      skipBtn.hidden = isSmsOtp;
      submitBtn.innerHTML = '<span>' + (isSmsOtp ? 'Verify &amp; create account' : 'Verify &amp; finish') + '</span><span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span>';
    } else {
      verifyEmailBox.hidden = true;
      verifyBox.hidden      = true;
      noPhoneBox.hidden     = false;
      skipBtn.hidden        = true;
      sumEmail.textContent = emailIn.value.trim();
      submitBtn.innerHTML = '<span><?= $hasDraft ? 'Create account &amp; return to task' : 'Create client account' ?></span><span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span>';
    }
  }

  var roleSwitcher = document.getElementById('roleSwitcherField');
  var provFootLink = document.getElementById('regProviderFootLink');
  var headSub      = document.querySelector('.auth-card__head p');
  var headSubOrig  = headSub ? headSub.textContent : '';

  function goTo(step) {
    currentStep = step;
    if (step === 3) prepareStep3();
    if (roleSwitcher) roleSwitcher.hidden = (step !== 1);
    if (provFootLink) provFootLink.hidden = (step !== 1);
    if (headSub) {
      if (step === 1) headSub.textContent = headSubOrig;
      else if (step === 2) headSub.textContent = 'Client account · Tell us where you usually need help.';
      else headSub.textContent = 'Client account · Review and finish creating your account.';
    }
    panes.forEach(function (p) { p.hidden = Number(p.dataset.pane) !== step; });
    dots.forEach(function (d) {
      var n = Number(d.dataset.s);
      d.classList.toggle('is-active', n === step);
      d.classList.toggle('is-done', n < step);
      if (n === step) d.setAttribute('aria-current', 'step'); else d.removeAttribute('aria-current');
    });
    showErr('');
    window.scrollTo(0, 0);
  }

  form.querySelectorAll('[data-next]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = Number(btn.dataset.next);
      if (validateStep(currentStep)) goTo(target);
    });
  });
  form.querySelectorAll('[data-prev]').forEach(function (btn) {
    btn.addEventListener('click', function () { goTo(Number(btn.dataset.prev)); });
  });

  // AJAX Email OTP sender
  if (eotpBtn) {
    eotpBtn.addEventListener('click', function () {
      var em = emailOtpIn.value.trim();
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) { showErr('Enter a valid email address first.'); return; }
      eotpBtn.disabled = true;
      eotpStatus.style.color = 'var(--muted)';
      eotpStatus.textContent = 'Sending 6-digit code to ' + em + '…';
      var csrfEl = form.querySelector('input[name="_csrf"]');
      var fd = new FormData();
      fd.append('_csrf', csrfEl ? csrfEl.value : '');
      fd.append('do', 'email_otp_send');
      fd.append('purpose', 'signup');
      fd.append('email', em);
      fd.append('name', nameIn.value.trim());
      fetch(form.action, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res.ok) throw new Error(res.error || 'Could not send email code.');
          eotpStatus.style.color = 'var(--success)';
          eotpStatus.textContent = res.sandbox
            ? 'Domain verification pending in Resend — use code: ' + res.sandbox_code
            : '6-digit code sent to ' + res.email + '! Check your inbox.';
          if (res.sandbox && res.sandbox_code && !eotpIn.value) eotpIn.value = res.sandbox_code;
          eotpIn.focus();
          var wait = 30;
          var t = setInterval(function () {
            wait--;
            eotpBtn.textContent = wait > 0 ? 'Resend (' + wait + 's)' : 'Get Code';
            if (wait <= 0) { clearInterval(t); eotpBtn.disabled = false; }
          }, 1000);
        })
        .catch(function (err) {
          eotpStatus.style.color = 'var(--danger)';
          eotpStatus.textContent = err.message;
          eotpBtn.disabled = false;
        });
    });
  }

  // AJAX SMS OTP sender
  otpBtn.addEventListener('click', function () {
    var ph = activePhone();
    if (digitsOf(ph).length !== 10) { showErr('Enter a valid 10-digit phone number first.'); return; }
    otpBtn.disabled = true;
    otpStatus.style.color = 'var(--muted)';
    otpStatus.textContent = 'Sending verification code…';
    var csrfEl = form.querySelector('input[name="_csrf"]');
    var fd = new FormData();
    fd.append('_csrf', csrfEl ? csrfEl.value : '');
    fd.append('do', 'otp_send');
    fd.append('purpose', 'signup');
    fd.append('phone_code', '+1');
    fd.append('phone', ph);
    fetch(form.action, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) throw new Error(res.error || 'Could not send code.');
        otpStatus.style.color = 'var(--success)';
        otpStatus.textContent = res.sandbox
          ? 'Beta sandbox code: ' + res.sandbox_code + ' (live SMS activates once Twilio is configured).'
          : 'Verification code sent to ' + res.phone + '.';
        if (res.sandbox && res.sandbox_code && !otpIn.value) otpIn.value = res.sandbox_code;
        var wait = 30;
        var t = setInterval(function () {
          wait--;
          otpBtn.textContent = wait > 0 ? 'Resend (' + wait + 's)' : 'Get Code';
          if (wait <= 0) { clearInterval(t); otpBtn.disabled = false; }
        }, 1000);
      })
      .catch(function (err) {
        otpStatus.style.color = 'var(--danger)';
        otpStatus.textContent = err.message;
        otpBtn.disabled = false;
      });
  });

  // Skip optional phone verification on Email signup
  skipBtn.addEventListener('click', function () {
    phoneCanon.value = activePhone();
    skipInput.value = '1';
    otpIn.value = '';
    if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
  });

  // Final submit validation
  form.addEventListener('submit', function (e) {
    phoneCanon.value = activePhone();
    var isOtp = modeInput.value === 'otp';
    var isEmailOtp = modeInput.value === 'email_otp';
    if (isEmailOtp && !/^\d{6}$/.test(eotpIn.value.trim())) {
      e.preventDefault();
      showErr('Click Get Code and enter the 6-digit email verification code to continue.');
      eotpIn.focus();
      return;
    }
    if (isOtp && !/^\d{6}$/.test(otpIn.value.trim())) {
      e.preventDefault();
      showErr('Click Get Code and enter the 6-digit SMS verification code to continue.');
      otpIn.focus();
      return;
    }
    if (!isOtp && phoneCanon.value !== '' && skipInput.value !== '1' && otpIn.value.trim() !== '' && !/^\d{6}$/.test(otpIn.value.trim())) {
      e.preventDefault();
      showErr('Enter the 6-digit code, or click "Skip phone verification & finish for now".');
      otpIn.focus();
    }
  });
})();
</script>

<?php include "../includes/footer.php"; ?>
