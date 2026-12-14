<?php
// Launch gate: public domain shows only the Coming Soon page until launch (includes/gate.php).
require_once __DIR__ . '/../includes/gate.php';
// config/init.php

// Standardize PHP timezone to UTC so PHP time() and MySQL NOW() never drift.
date_default_timezone_set('UTC');

if (!function_exists('nu_is_https')) {
    function nu_is_https(): bool {
        return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
    }
}

if (!function_exists('nu_trusted_client_ip')) {
    /**
     * Return client IP safely: only trust proxy headers (CF-Connecting-IP / X-Forwarded-For / X-Real-IP)
     * when REMOTE_ADDR is an explicitly configured trusted proxy (env NUAHN_TRUSTED_PROXIES, comma-separated IPs/CIDRs).
     */
    function nu_trusted_client_ip(): string {
        $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $trustedRaw = trim((string) getenv('NUAHN_TRUSTED_PROXIES'));
        $isTrusted = false;
        if ($remote !== '' && $trustedRaw !== '') {
            foreach (array_map('trim', explode(',', $trustedRaw)) as $entry) {
                if ($entry === '') continue;
                if ($entry === $remote) { $isTrusted = true; break; }
                if (strpos($entry, '/') !== false && filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    [$subnet, $bits] = explode('/', $entry, 2);
                    $bits = (int) $bits;
                    if (filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $bits >= 0 && $bits <= 32) {
                        $mask = $bits === 0 ? 0 : (~((1 << (32 - $bits)) - 1));
                        if ((ip2long($remote) & $mask) === (ip2long($subnet) & $mask)) {
                            $isTrusted = true;
                            break;
                        }
                    }
                }
            }
        }
        if ($isTrusted) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $hdr) {
                $val = trim((string) ($_SERVER[$hdr] ?? ''));
                if ($val === '') continue;
                if ($hdr === 'HTTP_X_FORWARDED_FOR') {
                    $val = trim(explode(',', $val)[0]);
                }
                if (filter_var($val, FILTER_VALIDATE_IP)) {
                    return substr($val, 0, 45);
                }
            }
        }
        return substr($remote !== '' ? $remote : 'cli', 0, 45);
    }
}

if (!function_exists('nu_app_url')) {
    /**
     * Build a canonical absolute URL using NUAHN_APP_URL (preferred) or a strictly validated host allowlist.
     * Prevents Host header injection and HTTP downgrade behind TLS-terminating proxies.
     */
    function nu_app_url(string $path = ''): string {
        $rel = function_exists('nu_url') ? nu_url($path) : '/' . ltrim($path, '/');
        $envBase = rtrim(trim((string) getenv('NUAHN_APP_URL')), '/');
        if ($envBase !== '' && preg_match('#^https?://[a-z0-9.-]+(:\d+)?$#i', $envBase)) {
            return $envBase . $rel;
        }
        $scheme = nu_is_https() ? 'https' : 'http';
        $rawHost = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost')));
        $allowed = ['nuahnseasonalhub.com', 'www.nuahnseasonalhub.com', 'beta.nuahnseasonalhub.com', 'localhost', '127.0.0.1'];
        $extra = trim((string) getenv('NUAHN_ALLOWED_HOSTS'));
        if ($extra !== '') {
            foreach (array_map('trim', explode(',', strtolower($extra))) as $h) {
                if ($h !== '') $allowed[] = $h;
            }
        }
        $hostOnly = rtrim(preg_replace('/:\d+$/', '', $rawHost), '.');
        $port = '';
        if (preg_match('/:(\d+)$/', $rawHost, $m)) {
            $port = ':' . $m[1];
        }
        $host = in_array($hostOnly, $allowed, true) ? ($hostOnly . $port) : 'nuahnseasonalhub.com';
        return $scheme . '://' . $host . $rel;
    }
}

if (!function_exists('nu_session_start')) {
    function nu_session_start(): void {
        if (session_status() !== PHP_SESSION_NONE || PHP_SAPI === 'cli') {
            return;
        }
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.cookie_httponly', '1');
        $https = nu_is_https();
        @session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

// Start session once, globally with hardened cookie flags
nu_session_start();

// Load database connection
require_once __DIR__ . "/db.php";

// Align PDO session timezone to UTC when connected
if (isset($pdo) && $pdo instanceof PDO) {
    try { $pdo->exec("SET time_zone = '+00:00'"); } catch (Throwable $e) {}
}

// Load authentication helpers
require_once __DIR__ . "/../includes/auth.php";

// Load flash message helpers (optional, if you created flash_helpers.php)
require_once __DIR__ . "/../includes/flash_helpers.php";

// Load DB-backed Admin Settings & Cloudinary media helpers
require_once __DIR__ . "/../includes/settings.php";
require_once __DIR__ . "/../includes/cloudinary.php";

// Load Google reCAPTCHA v3 helpers
require_once __DIR__ . "/../includes/recaptcha.php";


// Set timeout duration (e.g., 30 minutes)
define('SESSION_TIMEOUT', 1800); // 1800 seconds = 30 minutes

// Check if last activity is set (only force timeout redirect for signed-in users)
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > SESSION_TIMEOUT)) {
    if (isset($_SESSION['user_id'])) {
        // Too long since last activity → logout
        session_unset();
        session_destroy();
        header("Location: " . nu_url("public/auth.php") . "?message=timeout");
        exit;
    }
    $_SESSION['LAST_ACTIVITY'] = time();
}

// Update last activity timestamp
$_SESSION['LAST_ACTIVITY'] = time();
