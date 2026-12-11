<?php
// public/login.php
require_once("../config/init.php");
require_once __DIR__ . '/../includes/marketplace/core.php';

// If already logged in, redirect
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
  <?php nu_auth_aside('Welcome back to Nuahn.', 'Sign in to post jobs, track applications and find seasonal work near you.'); ?>
  <section class="auth__main">
    <div class="auth-card">
      <?php nu_auth_head('Sign in', 'Use your password, or get a quick 6-digit code by email or text.', 'person-circle'); ?>

      <!-- Flash Messages -->
      <?php if (isset($_GET['success'])): ?>
        <?php if ($_GET['success'] === 'registered'): ?>
          <div class="alert alert-success"><?= nu_icon('check-circle-fill') ?> Registration successful! Please log in.</div>
        <?php elseif ($_GET['success'] === 'reset'): ?>
          <div class="alert alert-success"><?= nu_icon('check-circle-fill') ?> Password updated! Sign in with your new password.</div>
        <?php elseif ($_GET['success'] === 'loggedout' || $_GET['success'] === 'logged_out'): ?>
          <div class="alert alert-info"><?= nu_icon('check-circle-fill') ?> You’ve been logged out successfully.</div>
        <?php endif; ?>
      <?php endif; ?>

      <?php if (isset($_GET['error']) && empty($nuFlashes)): ?>
        <?php if ($_GET['error'] === 'invalid'): ?>
          <div class="alert alert-danger"><?= nu_icon('x-circle') ?> Invalid email or password.</div>
        <?php elseif ($_GET['error'] === 'unauthorized'): ?>
          <div class="alert alert-warning"><?= nu_icon('lock') ?> You must log in to access that page.</div>
        <?php elseif ($_GET['error'] === 'suspended'): ?>
          <div class="alert alert-danger"><?= nu_icon('x-circle') ?> Your account has been suspended. Contact support.</div>
        <?php endif; ?>
      <?php endif; ?>

      <!-- Sign-in method tabs (single clean row, plain everyday language) -->
      <div class="ob-mode-tabs" role="tablist" aria-label="Sign-in method">
        <a href="login.php<?= $next !== '' ? '?next=' . rawurlencode($next) : '' ?>" class="ob-mode-tab<?= $mode === 'password' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $mode === 'password' ? 'true' : 'false' ?>"><?= nu_icon('lock') ?> Password</a>
        <a href="login.php?mode=otp<?= $next !== '' ? '&next=' . rawurlencode($next) : '' ?>" class="ob-mode-tab<?= $mode === 'otp' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $mode === 'otp' ? 'true' : 'false' ?>"><?= nu_icon('envelope') ?> Email code</a>
        <a href="login.php?mode=sms_otp<?= $next !== '' ? '&next=' . rawurlencode($next) : '' ?>" class="ob-mode-tab<?= $mode === 'sms_otp' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $mode === 'sms_otp' ? 'true' : 'false' ?>"><?= nu_icon('phone') ?> Text code</a>
      </div>

<?php if ($mode === 'otp'): ?>
      <!-- Passwordless Email Code Login -->
      <form method="POST" action="../actions/onboarding.php" class="auth-form" id="emailOtpLoginForm">
        <?= nu_csrf_field() ?>
        <?= nu_recaptcha_field('login_otp') ?>
        <input type="hidden" name="do" value="email_otp_login">
        <input type="hidden" name="back" value="public/login.php?mode=otp<?= $next !== '' ? '&next=' . rawurlencode($next) : '' ?>">
        <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= nu_e($next) ?>"><?php endif; ?>

        <label class="field" for="le-email">
          <span class="label">Email address</span>
          <span class="input-icon"><?= nu_icon('envelope') ?><input type="email" name="email" id="le-email" class="input" placeholder="you@example.com" autocomplete="email" required autofocus></span>
        </label>

        <div class="field">
          <span class="label">6-digit email code</span>
          <div class="ob-otp-row">
            <input type="text" name="otp" id="le-otp" class="input" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="123456" required>
            <button type="button" class="btn btn-outline" id="le-get-code">Send code</button>
          </div>
          <p class="hint" id="le-otp-status" aria-live="polite">Click <b>Send code</b> and enter the 6-digit code from your email.</p>
        </div>

        <button type="submit" class="btn btn-primary btn-lg btn-block">Sign in with email code <?= nu_icon('arrow-right') ?></button>
      </form>
<?php elseif ($mode === 'sms_otp'): ?>
      <!-- Passwordless Text Code Login -->
      <form method="POST" action="../actions/onboarding.php" class="auth-form" id="otpLoginForm">
        <?= nu_csrf_field() ?>
        <?= nu_recaptcha_field('login_otp') ?>
        <input type="hidden" name="do" value="otp_login">
        <input type="hidden" name="back" value="public/login.php?mode=sms_otp<?= $next !== '' ? '&next=' . rawurlencode($next) : '' ?>">
        <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= nu_e($next) ?>"><?php endif; ?>

        <div class="field">
          <span class="label">Mobile phone number</span>
          <div class="ob-phone-row">
            <select class="input ob-cc" name="phone_code" id="l-cc" aria-label="Country code"><option value="+1" selected>+1</option></select>
            <input type="tel" name="phone" id="l-phone" class="input" placeholder="780 555 1234" autocomplete="tel-national" required autofocus>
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

        <button type="submit" class="btn btn-primary btn-lg btn-block">Sign in with text code <?= nu_icon('arrow-right') ?></button>
      </form>
<?php else: ?>
      <!-- Email & Password Login Form (Client & Provider only; Staff uses /admin) -->
      <form method="POST" action="../actions/login_action.php" class="auth-form">
        <?= nu_csrf_field() ?>
        <?= nu_recaptcha_field('login') ?>
        <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= nu_e($next) ?>"><?php endif; ?>
        <fieldset class="field" style="border:0;padding:0;margin:0 0 var(--s5)">
          <legend class="label">I’m signing in as</legend>
          <div class="roles">
            <label class="role-opt"><input type="radio" name="role" value="client" checked required><span><?= nu_icon('briefcase-fill') ?> Client</span></label>
            <label class="role-opt"><input type="radio" name="role" value="provider"><span><?= nu_icon('person-badge') ?> Provider</span></label>
          </div>
        </fieldset>

        <label class="field" for="email"><span class="label">Email address</span>
          <span class="input-icon"><?= nu_icon('envelope') ?><input type="email" name="email" id="email" class="input" placeholder="you@example.com" autocomplete="email" required autofocus></span>
        </label>
        <?php nu_password_field('password', 'password', 'Password', 'current-password', '', nu_url('public/forgot_password.php') . ($next !== '' ? '?next=' . rawurlencode($next) : '')); ?>

        <button type="submit" class="btn btn-primary btn-lg btn-block">Sign in <?= nu_icon('arrow-right') ?></button>
      </form>
<?php endif; ?>

      <p class="auth-alt">
        Don’t have an account?
        <a href="register.php<?= $next !== '' ? '?next=' . rawurlencode($next) : '' ?>">Join as a client</a>
        · <a href="provider_onboarding.php">Become a provider</a>
      </p>
    </div>
  </section>
</div>

<?php if ($mode === 'otp'): ?>
<script>
(function () {
  var btn = document.getElementById('le-get-code');
  var form = document.getElementById('emailOtpLoginForm');
  if (!btn || !form) return;
  var emailIn = document.getElementById('le-email');
  var otpIn = document.getElementById('le-otp');
  var status = document.getElementById('le-otp-status');
  var csrf = form.querySelector('input[name="_csrf"]');
  btn.addEventListener('click', function () {
    var em = emailIn.value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) {
      status.textContent = 'Enter your registered email address first.';
      status.style.color = 'var(--danger)';
      emailIn.focus();
      return;
    }
    btn.disabled = true;
    status.textContent = 'Sending 6-digit code to ' + em + '…';
    status.style.color = 'var(--muted)';
    var fd = new FormData();
    fd.append('_csrf', csrf ? csrf.value : '');
    fd.append('do', 'email_otp_send');
    fd.append('purpose', 'login');
    fd.append('email', em);
    fetch('<?= nu_e(nu_url('actions/onboarding.php')) ?>', { method: 'POST', headers: { 'Accept': 'application/json' }, body: fd })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) { status.textContent = d.error || 'Could not send code.'; status.style.color = 'var(--danger)'; btn.disabled = false; return; }
        status.textContent = (d.sandbox && d.sandbox_code)
          ? ('Domain verification pending in Resend — use code: ' + d.sandbox_code)
          : ('6-digit code sent to ' + d.email + '! Check your inbox.');
        status.style.color = 'var(--success)';
        if (d.sandbox && d.sandbox_code && !otpIn.value) otpIn.value = d.sandbox_code;
        otpIn.focus();
        var wait = 30;
        var t = setInterval(function () {
          wait--;
          btn.textContent = wait > 0 ? 'Resend (' + wait + 's)' : 'Send code';
          if (wait <= 0) { clearInterval(t); btn.disabled = false; }
        }, 1000);
      })
      .catch(function () { status.textContent = 'Network error.'; status.style.color = 'var(--danger)'; btn.disabled = false; });
  });
})();
</script>
<?php elseif ($mode === 'sms_otp'): ?>
<script>
(function () {
  var btn = document.getElementById('l-get-code');
  var form = document.getElementById('otpLoginForm');
  if (!btn || !form) return;
  var status = document.getElementById('l-otp-status');
  var csrf = form.querySelector('input[name="_csrf"]');
  btn.addEventListener('click', function () {
    btn.disabled = true;
    status.textContent = 'Sending code...';
    status.style.color = 'var(--muted)';
    var fd = new FormData();
    fd.append('_csrf', csrf ? csrf.value : '');
    fd.append('do', 'otp_send');
    fd.append('purpose', 'login');
    fd.append('phone_code', document.getElementById('l-cc').value);
    fd.append('phone', document.getElementById('l-phone').value.trim());
    fetch('<?= nu_e(nu_url('actions/onboarding.php')) ?>', { method: 'POST', headers: { 'Accept': 'application/json' }, body: fd })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) { status.textContent = d.error || 'Could not send code.'; status.style.color = 'var(--danger)'; btn.disabled = false; return; }
        status.textContent = (d.sandbox && d.sandbox_code) ? ('Beta mode — your login code is: ' + d.sandbox_code) : ('Verification code sent to ' + d.phone);
        status.style.color = 'var(--success)';
        setTimeout(function () { btn.disabled = false; }, 30000);
      })
      .catch(function () { status.textContent = 'Network error.'; status.style.color = 'var(--danger)'; btn.disabled = false; });
  });
})();
</script>
<?php endif; ?>

<?php include_once("../includes/footer.php"); ?>
