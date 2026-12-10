<?php
// public/reset_password.php — Choose a new password using a valid 30-minute single-use token.
require_once __DIR__ . '/../includes/gate.php';
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/onboarding.php';

$token = trim((string) ($_GET['token'] ?? ($_POST['token'] ?? '')));
$isStaffPortal = (($_GET['portal'] ?? ($_POST['portal'] ?? '')) === 'admin');
$errorMsg = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!mk_csrf_ok()) {
        $errorMsg = 'Your session expired. Please refresh and try again.';
    } else {
        try {
            $rec = ob_password_reset_complete(
                $token,
                (string) ($_POST['password'] ?? ''),
                (string) ($_POST['confirm_password'] ?? '')
            );
            $staffRole = in_array($rec['role'] ?? '', ['manager', 'admin', 'superadmin'], true);
            $dest = ($isStaffPortal || $staffRole)
                ? (nu_url('admin/') . '?success=reset')
                : (nu_url('public/login.php') . '?success=reset');
            header('Location: ' . $dest, true, 303);
            exit;
        } catch (MkError $e) {
            $errorMsg = $e->getMessage();
        } catch (Throwable $e) {
            error_log('reset_password: ' . $e->getMessage());
            $errorMsg = 'Could not update your password right now. Please try again.';
        }
    }
}

$resetRec = ob_password_reset_lookup($token);
$forgotHref = nu_url('public/forgot_password.php') . ($isStaffPortal ? '?portal=admin' : '');
$loginHref  = $isStaffPortal ? nu_url('admin/') : nu_url('public/login.php');

include_once __DIR__ . '/../includes/header.php';
?>

<div class="auth">
  <?php nu_auth_aside(
      'Choose a strong new password.',
      'Once saved, you can sign in right away with your updated password.'
  ); ?>
  <section class="auth__main">
    <div class="auth-card">
      <?php nu_auth_head(
          $resetRec ? 'Set a new password' : 'Reset link expired',
          $resetRec
              ? ('Updating password for ' . $resetRec['email'])
              : 'This password reset link has expired or was already used.',
          'shield-lock-fill',
          $isStaffPortal
      ); ?>

      <?php if ($errorMsg !== ''): ?>
        <div class="alert alert-danger"><?= nu_icon('x-circle') ?> <?= nu_e($errorMsg) ?></div>
      <?php endif; ?>

      <?php if (!$resetRec): ?>
        <div class="alert alert-warning">
          <?= nu_icon('clock') ?>
          <span>For your security, reset links expire after 30 minutes and work only once. Request a fresh link below.</span>
        </div>
        <a class="btn btn-primary btn-lg btn-block" href="<?= nu_e($forgotHref) ?>">Request a new reset link <?= nu_icon('arrow-right') ?></a>
        <p class="auth-alt"><a href="<?= nu_e($loginHref) ?>">Back to sign in</a></p>
      <?php else: ?>
        <form method="POST" action="reset_password.php" class="auth-form" id="resetPwForm">
          <?= nu_csrf_field(false) ?>
          <input type="hidden" name="token" value="<?= nu_e($token) ?>">
          <?php if ($isStaffPortal): ?><input type="hidden" name="portal" value="admin"><?php endif; ?>

          <div class="field">
            <?php nu_password_field('password', 'rp-password', 'New password', 'new-password', 'aria-describedby="rp-reqs" autofocus'); ?>
            <div class="meter" aria-hidden="true" style="margin-top:-10px"><span id="rp-strength"></span></div>
            <ul class="reqs" id="rp-reqs">
              <li id="rp-len">8+ characters</li>
              <li id="rp-up">Uppercase</li>
              <li id="rp-low">Lowercase</li>
              <li id="rp-num">Number</li>
              <li id="rp-sym">Symbol</li>
            </ul>
          </div>

          <?php nu_password_field('confirm_password', 'rp-confirm', 'Confirm new password', 'new-password'); ?>
          <p id="rp-match" class="hint" style="margin-top:-12px;min-height:1.2em"></p>

          <button type="submit" class="btn btn-primary btn-lg btn-block">Save new password <?= nu_icon('arrow-right') ?></button>
        </form>

        <p class="auth-alt"><a href="<?= nu_e($loginHref) ?>">Cancel &amp; return to sign in</a></p>
      <?php endif; ?>
    </div>
  </section>
</div>

<?php if ($resetRec): ?>
<script>
(function () {
  var pw = document.getElementById('rp-password');
  var cf = document.getElementById('rp-confirm');
  var bar = document.getElementById('rp-strength');
  var matchEl = document.getElementById('rp-match');
  if (!pw || !cf) return;

  function check() {
    var v = pw.value;
    var rules = [
      ['rp-len', v.length >= 8],
      ['rp-up',  /[A-Z]/.test(v)],
      ['rp-low', /[a-z]/.test(v)],
      ['rp-num', /[0-9]/.test(v)],
      ['rp-sym', /[\W_]/.test(v)]
    ];
    var score = 0;
    rules.forEach(function (r) {
      var li = document.getElementById(r[0]);
      if (li) li.classList.toggle('ok', r[1]);
      if (r[1]) score++;
    });
    if (bar) {
      bar.style.width = (score * 20) + '%';
      bar.style.background = score <= 2 ? 'var(--danger)' : (score <= 4 ? 'var(--warning)' : 'var(--success)');
    }
    if (!cf.value) {
      matchEl.textContent = '';
    } else if (cf.value === v) {
      matchEl.textContent = 'Passwords match';
      matchEl.style.color = 'var(--success)';
    } else {
      matchEl.textContent = 'Passwords do not match yet';
      matchEl.style.color = 'var(--danger)';
    }
  }
  pw.addEventListener('input', check);
  cf.addEventListener('input', check);
})();
</script>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
