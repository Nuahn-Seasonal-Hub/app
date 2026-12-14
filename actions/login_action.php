<?php
// actions/login_action.php
require_once "../config/init.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    require_once __DIR__ . '/../includes/marketplace/core.php';
    require_once __DIR__ . '/../includes/onboarding.php';
    $isAdminPortal = (($_POST['portal'] ?? '') === 'admin');
    $errBase = $isAdminPortal ? nu_url('admin/') : '../public/login.php';

    if (!mk_csrf_ok()) {
        flashError('Your session expired. Please try signing in again.');
        header("Location: " . $errBase . "?error=invalid");
        exit;
    }
    $rc = nu_recaptcha_verify('login');
    if (empty($rc['ok'])) {
        flashError($rc['error'] ?: 'Security verification failed. Please try again.');
        header("Location: " . $errBase . "?error=invalid");
        exit;
    }
    $email    = strtolower(trim((string) filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL)));
    $password = (string) ($_POST['password'] ?? '');
    $role     = $_POST['role'] ?? null;

    // Brute-force protection: sliding-window rate limit per IP and per account email
    $ip = ob_client_ip();
    $emailKey = 'login_fail_em:' . hash('sha256', $email);
    $ipKey = 'login_fail_ip:' . $ip;
    if (!ob_rate_limit_check($ipKey, 20, 900, false) || ($email !== '' && !ob_rate_limit_check($emailKey, 10, 900, false))) {
        flashError('Too many sign-in attempts. Please wait 15 minutes and try again.');
        header("Location: " . $errBase . "?error=invalid");
        exit;
    }

    if ($role === 'admin') {
        // users.role stores Admin sign-ups as 'manager' (ENUM has superadmin, manager, client, provider)
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role IN ('admin', 'manager')");
        $stmt->execute([$email]);
    } elseif ($role) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = ?");
        $stmt->execute([$email, $role]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
    }

    $user = $stmt->fetch();

    if ($isAdminPortal && $user && !in_array($user['role'] ?? '', ['manager', 'admin', 'superadmin'], true)) {
        $user = null;
    }

    if ($user && password_verify($password, $user['password'])) {
        if (($user['status'] ?? 'active') === 'suspended') {
            flashError("Your account has been suspended. Please contact support.");
            header("Location: " . $errBase . "?error=suspended");
            exit;
        }
        session_regenerate_id(true);

        $_SESSION['user_id']   = $user['id'];
        $_SESSION['role']      = $user['role'];
        $_SESSION['theme']     = $user['theme_preference'] ?? 'light';
        $_SESSION['user_name'] = $user['name'];

        $next = mk_safe_next($_POST['next'] ?? '');
        if ($next !== '') {
            header('Location: ' . nu_url(strpos($next, 'public/') === 0 ? $next : 'public/' . $next));
            exit;
        }
        if ($isAdminPortal) {
            header('Location: ' . nu_url('public/operations.php'));
            exit;
        }
        redirectByRole($user['role']);
    } else {
        ob_rate_limit_check($ipKey, 20, 900, true);
        if ($email !== '') {
            ob_rate_limit_check($emailKey, 10, 900, true);
        }
        flashError($isAdminPortal ? "Invalid staff credentials or role." : "Invalid email or password.");
        header("Location: " . $errBase . "?error=invalid");
        exit;
    }
}

header("Location: " . nu_url('public/login.php'));
exit;
