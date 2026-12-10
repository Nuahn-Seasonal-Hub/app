<?php
// includes/settings.php: DB-backed admin settings & integration credentials (Stripe, Twilio, Resend, Google Places, Azure Face).
// Persisted in `app_settings` table on MySQL. Secrets are never echoed back to the browser in plain text.

/** Ensure `app_settings` table exists (idempotent, safe on Railway and Hostinger). */
function nu_settings_ensure($pdo) {
    static $done = false;
    if ($done || !$pdo) return;
    $done = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `app_settings` (
            `setting_key` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
            `setting_value` text COLLATE utf8mb4_unicode_ci,
            `is_secret` tinyint(1) NOT NULL DEFAULT 0,
            `updated_by` int DEFAULT NULL,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`setting_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        error_log('nu_settings_ensure: ' . $e->getMessage());
    }
}

/** Load all settings from DB once per request. */
function nu_settings_all($refresh = false) {
    static $cache = null;
    if ($cache !== null && !$refresh) return $cache;
    $cache = [];
    global $pdo;
    if (!isset($pdo) || !($pdo instanceof PDO)) return $cache;
    nu_settings_ensure($pdo);
    try {
        $rows = $pdo->query('SELECT setting_key, setting_value FROM app_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
        if (is_array($rows)) $cache = $rows;
    } catch (Throwable $e) {
        error_log('nu_settings_all: ' . $e->getMessage());
    }
    return $cache;
}

/** Get a single setting from DB (or $default if empty/unset). */
function nu_setting_get($key, $default = '') {
    $all = nu_settings_all();
    $v = isset($all[$key]) ? trim((string) $all[$key]) : '';
    return $v !== '' ? $v : $default;
}

/** Save or delete a setting in DB. */
function nu_setting_set($key, $value, $isSecret = false, $actorId = null) {
    global $pdo;
    if (!isset($pdo) || !($pdo instanceof PDO)) throw new RuntimeException('Database unavailable.');
    nu_settings_ensure($pdo);
    $key = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $key));
    if ($key === '') return;
    $val = trim((string) $value);
    if ($val === '') {
        $pdo->prepare('DELETE FROM app_settings WHERE setting_key = ?')->execute([$key]);
    } else {
        $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value, is_secret, updated_by, updated_at)
            VALUES (?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_secret = VALUES(is_secret), updated_by = VALUES(updated_by), updated_at = NOW()')
            ->execute([$key, $val, $isSecret ? 1 : 0, $actorId ? (int) $actorId : null]);
    }
    nu_settings_all(true);
}

/** Safe masked display for secrets (e.g. sk_live_••••9a2f). Never returns full secret. */
function nu_setting_mask($val) {
    $v = trim((string) $val);
    if ($v === '') return '';
    $len = strlen($v);
    if ($len <= 8) return str_repeat('•', $len);
    return substr($v, 0, 7) . '••••' . substr($v, -4);
}
