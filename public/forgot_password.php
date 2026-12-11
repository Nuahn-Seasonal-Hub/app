<?php
// public/forgot_password.php — Request a 30-minute single-use password reset link.
require_once __DIR__ . '/../includes/gate.php';
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/onboarding.php';

$isStaffPortal = (($_GET['portal'] ?? ($_POST['portal'] ?? '')) === 'admin');
$next = mk_safe_next($_GET['next'] ?? ($_POST['next'] ?? ''));
$backHref = $isStaffPortal
    ? nu_url('admin/')
    : (nu_url('public/login.php') . ($next !== '' ? '?next=' . rawurlencode($next) : ''));

$sentDone = false;
$previewUrl = null;
$errorMsg = '';
$submittedEmail = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!mk_csrf_ok()) {
        $errorMsg = 'Your session expired. Please refresh and try again.';
    } else {
        $submittedEmail = trim((string) ($_POST['email'] ?? ''));
        try {
            ob_bot_guard_verify(1);
            nu_recaptcha_require('forgot_password');
            if (!ob_rate_limit_check('pwreset_ip_1h:' . ob_client_ip(), 5, 3600)) {
                throw new MkError('Too many password reset requests from this network. Please try again later.');
            }
            $res = ob_password_reset_request($submittedEmail, $isStaffPortal);
            $sentDone = true;
            $previewUrl = $res['preview_url'] ?? null;
        } catch (MkError $e) {
            $errorMsg = $e->getMessage();
        } catch (Throwable $e) {
            error_log('forgot_password: ' . $e->getMessage());
            $errorMsg = 'Could not process your request right now. Please try again.';
        }
    }
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="auth">
  <?php nu_auth_aside(
      'Reset your password safely.',
      'Enter the email address on your account and we’ll send a secure single-use link to choose a new password.'
  ); ?>
  <section class="auth__main">
    <div class="auth-card">
      <?php nu_auth_head(
          'Forgot your password?',
          $sentDone
              ? 'Check your email for a link to choose a new password.'
              : 'Enter your account email and we’ll send a secure reset link.',
          'key',
          $isStaffPortal
      ); ?>

      <?php if ($errorMsg !== ''): ?>
        <div class="alert alert-danger"><?= nu_icon('x-circle') ?> <?= nu_e($errorMsg) ?></div>
      <?php endif; ?>

      <?php if ($sentDone): ?>
        <div class="alert alert-success">
          <?= nu_icon('check-circle-fill') ?>
          <span>If an account exists for <b><?= nu_e($submittedEmail) ?></b>, we’ve sent a password reset link that stays active for 30 minutes.</span>
        </div>

        <?php if ($previewUrl): ?>
          <div class="sv-card" style="margin-bottom:var(--s4);background:var(--blue-50);border-color:var(--blue-200)">
            <p style="margin:0 0 10px;font-size:.86rem;color:var(--ink-2)">
              <b>Preview mode (email delivery not yet connected in Admin Settings):</b> Use the button below to test resetting your password directly.
            </p>
            <a class="btn btn-primary btn-block" href="<?= nu_e($previewUrl) ?>">Choose new password <?= nu_icon('arrow-right') ?></a>
          </div>
        <?php endif; ?>

        <a class="btn btn-outline btn-lg btn-block" href="<?= nu_e($backHref) ?>"><?= nu_icon('chevron-left') ?> Back to sign in</a>
      <?php else: ?>
        <form method="POST" action="forgot_password.php<?= $isStaffPortal ? '?portal=admin' : '' ?>" class="auth-form">
          <?= nu_csrf_field() ?>
          <?= ob_bot_guard_fields() ?>
          <?= nu_recaptcha_field('forgot_password') ?>
          <?php if ($isStaffPortal): ?><input type="hidden" name="portal" value="admin"><?php endif; ?>

          <label class="field" for="fp-email">
            <span class="label">Email address</span>
            <span class="input-icon">
              <?= nu_icon('envelope') ?>
              <input type="email" name="email" id="fp-email" class="input" value="<?= nu_e($submittedEmail) ?>" placeholder="you@example.com" autocomplete="email" required autofocus>
            </span>
          </label>

          <button type="submit" class="btn btn-primary btn-lg btn-block">Send reset link <?= nu_icon('arrow-right') ?></button>
        </form>

        <p class="auth-alt">
          Remembered your password? <a href="<?= nu_e($backHref) ?>">Back to sign in</a>
        </p>
      <?php endif; ?>
    </div>
  </section>
</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
