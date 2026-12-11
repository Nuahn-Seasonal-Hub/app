<?php
// public/login.php — Sculpted Modern Split-Frame Sign-In Screen
require_once("../config/init.php");
require_once __DIR__ . '/../includes/marketplace/core.php';

if (isset($_SESSION['user_id'])) {
    redirectByRole($_SESSION['role']);
    exit;
}
$rawMode = (string) ($_GET['mode'] ?? '');
$mode = in_array($rawMode, ['otp', 'sms_otp'], true) ? $rawMode : 'password';
$next = mk_safe_next($_GET['next'] ?? '');
nu_mark_returning_visitor(5);
include_once("../includes/header.php");
?>

<div class="auth">
  <?php nu_auth_aside('Welcome Back to Nuahn.', 'Sign in to manage seasonal bookings, compare quotes from vetted local pros, or accept jobs in your city.'); ?>
  <section class="auth__main">
    <div class="auth-card">
      <?php nu_auth_head('Sign in', 'Use your password, or get a quick 6-digit code by email or text.'); ?>

      <?php if (isset($_GET['success'])): ?>
        <?php if ($_GET['success'] === 'registered'): ?>
          <div class="alert alert-success"><?= nu_lucide('check', 16) ?> Registration successful! Please log in.</div>
        <?php elseif ($_GET['success'] === 'reset'): ?>
          <div class="alert alert-success"><?= nu_lucide('check', 16) ?> Password updated! Sign in with your new password.</div>
        <?php elseif ($_GET['success'] === 'loggedout' || $_GET['success'] === 'logged_out'): ?>
          <div class="alert alert-info"><?= nu_lucide('check', 16) ?> You’ve been logged out successfully.</div>
        <?php endif; ?>
      <?php endif; ?>

      <?php if (isset($_GET['error']) && empty($nuFlashes)): ?>
        <?php if ($_GET['error'] === 'invalid'): ?>
          <div class="alert alert-danger"><?= nu_lucide('alert-triangle', 16) ?> Invalid email or password.</div>
        <?php elseif ($_GET['error'] === 'unauthorized'): ?>
          <div class="alert alert-warning"><?= nu_lucide('lock', 16) ?> You must log in to access that page.</div>
        <?php elseif ($_GET['error'] === 'suspended'): ?>
          <div class="alert alert-danger"><?= nu_lucide('alert-triangle', 16) ?> Your account has been suspended. Contact support.</div>
        <?php endif; ?>
      <?php endif; ?>

      <!-- Instant Pill Mode Switcher -->
      <div class="ob-mode-tabs" role="tablist" aria-label="Sign-in method">
        <button type="button" class="ob-mode-tab<?= $mode === 'password' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $mode === 'password' ? 'true' : 'false' ?>" data-lmode="password"><?= nu_lucide('lock', 14) ?> <span>Password</span></button>
        <button type="button" class="ob-mode-tab<?= $mode === 'otp' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $mode === 'otp' ? 'true' : 'false' ?>" data-lmode="otp"><?= nu_lucide('mail', 14) ?> <span>Email code</span></button>
        <button type="button" class="ob-mode-tab<?= $mode === 'sms_otp' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $mode === 'sms_otp' ? 'true' : 'false' ?>" data-lmode="sms_otp"><?= nu_lucide('smartphone', 14) ?> <span>Text code</span></button>
      </div>

      <!-- PANE 1: Email & Password -->
      <form method="POST" action="../actions/login_action.php" class="auth-form" id="pwLoginForm" data-lpane="password"<?= $mode === 'password' ? '' : ' hidden' ?>>
        <?= nu_csrf_field() ?>
        <?= nu_recaptcha_field('login') ?>
        <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= nu_e($next) ?>"><?php endif; ?>
        <fieldset class="field" style="border:0;padding:0;margin:0 0 16px">
          <legend class="label">I’m signing in as</legend>
          <div class="roles">
            <label class="role-opt"><input type="radio" name="role" value="client" checked required><span><?= nu_lucide('briefcase', 15) ?> Client</span></label>
            <label class="role-opt"><input type="radio" name="role" value="provider"><span><?= nu_lucide('user-check', 15) ?> Provider</span></label>
          </div>
        </fieldset>

        <label class="field" for="email"><span class="label">Email address</span>
          <span class="input-icon"><?= nu_lucide('mail', 16) ?><input type="email" name="email" id="email" class="input" placeholder="you@example.com" autocomplete="email" required<?= $mode === 'password' ? ' autofocus' : '' ?>></span>
        </label>
        <?php nu_password_field('password', 'password', 'Password', 'current-password', '', nu_url('public/forgot_password.php') . ($next !== '' ? '?next=' . rawurlencode($next) : '')); ?>

        <button type="submit" class="nu-cta-pill nu-auth-submit">
          <span>Sign in</span>
          <span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span>
        </button>
      </form>

      <!-- PANE 2: Passwordless Email Code -->
      <form method="POST" action="../actions/onboarding.php" class="auth-form" id="emailOtpLoginForm" data-lpane="otp"<?= $mode === 'otp' ? '' : ' hidden' ?>>
        <?= nu_csrf_field() ?>
        <?= nu_recaptcha_field('login_otp') ?>
        <input type="hidden" name="do" value="email_otp_login">
        <input type="hidden" name="back" value="public/login.php?mode=otp<?= $next !== '' ? '&next=' . rawurlencode($next) : '' ?>">
        <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= nu_e($next) ?>"><?php endif; ?>

        <label class="field" for="le-email">
          <span class="label">Email address</span>
          <span class="input-icon"><?= nu_lucide('mail', 16) ?><input type="email" name="email" id="le-email" class="input" placeholder="you@example.com" autocomplete="email" required<?= $mode === 'otp' ? ' autofocus' : '' ?>></span>
        </label>

        <div class="field">
          <span class="label">6-digit email code</span>
          <div class="ob-otp-row">
            <input type="text" name="otp" id="le-otp" class="input" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="123456" required>
            <button type="button" class="btn btn-outline" id="le-get-code">Send code</button>
          </div>
          <p class="hint" id="le-otp-status" aria-live="polite">Click <b>Send code</b> and enter the 6-digit code from your email.</p>
        </div>

        <button type="submit" class="nu-cta-pill nu-auth-submit">
          <span>Sign in with email code</span>
          <span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span>
        </button>
      </form>

      <!-- PANE 3: Passwordless Text Code -->
      <form method="POST" action="../actions/onboarding.php" class="auth-form" id="otpLoginForm" data-lpane="sms_otp"<?= $mode === 'sms_otp' ? '' : ' hidden' ?>>
        <?= nu_csrf_field() ?>
        <?= nu_recaptcha_field('login_otp') ?>
        <input type="hidden" name="do" value="otp_login">
        <input type="hidden" name="back" value="public/login.php?mode=sms_otp<?= $next !== '' ? '&next=' . rawurlencode($next) : '' ?>">
        <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= nu_e($next) ?>"><?php endif; ?>

        <div class="field">
          <span class="label">Mobile phone number</span>
          <div class="ob-phone-row">
            <select class="input ob-cc" name="phone_code" id="l-cc" aria-label="Country code" data-native-select="1"><option value="+1" selected>+1</option></select>
            <input type="tel" name="phone" id="l-phone" class="input" placeholder="780 555 1234" autocomplete="tel-national" required<?= $mode === 'sms_otp' ? ' autofocus' : '' ?>>
          </div>
        </div>

        <div class="field">
          <span class="label">6-digit text code</span>
          <div class="ob-otp-row">
            <input type="text" name="otp" id="l-otp" class="input" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="123456" required>
            <button type="button" class="btn btn-outline" id="l-get-code">Send code</button>
          </div>
          <p class="hint" id="l-otp-status" aria-live="polite">Click <b>Send code</b> to get a 6-digit text message.</p>
        </div>

        <button type="submit" class="nu-cta-pill nu-auth-submit">
          <span>Sign in with text code</span>
          <span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span>
        </button>
      </form>

      <div class="nu-auth-foot">
        <p class="auth-alt">
          Don’t have an account?
          <a href="register.php<?= $next !== '' ? '?next=' . rawurlencode($next) : '' ?>">Join as a client</a>
          &middot; <a href="provider_onboarding.php">Become a provider</a>
        </p>
        <div class="nu-rc-note"><?= nu_lucide('shield-check', 13) ?> <span>Protected by Google reCAPTCHA v3</span></div>
      </div>
    </div>
  </section>
</div>

<script>
(function () {
  var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-lmode]'));
  var panes = Array.prototype.slice.call(document.querySelectorAll('[data-lpane]'));
  tabs.forEach(function (t) {
    t.addEventListener('click', function () {
      var m = t.getAttribute('data-lmode');
      tabs.forEach(function (x) {
        var on = x === t;
        x.classList.toggle('is-active', on);
        x.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      panes.forEach(function (p) { p.hidden = p.getAttribute('data-lpane') !== m; });
      if (history.replaceState) {
        var u = new URL(location.href);
        if (m === 'password') u.searchParams.delete('mode'); else u.searchParams.set('mode', m);
        history.replaceState(null, '', u.toString());
      }
    });
  });

  /* Email OTP Send */
  var eBtn = document.getElementById('le-get-code');
  var eForm = document.getElementById('emailOtpLoginForm');
  if (eBtn && eForm) {
    var emailIn = document.getElementById('le-email');
    var eOtpIn = document.getElementById('le-otp');
    var eStatus = document.getElementById('le-otp-status');
    var eCsrf = eForm.querySelector('input[name="_csrf"]');
    eBtn.addEventListener('click', function () {
      var em = emailIn.value.trim();
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) {
        eStatus.textContent = 'Enter your registered email address first.';
        eStatus.style.color = 'var(--danger)';
        emailIn.focus();
        return;
      }
      eBtn.disabled = true;
      eStatus.textContent = 'Sending 6-digit code to ' + em + '…';
      eStatus.style.color = 'var(--muted)';
      var fd = new FormData();
      fd.append('_csrf', eCsrf ? eCsrf.value : '');
      fd.append('do', 'email_otp_send');
      fd.append('purpose', 'login');
      fd.append('email', em);
      fetch('<?= nu_e(nu_url('actions/onboarding.php')) ?>', { method: 'POST', headers: { 'Accept': 'application/json' }, body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.ok) { eStatus.textContent = d.error || 'Could not send code.'; eStatus.style.color = 'var(--danger)'; eBtn.disabled = false; return; }
          eStatus.textContent = (d.sandbox && d.sandbox_code)
            ? ('Domain verification pending in Resend — use code: ' + d.sandbox_code)
            : ('6-digit code sent to ' + d.email + '! Check your inbox.');
          eStatus.style.color = 'var(--success)';
          if (d.sandbox && d.sandbox_code && !eOtpIn.value) eOtpIn.value = d.sandbox_code;
          eOtpIn.focus();
          var wait = 30;
          var t = setInterval(function () {
            wait--;
            eBtn.textContent = wait > 0 ? 'Resend (' + wait + 's)' : 'Send code';
            if (wait <= 0) { clearInterval(t); eBtn.disabled = false; }
          }, 1000);
        })
        .catch(function () { eStatus.textContent = 'Network error.'; eStatus.style.color = 'var(--danger)'; eBtn.disabled = false; });
    });
  }

  /* SMS OTP Send */
  var sBtn = document.getElementById('l-get-code');
  var sForm = document.getElementById('otpLoginForm');
  if (sBtn && sForm) {
    var sStatus = document.getElementById('l-otp-status');
    var sCsrf = sForm.querySelector('input[name="_csrf"]');
    sBtn.addEventListener('click', function () {
      sBtn.disabled = true;
      sStatus.textContent = 'Sending code...';
      sStatus.style.color = 'var(--muted)';
      var fd = new FormData();
      fd.append('_csrf', sCsrf ? sCsrf.value : '');
      fd.append('do', 'otp_send');
      fd.append('purpose', 'login');
      fd.append('phone_code', document.getElementById('l-cc').value);
      fd.append('phone', document.getElementById('l-phone').value.trim());
      fetch('<?= nu_e(nu_url('actions/onboarding.php')) ?>', { method: 'POST', headers: { 'Accept': 'application/json' }, body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.ok) { sStatus.textContent = d.error || 'Could not send code.'; sStatus.style.color = 'var(--danger)'; sBtn.disabled = false; return; }
          sStatus.textContent = (d.sandbox && d.sandbox_code) ? ('Beta mode — your login code is: ' + d.sandbox_code) : ('Verification code sent to ' + d.phone);
          sStatus.style.color = 'var(--success)';
          setTimeout(function () { sBtn.disabled = false; }, 30000);
        })
        .catch(function () { sStatus.textContent = 'Network error.'; sStatus.style.color = 'var(--danger)'; sBtn.disabled = false; });
    });
  }
})();
</script>

<?php include_once("../includes/footer.php"); ?>
