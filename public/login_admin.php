<?php
// public/login_admin.php
require_once("../config/init.php");
require_once __DIR__ . '/../includes/marketplace/core.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../includes/onboarding.php';
    if (!mk_csrf_ok()) {
        flashError("Your session expired. Please try signing in again.");
        header("Location: login_admin.php?error=invalid");
        exit;
    }
    $rc = nu_recaptcha_verify('login');
    if (empty($rc['ok'])) {
        flashError($rc['error'] ?: 'Security verification failed. Please try again.');
        header("Location: login_admin.php?error=invalid");
        exit;
    }
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $ipKey = 'login_fail_ip:' . ob_client_ip();
    $emKey = 'login_fail_em:' . hash('sha256', $email);
    if (!ob_rate_limit_check($ipKey, 20, 900, false) || ($email !== '' && !ob_rate_limit_check($emKey, 10, 900, false))) {
        flashError("Too many sign-in attempts. Please wait 15 minutes and try again.");
        header("Location: login_admin.php?error=invalid");
        exit;
    }

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && in_array($user['role'], ['manager', 'admin', 'superadmin'], true) && password_verify($password, $user['password'])) {
        if (($user['status'] ?? 'active') === 'suspended') {
            flashError("Your account has been suspended. Please contact support.");
            header("Location: login_admin.php?error=suspended");
            exit;
        }
        session_regenerate_id(true);
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['role']      = $user['role'];
        $_SESSION['theme']     = $user['theme_preference'] ?? 'light';
        header("Location: dashboard.php");
        exit;
    } else {
        ob_rate_limit_check($ipKey, 20, 900, true);
        if ($email !== '') ob_rate_limit_check($emKey, 10, 900, true);
        flashError("Invalid management credentials.");
        header("Location: login_admin.php?error=invalid");
        exit;
    }
}

header("Location: " . nu_url('admin/'));
exit;
?>

<div class="auth">
  <?php nu_auth_aside(); ?>
  <section class="auth__main">
    <div class="auth-card">
      <?php nu_auth_head('Team sign in', 'Restricted access for managers, admins and superadmins.', 'shield-check', true); ?>
    <?php if (isset($_GET['error']) && $_GET['error'] === 'invalid' && empty($nuFlashes)): ?>
      <div class="alert alert-danger"><?= nu_icon('x-circle') ?> Invalid email or password.</div>
    <?php elseif (isset($_GET['error']) && $_GET['error'] === 'suspended' && empty($nuFlashes)): ?>
      <div class="alert alert-danger"><?= nu_icon('x-circle') ?> Your account has been suspended. Contact support.</div>
    <?php endif; ?>
      <?php nu_login_form('login_admin.php'); ?>
      <div class="divider">Other sign-in options</div>
      <div class="role-links"><a class="btn btn-outline btn-sm" href="login.php">All roles</a><a class="btn btn-outline btn-sm" href="login_provider.php">Provider</a></div>
    </div>
  </section>
</div>

<?php include_once("../includes/footer.php"); ?>
