<?php
// admin/index.php — Dedicated /admin staff portal (Manager, Admin & Superadmin sign-in and workspace entry).
require_once __DIR__ . '/../includes/gate.php';
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/marketplace/core.php';

// Already signed in as staff -> go straight to Operations / Admin console
if (isset($_SESSION['user_id']) && isStaff()) {
    header('Location: ' . nu_url('public/operations.php'));
    exit;
}

$selectedRole = in_array($_GET['role'] ?? '', ['manager', 'admin', 'superadmin'], true) ? $_GET['role'] : 'admin';
$next = mk_safe_next($_GET['next'] ?? '');
include_once __DIR__ . '/../includes/header.php';
?>

<div class="auth">
  <?php nu_auth_aside(
      'Nuahn Administration & Operations.',
      'Authorized staff portal for Managers, Admins, and Superadmins to oversee provider vetting, disputes, payouts, weather alerts, and platform settings.'
  ); ?>
  <section class="auth__main">
    <div class="auth-card">
      <?php nu_auth_head('Admin & Team Portal', 'Sign in with your authorized staff credentials.', 'shield-check', true); ?>

      <?php if (isset($_SESSION['user_id']) && !isStaff()): ?>
        <div class="alert alert-warning"><?= nu_icon('info-circle') ?> You are currently signed in as a <?= nu_e($_SESSION['role'] ?? 'member') ?>. Sign in below with a staff account to access <code>/admin</code>.</div>
      <?php endif; ?>

      <?php if (isset($_GET['success']) && $_GET['success'] === 'reset'): ?>
        <div class="alert alert-success"><?= nu_icon('check-circle-fill') ?> Staff password updated! Sign in with your new password.</div>
      <?php endif; ?>

      <?php if (isset($_GET['error']) && empty($nuFlashes)): ?>
        <?php if ($_GET['error'] === 'invalid'): ?>
          <div class="alert alert-danger"><?= nu_icon('x-circle') ?> Invalid staff email, password, or role.</div>
        <?php elseif ($_GET['error'] === 'suspended'): ?>
          <div class="alert alert-danger"><?= nu_icon('x-circle') ?> This staff account has been suspended.</div>
        <?php endif; ?>
      <?php endif; ?>

      <form method="POST" action="<?= nu_e(nu_url('actions/login_action.php')) ?>" class="auth-form">
        <?= nu_csrf_field() ?>
        <?= nu_recaptcha_field('login') ?>
        <input type="hidden" name="portal" value="admin">
        <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= nu_e($next) ?>"><?php endif; ?>

        <fieldset class="field ob-fieldset">
          <legend class="label">Staff role</legend>
          <div class="roles roles--3">
            <label class="role-opt"><input type="radio" name="role" value="manager"<?= $selectedRole === 'manager' ? ' checked' : '' ?> required><span>Manager</span></label>
            <label class="role-opt"><input type="radio" name="role" value="admin"<?= $selectedRole === 'admin' ? ' checked' : '' ?>><span>Admin</span></label>
            <label class="role-opt"><input type="radio" name="role" value="superadmin"<?= $selectedRole === 'superadmin' ? ' checked' : '' ?>><span>Superadmin</span></label>
          </div>
        </fieldset>

        <label class="field" for="adm-email">
          <span class="label">Staff email address</span>
          <span class="input-icon"><?= nu_icon('envelope') ?><input type="email" name="email" id="adm-email" class="input" placeholder="name@nuahnseasonalhub.com" autocomplete="email" required autofocus></span>
        </label>

        <?php nu_password_field('password', 'adm-password', 'Password', 'current-password', '', nu_url('public/forgot_password.php') . '?portal=admin'); ?>

        <button type="submit" class="btn btn-primary btn-lg btn-block">Sign in to Admin Portal <?= nu_icon('arrow-right') ?></button>
      </form>

      <p class="auth-alt">
        Looking for the marketplace? <a href="<?= nu_e(nu_url('public/index.php')) ?>">Return to Nuahn Home</a>
      </p>
    </div>
  </section>
</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
