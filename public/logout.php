<?php
// Launch gate: public domain shows only the Coming Soon page until launch (includes/gate.php).
require_once __DIR__ . '/../includes/gate.php';
// public/logout.php
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Unset all session variables
$_SESSION = [];

// Destroy the session cookie if it exists
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Keep a 5-day returning-visitor cookie so the header shows "Sign in" next visit
require_once __DIR__ . '/../includes/ui.php';
nu_mark_returning_visitor(5);

// Regenerate session ID for security
if (session_status() === PHP_SESSION_NONE) { session_start(); }
session_regenerate_id(true);

// Redirect to login page
header("Location: login.php?success=logged_out");
exit;