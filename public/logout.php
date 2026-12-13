<?php
// Launch gate: public domain shows only the Coming Soon page until launch (includes/gate.php).
require_once __DIR__ . '/../includes/gate.php';
require_once __DIR__ . '/../config/init.php';
// public/logout.php

// Unset all session variables
$_SESSION = [];

// Destroy the session cookie if it exists (preserving SameSite/Secure/HttpOnly flags)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $params['path'] ?: '/',
        'domain'   => $params['domain'] ?: '',
        'secure'   => (bool) $params['secure'],
        'httponly' => (bool) $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}

// Destroy the session
session_destroy();

// Keep a 5-day returning-visitor cookie so the header shows "Sign in" next visit
require_once __DIR__ . '/../includes/ui.php';
nu_mark_returning_visitor(5);

// Redirect to login page
header("Location: " . nu_url('public/login.php') . "?success=logged_out");
exit;