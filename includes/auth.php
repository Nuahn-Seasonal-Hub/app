<?php
// includes/auth.php

require_once __DIR__ . '/ui.php'; // nu_url(): app-root URLs that work from any folder depth

// Roles that exist in users.role, plus the legacy 'admin' label still referenced in code.
if (!defined('STAFF_ROLES')) {
    define('STAFF_ROLES', ['superadmin', 'manager', 'admin']);
}

function isRole($role) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}

function isStaff() {
    return isset($_SESSION['role']) && in_array($_SESSION['role'], STAFF_ROLES, true);
}

/**
 * Require a signed-in user. Optionally restrict to a role or list of roles:
 *   requireLogin();                 // any signed-in user
 *   requireLogin('client');         // clients only
 *   requireLogin(STAFF_ROLES);      // superadmin, manager (and legacy admin)
 * Guests go to the sign-in chooser; signed-in users without the role go to their own home.
 */
function requireLogin($roles = null) {
    if (!isset($_SESSION['user_id'])) {
        $req = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $base = nu_base();
        if ($base !== '' && strpos($req, $base . '/') === 0) {
            $req = substr($req, strlen($base) + 1);
        } else {
            $req = ltrim($req, '/');
        }
        $qs = ($req !== '' && strpos($req, 'public/login.php') !== 0 && strpos($req, 'public/auth.php') !== 0)
            ? '?next=' . rawurlencode($req)
            : '';
        header("Location: " . nu_url('public/login.php') . $qs);
        exit;
    }
    // Re-verify active role and suspension status from DB once per request (prevents stale privilege retention)
    static $syncedUid = null;
    $curUid = (int) $_SESSION['user_id'];
    if ($syncedUid !== $curUid && PHP_SAPI !== 'cli' && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        try {
            $st = $GLOBALS['pdo']->prepare('SELECT role, status FROM users WHERE id = ? LIMIT 1');
            $st->execute([$curUid]);
            $uRow = $st->fetch(PDO::FETCH_ASSOC);
            if (!$uRow || (($uRow['status'] ?? 'active') === 'suspended')) {
                session_unset();
                session_destroy();
                header("Location: " . nu_url('public/login.php') . '?error=suspended');
                exit;
            }
            $_SESSION['role'] = $uRow['role'];
            $syncedUid = $curUid;
        } catch (Throwable $e) {
            // Keep existing session on transient DB errors
        }
    }
    if ($roles !== null && $roles !== '' && $roles !== []) {
        $roles = (array) $roles;
        if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
            if (function_exists('flashError')) {
                flashError("You don't have access to that page.");
            }
            redirectByRole($_SESSION['role'] ?? '');
        }
    }
}

function redirectByRole($role) {
    switch ($role) {
        case 'client':
            header("Location: " . nu_url('public/client_home.php'));
            break;
        case 'provider':
            header("Location: " . nu_url('public/provider_home.php'));
            break;
        case 'manager':
        case 'admin':
        case 'superadmin':
            header("Location: " . nu_url('public/dashboard.php'));
            break;
        default:
            header("Location: " . nu_url('public/auth.php'));
    }
    exit;
}
?>
