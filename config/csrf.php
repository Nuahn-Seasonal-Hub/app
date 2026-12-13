<?php
// config/csrf.php — Unified with $_SESSION['mk_csrf'] used by nu_csrf_token() / mk_csrf_ok()

function csrf_token(): string
{
    if (empty($_SESSION['mk_csrf'])) {
        $_SESSION['mk_csrf'] = bin2hex(random_bytes(32));
    }
    $_SESSION['csrf_token'] = $_SESSION['mk_csrf'];
    return $_SESSION['mk_csrf'];
}

function csrf_validate(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }
    if (!empty($_SESSION['mk_csrf']) && hash_equals((string) $_SESSION['mk_csrf'], $token)) {
        return true;
    }
    if (!empty($_SESSION['csrf_token']) && hash_equals((string) $_SESSION['csrf_token'], $token)) {
        return true;
    }
    return false;
}