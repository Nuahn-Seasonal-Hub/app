<?php
// includes/onboarding.php
// Onboarding, phone OTP, email verification, social/Google Reviews proof, and credential sync helpers.
// Keeps `users` (including the 40-column extended schema) and `contractor_profiles` / `contractor_documents` in sync.

require_once __DIR__ . '/marketplace/bootstrap.php';
require_once __DIR__ . '/settings.php';

/** Load onboarding secrets from Admin DB settings -> env vars -> config/onboarding.local.php. */
function ob_cfg($key = null, $default = '') {
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/../config/onboarding.local.php';
        $cfg = is_file($file) ? (array) include $file : [];
        $envMap = [
            'twilio_sid'                   => 'TWILIO_SID',
            'twilio_api_key_sid'           => 'TWILIO_API_KEY_SID',
            'twilio_api_key_secret'        => 'TWILIO_API_KEY_SECRET',
            'twilio_token'                 => 'TWILIO_TOKEN',
            'twilio_from'                  => 'TWILIO_FROM',
            'twilio_messaging_service_sid' => 'TWILIO_MESSAGING_SERVICE_SID',
            'google_places_key'            => 'GOOGLE_PLACES_KEY',
            'mail_from'                    => 'MAIL_FROM',
            'resend_api_key'               => 'RESEND_API_KEY',
        ];
        // Prefer immutable env vars over DB settings for secret credentials
        foreach ($envMap as $k => $env) {
            $dbv = nu_setting_get($k);
            if ($dbv !== '') $cfg[$k] = $dbv;
            $v = getenv($env);
            if ($v !== false && trim($v) !== '') $cfg[$k] = trim($v);
        }
    }
    return $key === null ? $cfg : ($cfg[$key] ?? $default);
}

/** Whether live SMS OTP & notification delivery via Twilio is configured. */
function ob_sms_live() {
    require_once __DIR__ . '/../services/SmsService.php';
    return SmsService::isConfigured();
}

/** Return the set of columns currently present on the `users` table (safe even before migrations run). */
function ob_user_cols($refresh = false) {
    static $cols = null;
    if ($cols !== null && !$refresh) return $cols;
    try {
        $cols = array_flip(mk_db()->query('SHOW COLUMNS FROM `users`')->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        $cols = [];
    }
    return $cols;
}

function ob_user_has($col) {
    return isset(ob_user_cols()[$col]);
}

/**
 * Idempotently ensure all 27 extended profile/credential/verification columns and idx_status
 * exist on `users`. No-ops immediately once all columns are present. Never drops or modifies data.
 */
function ob_ensure_users_schema() {
    static $ran = false;
    if ($ran) return ['added' => 0, 'errors' => []];
    $ran = true;

    $cols = ob_user_cols();
    if (!$cols) return ['added' => 0, 'errors' => ['Could not inspect users table']];

    $defs = [
        'username'             => "varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `lastname`",
        'professional_data'    => "json DEFAULT NULL AFTER `theme_preference`",
        'phone'                => "varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `professional_data`",
        'location'             => "varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `phone`",
        'profession'           => "varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `location`",
        'license_number'       => "varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `profession`",
        'insurance_number'     => "varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `license_number`",
        'certification_number' => "varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `insurance_number`",
        'issuing_authority'    => "varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `certification_number`",
        'license_expiry'       => "date DEFAULT NULL AFTER `issuing_authority`",
        'years_experience'     => "int DEFAULT NULL AFTER `license_expiry`",
        'professional_bio'     => "text COLLATE utf8mb4_unicode_ci AFTER `years_experience`",
        'verification_status'  => "varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'pending' AFTER `professional_bio`",
        'license_document'     => "varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `verification_status`",
        'insurance_document'   => "varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `license_document`",
        'latitude'             => "decimal(10,8) DEFAULT NULL AFTER `insurance_document`",
        'longitude'            => "decimal(11,8) DEFAULT NULL AFTER `latitude`",
        'email_verified'       => "tinyint(1) DEFAULT 0 AFTER `longitude`",
        'phone_verified'       => "tinyint(1) DEFAULT 0 AFTER `email_verified`",
        'provider_status'      => "enum('pending','active','suspended') COLLATE utf8mb4_unicode_ci DEFAULT 'pending' AFTER `phone_verified`",
        'identity_verified'    => "tinyint(1) DEFAULT 0 AFTER `provider_status`",
        'verification_token'   => "varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `identity_verified`",
        'verification_sent_at' => "datetime DEFAULT NULL AFTER `verification_token`",
        'email_verified_at'    => "datetime DEFAULT NULL AFTER `verification_sent_at`",
        'license_photo'               => "varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `email_verified_at`",
        'selfie_photo'                => "varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `license_photo`",
        'face_verified'               => "enum('pending','verified','failed') COLLATE utf8mb4_unicode_ci DEFAULT 'pending' AFTER `selfie_photo`",
        'stripe_identity_session_id'  => "varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `face_verified`",
        'stripe_identity_status'      => "varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `stripe_identity_session_id`",
        'stripe_identity_verified_at' => "datetime DEFAULT NULL AFTER `stripe_identity_status`",
    ];

    $db = mk_db();
    $added = 0;
    $errors = [];

    foreach ($defs as $col => $ddl) {
        if (isset($cols[$col])) continue;
        try {
            $db->exec("ALTER TABLE `users` ADD COLUMN `$col` $ddl");
            $cols[$col] = true;
            $added++;
        } catch (Throwable $e) {
            // Fallback without AFTER clause if a predecessor column is absent
            $plain = preg_replace('/\s+AFTER\s+`[^`]+`$/i', '', $ddl);
            try {
                $db->exec("ALTER TABLE `users` ADD COLUMN `$col` $plain");
                $cols[$col] = true;
                $added++;
            } catch (Throwable $e2) {
                $errors[] = $col . ': ' . $e2->getMessage();
                error_log('ob_ensure_users_schema ' . $col . ': ' . $e2->getMessage());
            }
        }
    }

    // Ensure idx_status and idx_users_stripe_identity indexes exist on users
    try {
        $hasIdx = (int) $db->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'idx_status'")->fetchColumn();
        if ($hasIdx === 0) {
            $db->exec("ALTER TABLE `users` ADD KEY `idx_status` (`status`)");
        }
        $hasIdvIdx = (int) $db->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'idx_users_stripe_identity'")->fetchColumn();
        if ($hasIdvIdx === 0 && isset($cols['stripe_identity_session_id'])) {
            $db->exec("ALTER TABLE `users` ADD KEY `idx_users_stripe_identity` (`stripe_identity_session_id`)");
        }
    } catch (Throwable $e) {
        error_log('ob_ensure_users_schema indexes: ' . $e->getMessage());
    }

    if ($added > 0) ob_user_cols(true);
    return ['added' => $added, 'errors' => $errors];
}

/** Run the idempotent database/migrations.sql file using the active PDO connection (staff-only). */
function ob_run_migrations_file() {
    $res = ob_ensure_users_schema();
    $path = __DIR__ . '/../database/migrations.sql';
    if (!is_file($path)) throw new MkError('database/migrations.sql not found.');
    $sql = (string) file_get_contents($path);
    $db = mk_db();
    // Split on semicolon + newline outside quotes (migrations.sql uses standard semicolons, no DELIMITER)
    $lines = preg_split('/\R/', $sql);
    $buf = '';
    $ran = 0;
    foreach ($lines as $line) {
        $trim = trim($line);
        if ($trim === '' || strpos($trim, '--') === 0) continue;
        $buf .= $line . "\n";
        if (substr($trim, -1) === ';') {
            $stmt = trim($buf);
            $buf = '';
            if ($stmt !== '' && $stmt !== ';') {
                $db->exec($stmt);
                $ran++;
            }
        }
    }
    ob_user_cols(true);
    return ['users_columns_added' => $res['added'], 'statements_run' => $ran, 'errors' => $res['errors']];
}

/** Fetch full user row by id. */
function ob_user_get($uid) {
    $st = mk_db()->prepare('SELECT * FROM `users` WHERE `id` = ?');
    $st->execute([(int) $uid]);
    return $st->fetch() ?: null;
}

/** Update only columns that exist on `users`, ignoring missing columns gracefully. */
function ob_user_update($uid, array $fields) {
    $cols = ob_user_cols();
    $set = [];
    $args = [];
    foreach ($fields as $k => $v) {
        if (!isset($cols[$k])) continue;
        if ($v === '@now') {
            $set[] = "`$k` = NOW()";
        } else {
            $set[] = "`$k` = ?";
            $args[] = $v;
        }
    }
    if (!$set) return;
    $args[] = (int) $uid;
    mk_db()->prepare('UPDATE `users` SET ' . implode(', ', $set) . ' WHERE `id` = ?')->execute($args);
}

/** Decode `users.professional_data` JSON into an associative array. */
function ob_prof_data($user) {
    if (!$user || empty($user['professional_data'])) return [];
    $d = is_array($user['professional_data']) ? $user['professional_data'] : json_decode((string) $user['professional_data'], true);
    return is_array($d) ? $d : [];
}

/** Merge keys into `users.professional_data` JSON. */
function ob_prof_data_merge($uid, array $patch) {
    if (!ob_user_has('professional_data')) return;
    $u = ob_user_get($uid);
    $cur = ob_prof_data($u);
    $merged = array_merge($cur, $patch);
    ob_user_update($uid, ['professional_data' => json_encode($merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
}

/** Services offered by providers during onboarding. */
function ob_provider_services() {
    return [
        'snow-removal'     => ['name' => 'Winter Snow Removal', 'licensed' => false, 'live' => true],
        'mobile-mechanics' => ['name' => 'Mobile Mechanics',    'licensed' => true,  'live' => true],
        'lawn-care'        => ['name' => 'Lawn & Yard Care',    'licensed' => false, 'live' => false],
        'cleaning'         => ['name' => 'Home Cleaning',       'licensed' => false, 'live' => false],
        'handyman'         => ['name' => 'Handyman & Repairs',  'licensed' => false, 'live' => false],
        'moving'           => ['name' => 'Moving & Hauling',    'licensed' => false, 'live' => false],
    ];
}

/** Major Canadian cities for primary city autocomplete. */
function ob_canadian_cities() {
    return [
        'Edmonton, AB', 'Calgary, AB', 'St. Albert, AB', 'Sherwood Park, AB', 'Red Deer, AB', 'Lethbridge, AB',
        'Toronto, ON', 'Brampton, ON', 'Mississauga, ON', 'Ottawa, ON', 'Hamilton, ON', 'London, ON',
        'Kitchener, ON', 'Waterloo, ON', 'Markham, ON', 'Vaughan, ON', 'Oakville, ON', 'Windsor, ON',
        'Vancouver, BC', 'Surrey, BC', 'Burnaby, BC', 'Victoria, BC', 'Kelowna, BC',
        'Montreal, QC', 'Quebec City, QC', 'Laval, QC', 'Gatineau, QC',
        'Halifax, NS', 'Moncton, NB', 'Fredericton, NB', 'Saint John, NB',
        'Winnipeg, MB', 'Saskatoon, SK', 'Regina, SK', "St. John's, NL",
    ];
}

/** Normalize a country code + 10-digit North American phone number (returns E.164 like +17805551234). */
function ob_phone_normalize($code, $raw) {
    $digits = preg_replace('/\D+/', '', (string) $raw);
    $cc = preg_replace('/[^\d+]/', '', (string) $code);
    if ($cc === '' || $cc === '+') $cc = '+1';
    if ($cc[0] !== '+') $cc = '+' . $cc;
    if (strlen($digits) === 11 && $digits[0] === '1' && $cc === '+1') {
        $digits = substr($digits, 1);
    }
    if (strlen($digits) !== 10) {
        throw new MkError('Enter a valid 10-digit phone number.');
    }
    return $cc . $digits;
}

/**
 * Issue a 6-digit SMS OTP for a phone number + purpose ('signup' | 'login' | 'verify').
 * Uses Twilio when configured; otherwise runs in Beta Sandbox mode (returns code in response so testers can proceed).
 */
function ob_otp_send($phoneE164, $purpose = 'signup') {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $key = 'ob_otp_' . $purpose;
    $prev = $_SESSION[$key] ?? null;
    if ($prev && ($prev['phone'] ?? '') === $phoneE164 && (time() - (int) ($prev['sent_at'] ?? 0)) < 30) {
        $wait = 30 - (time() - (int) $prev['sent_at']);
        throw new MkError("Please wait {$wait}s before requesting another code.");
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $_SESSION[$key] = [
        'phone'    => $phoneE164,
        'hash'     => password_hash($code, PASSWORD_DEFAULT),
        'sent_at'  => time(),
        'expires'  => time() + 600,
        'attempts' => 0,
        'verified' => false,
    ];

    if (ob_sms_live()) {
        require_once __DIR__ . '/../services/SmsService.php';
        $res = SmsService::send($phoneE164, "Your Nuahn Seasonal Hub verification code is {$code}. It expires in 10 minutes.");
        if (empty($res['ok'])) {
            unset($_SESSION[$key]);
            error_log('Twilio OTP failed: ' . (string) ($res['error'] ?? 'unknown'));
            throw new MkError('Could not send SMS right now. Please check the number and try again.');
        }
        return ['sent' => true, 'sandbox' => false, 'phone' => $phoneE164];
    }

    // Never expose OTP codes in HTTP responses outside explicit local development (and never for login).
    $isLocalDev = strtolower(trim((string) getenv('APP_ENV'))) === 'local';
    if ($isLocalDev && $purpose !== 'login') {
        return ['sent' => true, 'sandbox' => true, 'sandbox_code' => $code, 'phone' => $phoneE164];
    }
    unset($_SESSION[$key]);
    throw new MkError('SMS verification is temporarily unavailable. Please sign in with your password or try again later.', 503);
}

/** Verify a 6-digit OTP code for a phone number + purpose. */
function ob_otp_verify($phoneE164, $code, $purpose = 'signup') {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $key = 'ob_otp_' . $purpose;
    $rec = $_SESSION[$key] ?? null;
    $clean = preg_replace('/\D+/', '', (string) $code);
    if (!$rec || ($rec['phone'] ?? '') !== $phoneE164) {
        throw new MkError('Request a verification code for this phone number first.');
    }
    if (time() > (int) ($rec['expires'] ?? 0)) {
        unset($_SESSION[$key]);
        throw new MkError('That verification code expired. Click Get Code to send a new one.');
    }
    if ((int) ($rec['attempts'] ?? 0) >= 5) {
        unset($_SESSION[$key]);
        throw new MkError('Too many wrong attempts. Request a new code.');
    }
    if (strlen($clean) !== 6 || !password_verify($clean, (string) $rec['hash'])) {
        $_SESSION[$key]['attempts'] = ((int) $rec['attempts']) + 1;
        throw new MkError('Invalid 6-digit verification code.');
    }
    unset($_SESSION[$key]);
    return true;
}

/** Build an absolute URL for links sent in verification emails using canonical host allowlist. */
function ob_abs_url($path) {
    if (function_exists('nu_app_url')) {
        return nu_app_url((string) $path);
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    return $scheme . '://nuahnseasonalhub.com' . nu_url($path);
}

/** Build a customized, responsive Nuahn Seasonal Hub branded HTML email. */
function ob_email_template(array $opts) {
    $heading   = htmlspecialchars((string) ($opts['heading'] ?? 'Verification Code'), ENT_QUOTES, 'UTF-8');
    $greeting  = htmlspecialchars((string) ($opts['greeting'] ?? 'Hi there,'), ENT_QUOTES, 'UTF-8');
    $intro     = htmlspecialchars((string) ($opts['intro'] ?? ''), ENT_QUOTES, 'UTF-8');
    $otpCode   = isset($opts['otp']) && $opts['otp'] !== '' ? htmlspecialchars((string) $opts['otp'], ENT_QUOTES, 'UTF-8') : '';
    $ctaLabel  = isset($opts['cta_label']) ? htmlspecialchars((string) $opts['cta_label'], ENT_QUOTES, 'UTF-8') : '';
    $ctaUrl    = isset($opts['cta_url']) ? htmlspecialchars((string) $opts['cta_url'], ENT_QUOTES, 'UTF-8') : '';
    $footNote  = htmlspecialchars((string) ($opts['footnote'] ?? 'For your security, never share this code with anyone. If you did not request this email, you can safely ignore it.'), ENT_QUOTES, 'UTF-8');
    $siteUrl   = htmlspecialchars(ob_abs_url('public/index.php'), ENT_QUOTES, 'UTF-8');
    $year      = date('Y');

    $otpHtml = '';
    if ($otpCode !== '') {
        $otpHtml = '
        <div style="margin:24px 0;padding:22px 18px;background:#EEF6FB;border:2px dashed #0F5E8C;border-radius:14px;text-align:center;">
          <div style="font-size:12px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#0F5E8C;margin-bottom:8px;">Your 6-digit verification code</div>
          <div style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:34px;font-weight:800;letter-spacing:9px;color:#072238;line-height:1.2;">' . $otpCode . '</div>
          <div style="font-size:12px;color:#5D6B67;margin-top:8px;">Expires in 10 minutes</div>
        </div>';
    }

    $ctaHtml = '';
    if ($ctaLabel !== '' && $ctaUrl !== '') {
        $ctaHtml = '
        <div style="margin:24px 0;text-align:center;">
          <a href="' . $ctaUrl . '" style="display:inline-block;padding:14px 28px;background:#0F5E8C;color:#FFFFFF;text-decoration:none;font-weight:700;font-size:15px;border-radius:999px;">' . $ctaLabel . '</a>
          <div style="margin-top:12px;font-size:12px;color:#5D6B67;word-break:break-all;">Or open: <a href="' . $ctaUrl . '" style="color:#0F5E8C;">' . $ctaUrl . '</a></div>
        </div>';
    }

    return '<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#EFF5F9;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#13201F;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EFF5F9;padding:28px 14px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:540px;background:#FFFFFF;border-radius:20px;overflow:hidden;border:1px solid #DAE7F0;box-shadow:0 8px 24px rgba(7,34,56,0.08);">
          <!-- 4-Season Identity Bar -->
          <tr>
            <td style="padding:0;line-height:0;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td width="25%" height="5" style="background:#0F5E8C;"></td>
                  <td width="25%" height="5" style="background:#157A54;"></td>
                  <td width="25%" height="5" style="background:#C47A0A;"></td>
                  <td width="25%" height="5" style="background:#B44B1E;"></td>
                </tr>
              </table>
            </td>
          </tr>
          <!-- Brand Header -->
          <tr>
            <td style="background:linear-gradient(135deg,#072238 0%,#0F5E8C 100%);padding:26px 32px;text-align:left;">
              <div style="font-size:20px;font-weight:800;color:#FFFFFF;letter-spacing:-0.3px;">Nuahn Seasonal Hub</div>
              <div style="font-size:13px;color:#C2DFF1;margin-top:4px;">Every season. Trusted local pros. One hub.</div>
            </td>
          </tr>
          <!-- Main Content -->
          <tr>
            <td style="padding:30px 32px 24px;">
              <h1 style="margin:0 0 14px;font-size:22px;font-weight:800;color:#072238;letter-spacing:-0.3px;">' . $heading . '</h1>
              <p style="margin:0 0 10px;font-size:15px;line-height:1.6;color:#13201F;font-weight:600;">' . $greeting . '</p>
              <p style="margin:0;font-size:15px;line-height:1.6;color:#36443F;">' . $intro . '</p>
              ' . $otpHtml . '
              ' . $ctaHtml . '
              <p style="margin:20px 0 0;padding-top:16px;border-top:1px solid #E1E9E6;font-size:13px;line-height:1.5;color:#5D6B67;">' . $footNote . '</p>
            </td>
          </tr>
          <!-- Footer -->
          <tr>
            <td style="background:#F3F7FA;padding:18px 32px;text-align:center;border-top:1px solid #DAE7F0;">
              <div style="font-size:12px;color:#5D6B67;">&copy; ' . $year . ' Nuahn Seasonal Hub &middot; <a href="' . $siteUrl . '" style="color:#0F5E8C;text-decoration:none;font-weight:600;">nuahnseasonalhub.com</a></div>
              <div style="font-size:11px;color:#7A8985;margin-top:4px;">Connecting Canadian homeowners &amp; businesses with vetted local pros.</div>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';
}

/** Best-effort client IP (only trusts forwarded headers behind explicitly configured trusted proxies). */
function ob_client_ip() {
    if (function_exists('nu_trusted_client_ip')) {
        return nu_trusted_client_ip();
    }
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
}

/** Idempotently create the lightweight DB-backed rate_limits table used for anti-bot & email send caps. */
function ob_ensure_rate_limits_table() {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        mk_db()->exec("CREATE TABLE IF NOT EXISTS `ob_rate_limits` (
            `id` bigint unsigned NOT NULL AUTO_INCREMENT,
            `bucket_key` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_bucket_created` (`bucket_key`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        error_log('ob_ensure_rate_limits_table: ' . $e->getMessage());
    }
}

/**
 * Check a sliding-window DB rate limit for $bucketKey.
 * Returns true if under $maxHits within $windowSeconds (recording the hit when $record=true), false if exceeded.
 */
function ob_rate_limit_check($bucketKey, $maxHits, $windowSeconds, $record = true) {
    if (PHP_SAPI === 'cli') return true;
    try {
        ob_ensure_rate_limits_table();
        $db = mk_db();
        $key = substr((string) $bucketKey, 0, 120);
        $win = max(1, (int) $windowSeconds);
        $cutoff = gmdate('Y-m-d H:i:s', time() - $win);
        $st = $db->prepare('SELECT COUNT(*) FROM `ob_rate_limits` WHERE `bucket_key` = ? AND `created_at` > ?');
        $st->execute([$key, $cutoff]);
        $count = (int) $st->fetchColumn();
        if ($count >= (int) $maxHits) {
            return false;
        }
        if ($record) {
            $db->prepare('INSERT INTO `ob_rate_limits` (`bucket_key`) VALUES (?)')->execute([$key]);
            if (random_int(1, 100) === 1) {
                $db->exec('DELETE FROM `ob_rate_limits` WHERE `created_at` < DATE_SUB(NOW(), INTERVAL 48 HOUR)');
            }
        }
        return true;
    } catch (Throwable $e) {
        error_log('ob_rate_limit_check: ' . $e->getMessage());
        return true;
    }
}

/** Render invisible honeypot + signed form-load timestamp fields to block automated POST bots. */
function ob_bot_guard_fields() {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $ts = (string) time();
    $sig = hash_hmac('sha256', $ts . '|' . session_id(), mk_csrf_token());
    return '<div style="position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true">'
         . '<label>Website<input type="text" name="website_url" value="" tabindex="-1" autocomplete="off"></label>'
         . '</div>'
         . '<input type="hidden" name="_ob_ts" value="' . htmlspecialchars($ts, ENT_QUOTES, 'UTF-8') . '">'
         . '<input type="hidden" name="_ob_sig" value="' . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . '">';
}

/** Verify honeypot, User-Agent, and signed minimum form-fill timing. Throws MkError on bot submission. */
function ob_bot_guard_verify($minSeconds = 2, $maxSeconds = 7200) {
    if (PHP_SAPI === 'cli') return;
    if (session_status() === PHP_SESSION_NONE) session_start();
    $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') {
        error_log('ob_bot_guard blocked empty UA from ' . ob_client_ip());
        throw new MkError('Automated submissions are not allowed. Please try again from a browser.');
    }
    $hp = trim((string) ($_POST['website_url'] ?? ''));
    if ($hp !== '') {
        error_log('ob_bot_guard blocked honeypot hit from ' . ob_client_ip());
        throw new MkError('Unable to process this request. Please refresh the page and try again.');
    }
    $ts  = trim((string) ($_POST['_ob_ts'] ?? ''));
    $sig = trim((string) ($_POST['_ob_sig'] ?? ''));
    if ($ts === '' || $sig === '' || !ctype_digit($ts)) {
        error_log('ob_bot_guard blocked missing token from ' . ob_client_ip());
        throw new MkError('Your form session expired. Please refresh the page and try again.');
    }
    $expected = hash_hmac('sha256', $ts . '|' . session_id(), mk_csrf_token());
    if (!hash_equals($expected, $sig)) {
        error_log('ob_bot_guard blocked invalid sig from ' . ob_client_ip());
        throw new MkError('Your form session expired. Please refresh the page and try again.');
    }
    $elapsed = time() - (int) $ts;
    if ($elapsed < (int) $minSeconds) {
        error_log('ob_bot_guard blocked fast submit (' . $elapsed . 's) from ' . ob_client_ip());
        throw new MkError('Please wait a moment before submitting the form.');
    }
    if ($elapsed > (int) $maxSeconds) {
        throw new MkError('This page has been open too long. Please refresh and try again.');
    }
}

/** Send an email via Resend HTTP API (with automatic fallback to onboarding@resend.dev if custom domain is still verifying, or PHP mail()). */
function ob_send_email($toEmail, $subject, $html, $text, $bypassRateLimit = false) {
    $ip = ob_client_ip();
    $normTo = strtolower(trim((string) $toEmail));
    $subject = trim((string) preg_replace('/[\r\n]+/', ' ', (string) $subject));
    if (!$bypassRateLimit) {
        // Hard DB-backed anti-abuse guardrails + global daily circuit breaker under Resend's 100/day free cap
        if (!ob_rate_limit_check('mail_ip_10m:' . $ip, 3, 600, false)
            || !ob_rate_limit_check('mail_ip_1h:' . $ip, 6, 3600, false)
            || !ob_rate_limit_check('mail_to_1h:' . hash('sha256', $normTo), 3, 3600, false)
            || !ob_rate_limit_check('mail_global_1h', 25, 3600, false)
            || !ob_rate_limit_check('mail_global_24h', 75, 86400, false)) {
            error_log('ob_send_email blocked by rate limit (ip=' . $ip . ', to=' . $normTo . ')');
            return ['delivered' => false, 'provider' => 'rate_limited', 'error' => 'Email rate limit exceeded'];
        }
        ob_rate_limit_check('mail_ip_10m:' . $ip, 3, 600, true);
        ob_rate_limit_check('mail_ip_1h:' . $ip, 6, 3600, true);
        ob_rate_limit_check('mail_to_1h:' . hash('sha256', $normTo), 3, 3600, true);
        ob_rate_limit_check('mail_global_1h', 25, 3600, true);
        ob_rate_limit_check('mail_global_24h', 75, 86400, true);
    }

    $fromAddr = ob_cfg('mail_from', 'no-reply@nuahnseasonalhub.com');
    $resendKey = ob_cfg('resend_api_key');
    if ($resendKey !== '') {
        $senders = ['Nuahn Seasonal Hub <' . $fromAddr . '>'];
        if (stripos($fromAddr, '@resend.dev') === false) {
            $senders[] = 'Nuahn Seasonal Hub <onboarding@resend.dev>';
        }
        $lastErr = '';
        foreach ($senders as $fromHeader) {
            $payload = json_encode([
                'from'    => $fromHeader,
                'to'      => [$toEmail],
                'subject' => $subject,
                'html'    => $html,
                'text'    => $text,
            ]);
            $resp = false;
            $http = 0;
            $transportErr = '';
            if (function_exists('curl_init')) {
                $ch = curl_init('https://api.resend.com/emails');
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_TIMEOUT        => 12,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $resendKey, 'Content-Type: application/json'],
                    CURLOPT_POSTFIELDS     => $payload,
                ]);
                $resp = curl_exec($ch);
                $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $transportErr = ($resp === false) ? ('cURL error: ' . curl_error($ch)) : '';
                curl_close($ch);
            } elseif (ini_get('allow_url_fopen')) {
                $ctx = stream_context_create([
                    'http' => [
                        'method'        => 'POST',
                        'header'        => "Authorization: Bearer {$resendKey}\r\nContent-Type: application/json\r\n",
                        'content'       => (string) $payload,
                        'timeout'       => 12,
                        'ignore_errors' => true,
                    ],
                ]);
                $resp = @file_get_contents('https://api.resend.com/emails', false, $ctx);
                if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\b/', $http_response_header[0], $m)) {
                    $http = (int) $m[1];
                }
                if ($resp === false) {
                    $err = error_get_last();
                    $transportErr = 'HTTP stream error: ' . (string) ($err['message'] ?? 'request failed');
                }
            } else {
                $transportErr = 'Neither cURL nor allow_url_fopen is enabled in PHP';
            }
            if ($resp !== false && $http >= 200 && $http < 300) {
                $decoded = json_decode((string) $resp, true);
                return [
                    'delivered' => true,
                    'provider'  => 'resend',
                    'from'      => $fromHeader,
                    'id'        => is_array($decoded) ? (string) ($decoded['id'] ?? '') : '',
                ];
            }
            $lastErr = $transportErr !== '' ? $transportErr : ('HTTP ' . $http . ': ' . (string) $resp);
            error_log('Resend send (' . $fromHeader . ' -> ' . $toEmail . ') failed: ' . $lastErr);
            if ($http !== 403) break; // only retry with onboarding@resend.dev on 403 unverified domain
        }
        return ['delivered' => false, 'provider' => 'resend', 'error' => $lastErr];
    }
    $boundary = 'nuahn_' . bin2hex(random_bytes(8));
    $headers = "From: Nuahn Seasonal Hub <{$fromAddr}>\r\n"
             . "MIME-Version: 1.0\r\n"
             . "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
    $mime = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n{$text}\r\n"
          . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n{$html}\r\n--{$boundary}--\r\n";
    $ok = @mail($toEmail, $subject, $mime, $headers);
    return ['delivered' => (bool) $ok, 'provider' => 'mail'];
}

/**
 * Issue a 6-digit Email OTP for an email address + purpose ('signup' | 'login' | 'verify').
 * Sends a customized branded HTML email via Resend. If domain verification in Resend is still pending for an external address,
 * returns sandbox_code so testing is never blocked while domain DNS finishes verifying.
 */
function ob_email_otp_send($rawEmail, $purpose = 'login', $userName = '') {
    $email = strtolower(trim((string) filter_var(trim((string) $rawEmail), FILTER_VALIDATE_EMAIL)));
    if ($email === '' || ob_is_placeholder_email($email)) {
        throw new MkError('Enter a valid email address.');
    }
    if (session_status() === PHP_SESSION_NONE) session_start();
    $key = 'ob_eotp_' . $purpose;
    $prev = $_SESSION[$key] ?? null;
    if ($prev && ($prev['email'] ?? '') === $email && (time() - (int) ($prev['sent_at'] ?? 0)) < 30) {
        $wait = 30 - (time() - (int) $prev['sent_at']);
        throw new MkError("Please wait {$wait}s before requesting another email code.");
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $_SESSION[$key] = [
        'email'    => $email,
        'hash'     => password_hash($code, PASSWORD_DEFAULT),
        'sent_at'  => time(),
        'expires'  => time() + 600,
        'attempts' => 0,
    ];

    $titles = [
        'login'  => ['Your sign-in code · Nuahn Seasonal Hub', 'Sign in to Nuahn Seasonal Hub', 'Enter this 6-digit code on the sign-in screen to access your Nuahn Seasonal Hub account — no password needed.'],
        'signup' => ['Confirm your email · Nuahn Seasonal Hub', 'Confirm your email address', 'Enter this 6-digit verification code to finish creating your Nuahn Seasonal Hub account.'],
        'verify' => ['Verify your email · Nuahn Seasonal Hub', 'Verify your email address', 'Enter this 6-digit code in your Nuahn profile to confirm your email address.'],
    ];
    [$subject, $heading, $intro] = $titles[$purpose] ?? $titles['verify'];
    $greet = 'Hi ' . ($userName !== '' ? $userName : 'there') . ',';
    $html = ob_email_template([
        'heading'  => $heading,
        'greeting' => $greet,
        'intro'    => $intro,
        'otp'      => $code,
    ]);
    $text = "{$greet}\n\n{$intro}\n\nYour 6-digit verification code: {$code}\n(Expires in 10 minutes)\n\n— Nuahn Seasonal Hub";

    $sent = ob_send_email($email, $subject, $html, $text);
    if (!empty($sent['delivered'])) {
        return ['sent' => true, 'sandbox' => false, 'email' => $email];
    }
    // Fail closed: never leak a live login/verification OTP in the HTTP response on delivery failure or rate-limiting.
    $isLocalDev = strtolower(trim((string) getenv('APP_ENV'))) === 'local';
    if ($isLocalDev && $purpose !== 'login' && ($sent['provider'] ?? '') !== 'rate_limited') {
        return ['sent' => true, 'sandbox' => true, 'sandbox_code' => $code, 'email' => $email];
    }
    unset($_SESSION[$key]);
    if (($sent['provider'] ?? '') === 'rate_limited') {
        throw new MkError('Too many email requests. Please wait a while before trying again.', 429);
    }
    throw new MkError('Could not deliver the verification email right now. Please try again later.', 503);
}

/** Verify a 6-digit Email OTP code for an email address + purpose. */
function ob_email_otp_verify($rawEmail, $code, $purpose = 'login') {
    $email = strtolower(trim((string) filter_var(trim((string) $rawEmail), FILTER_VALIDATE_EMAIL)));
    if (session_status() === PHP_SESSION_NONE) session_start();
    $key = 'ob_eotp_' . $purpose;
    $rec = $_SESSION[$key] ?? null;
    $clean = preg_replace('/\D+/', '', (string) $code);
    if (!$rec || ($rec['email'] ?? '') !== $email) {
        throw new MkError('Click Get Code first to receive a 6-digit code at this email address.');
    }
    if (time() > (int) ($rec['expires'] ?? 0)) {
        unset($_SESSION[$key]);
        throw new MkError('That email code expired. Click Get Code to send a fresh one.');
    }
    if ((int) ($rec['attempts'] ?? 0) >= 5) {
        unset($_SESSION[$key]);
        throw new MkError('Too many incorrect attempts. Please request a new email code.');
    }
    if (strlen($clean) !== 6 || !password_verify($clean, (string) $rec['hash'])) {
        $_SESSION[$key]['attempts'] = ((int) $rec['attempts']) + 1;
        throw new MkError('Invalid 6-digit email verification code.');
    }
    unset($_SESSION[$key]);
    return true;
}

/** Issue a fresh email verification token + 6-digit Email OTP and send the customized branded email. */
function ob_email_send_verification($uid) {
    $u = ob_user_get($uid);
    if (!$u || empty($u['email']) || ob_is_placeholder_email($u['email'])) return null;
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    ob_user_update($uid, [
        'verification_token'   => $tokenHash,
        'verification_sent_at' => '@now',
    ]);
    if (session_status() === PHP_SESSION_NONE) session_start();
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $_SESSION['ob_eotp_verify'] = [
        'email'    => strtolower(trim((string) $u['email'])),
        'hash'     => password_hash($code, PASSWORD_DEFAULT),
        'sent_at'  => time(),
        'expires'  => time() + 600,
        'attempts' => 0,
    ];
    $link = ob_abs_url('public/verify_email.php?token=' . rawurlencode($token));
    $subject = 'Verify your email · Nuahn Seasonal Hub';
    $greet = 'Hi ' . ($u['name'] ?: 'there') . ',';
    $intro = 'Welcome to Nuahn Seasonal Hub! Enter the 6-digit verification code below on your profile page, or tap the button to confirm your email in one click.';
    $html = ob_email_template([
        'heading'   => 'Welcome to Nuahn Seasonal Hub',
        'greeting'  => $greet,
        'intro'     => $intro,
        'otp'       => $code,
        'cta_label' => 'Verify My Email Address',
        'cta_url'   => $link,
    ]);
    $text = "{$greet}\n\n{$intro}\n\n6-digit verification code: {$code}\n\nOr open this link:\n{$link}\n\n— Nuahn Seasonal Hub";
    $sent = ob_send_email($u['email'], $subject, $html, $text);
    unset($_SESSION['ob_last_verify_link'], $_SESSION['ob_last_email_otp']);
    if (empty($sent['delivered'])) {
        unset($_SESSION['ob_eotp_verify']);
        ob_user_update($uid, ['verification_token' => null]);
        return null;
    }
    return true;
}

/** Verify a user's email address from a token (hashed SHA-256 lookup with 24-hour expiry). Returns the user row or null. */
function ob_email_verify_token($token) {
    $token = strtolower(trim((string) $token));
    if ($token === '' || !preg_match('/^[a-f0-9]{32,64}$/', $token) || !ob_user_has('verification_token')) {
        return null;
    }
    $tokenHash = hash('sha256', $token);
    $st = mk_db()->prepare('SELECT * FROM `users` WHERE `verification_token` = ? LIMIT 1');
    $st->execute([$tokenHash]);
    $u = $st->fetch();
    if (!$u) return null;
    if (ob_user_has('verification_sent_at') && !empty($u['verification_sent_at'])) {
        $sentTs = strtotime((string) $u['verification_sent_at']);
        if ($sentTs !== false && (time() - $sentTs) > 86400) {
            ob_user_update($u['id'], ['verification_token' => null]);
            return null;
        }
    }
    ob_user_update($u['id'], [
        'email_verified'     => 1,
        'email_verified_at'  => '@now',
        'verification_token' => null,
    ]);
    mk_audit('email.verified', 'user', (int) $u['id'], $u['email'], (int) $u['id'], (string) ($u['role'] ?? 'client'));
    return $u;
}

/** Store a provider/client profile picture (Cloudinary when configured, otherwise local uploads/) using GD re-encoding (strips EXIF). */
function ob_avatar_store($uid, $field = 'avatar') {
    $files = mk_files($field);
    if (!$files) return null;
    $dir = __DIR__ . '/../uploads';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        $dir = sys_get_temp_dir();
    }
    $r = mk_image_reencode($files[0], $dir);
    if (function_exists('nu_cloudinary_enabled') && nu_cloudinary_enabled()) {
        nu_cloudinary_ensure_schema();
        $up = nu_cloudinary_upload($r['path'], 'avatars', 'image');
        if (!empty($up['ok']) && $up['url'] !== '') {
            @unlink($r['path']);
            ob_user_update($uid, ['photo' => $up['url']]);
            mk_audit('profile.photo', 'user', (int) $uid, 'cloudinary:' . $up['public_id'], (int) $uid, 'provider');
            return $up['url'];
        }
    }
    $fname = 'profile_' . $r['name'];
    $dest = $dir . '/' . $fname;
    if (!@rename($r['path'], $dest)) {
        $fname = $r['name'];
    }
    ob_user_update($uid, ['photo' => $fname]);
    mk_audit('profile.photo', 'user', (int) $uid, $fname, (int) $uid, 'provider');
    return $fname;
}

/** Store a private verification selfie (Cloudinary when configured, otherwise uploads/jobs/_docs/{uid}/) and update users.selfie_photo. */
function ob_selfie_store($uid, $field = 'selfie') {
    $files = mk_files($field);
    if (!$files) throw new MkError('Choose a clear selfie photo to upload.');
    $dir = mk_upload_dir('_docs/' . (int) $uid);
    $r = mk_image_reencode($files[0], $dir);
    $storedPath = '_docs/' . (int) $uid . '/' . $r['name'];
    $auditDetail = 'local';
    if (function_exists('nu_cloudinary_enabled') && nu_cloudinary_enabled()) {
        $up = nu_cloudinary_upload($r['path'], 'selfies/' . (int) $uid, 'image', true);
        if (!empty($up['ok']) && $up['url'] !== '') {
            @unlink($r['path']);
            $storedPath = $up['url'];
            $auditDetail = 'cloudinary:' . $up['public_id'];
        }
    }
    ob_user_update($uid, [
        'selfie_photo'  => $storedPath,
        'face_verified' => 'pending',
    ]);
    mk_audit('selfie.uploaded', 'user', (int) $uid, $auditDetail, (int) $uid, 'provider');
    return $storedPath;
}

/** Validate social & website URLs (matching UrbanTasker domain rules). */
function ob_validate_social_urls(array $in) {
    $out = [];
    $website = trim((string) ($in['website_url'] ?? ''));
    if ($website !== '' && $website !== 'https://' && $website !== 'http://') {
        if (!preg_match('#^https?://#i', $website)) $website = 'https://' . $website;
        $p = @parse_url($website);
        $host = strtolower((string) ($p['host'] ?? ''));
        if (!$p || !in_array(strtolower((string) ($p['scheme'] ?? '')), ['http', 'https'], true) || strpos($host, '.') === false) {
            throw new MkError('Please enter a valid Website URL.');
        }
        foreach (['facebook.com', 'instagram.com', 'homestars.com', 'tiktok.com'] as $soc) {
            if (strpos($host, $soc) !== false) {
                throw new MkError('Enter Facebook, Instagram, HomeStars, or TikTok links in their own fields — not Website.');
            }
        }
        $out['website_url'] = $website;
    } else {
        $out['website_url'] = '';
    }

    $ig = trim((string) ($in['instagram_url'] ?? ''));
    $ig = preg_replace('#^https?://(www\.)?instagram\.com/#i', '', $ig);
    $ig = ltrim($ig, '@/');
    $ig = rtrim($ig, '/');
    if ($ig !== '' && !preg_match('/^[A-Za-z0-9._]{1,40}$/', $ig)) {
        throw new MkError('Enter a valid Instagram username (letters, numbers, dots, underscores).');
    }
    $out['instagram_url'] = $ig !== '' ? 'https://instagram.com/' . $ig : '';

    $domains = [
        'facebook_url'  => ['facebook.com', 'Please enter a valid Facebook page URL.'],
        'homestars_url' => ['homestars.com', 'Please enter a valid HomeStars profile URL.'],
        'tiktok_url'    => ['tiktok.com', 'Please enter a valid TikTok profile URL.'],
    ];
    foreach ($domains as $key => [$needle, $err]) {
        $val = trim((string) ($in[$key] ?? ''));
        if ($val === '') { $out[$key] = ''; continue; }
        if (!preg_match('#^https?://#i', $val)) $val = 'https://' . $val;
        $p = @parse_url($val);
        $host = rtrim(strtolower((string) ($p['host'] ?? '')), '.');
        $hostOk = ($host === $needle) || (substr($host, -strlen('.' . $needle)) === '.' . $needle);
        if (!$p || !$hostOk) throw new MkError($err);
        $out[$key] = $val;
    }
    return $out;
}

/** Save or resubmit a Google Business / Google Reviews link (stored in users.professional_data). */
function ob_google_reviews_save($uid, $businessName, $mapsUrl, $placeId = '') {
    $u = ob_user_get($uid);
    $pd = ob_prof_data($u);
    $curStatus = (string) ($pd['google_reviews_status'] ?? '');
    if (in_array($curStatus, ['approved', 'in_review'], true) && !empty($pd['google_business_name'])) {
        throw new MkError('Your Google Business is already linked and cannot be changed once verified.');
    }
    $businessName = mk_clean($businessName, 160);
    $mapsUrl = trim((string) $mapsUrl);
    $placeId = mk_clean($placeId, 160);
    if ($businessName === '') {
        throw new MkError('Enter your Google Business name to import reviews.');
    }
    if ($mapsUrl !== '') {
        if (!preg_match('#^https?://#i', $mapsUrl)) $mapsUrl = 'https://' . $mapsUrl;
        $host = rtrim(strtolower((string) parse_url($mapsUrl, PHP_URL_HOST)), '.');
        if (!preg_match('/^(?:[a-z0-9-]+\.)*(?:google\.[a-z]{2,}(?:\.[a-z]{2})?|goo\.gl|g\.page)$/', $host)) {
            throw new MkError('Enter a valid Google Maps / Google Business URL (google.com, maps.app.goo.gl, or g.page).');
        }
    }
    ob_prof_data_merge($uid, [
        'google_business_name'         => $businessName,
        'google_maps_url'              => $mapsUrl,
        'google_place_id'              => $placeId,
        'google_reviews_status'        => 'pending',
        'google_reviews_submitted_at'  => date('Y-m-d H:i:s'),
    ]);
    mk_audit('google_reviews.submitted', 'user', (int) $uid, $businessName, (int) $uid, 'provider');
}

/** True when a provider has completed identity verification (Stripe Identity biometric check or approved staff check). */
function ob_provider_identity_verified($user, $profile = null) {
    if (is_array($profile) && (string) ($profile['chk_identity'] ?? '') === 'rejected') {
        return false;
    }
    if (is_array($user) && (string) ($user['chk_identity'] ?? '') === 'rejected') {
        return false;
    }
    if (is_array($user)) {
        if (!empty($user['identity_verified'])) return true;
        if ((string) ($user['stripe_identity_status'] ?? '') === 'verified') return true;
    }
    if (is_array($profile) && (string) ($profile['chk_identity'] ?? '') === 'ok') {
        return true;
    }
    return false;
}

/** Keep users.provider_status / verification_status / identity_verified in sync with contractor_profiles. */
function ob_sync_provider_status($uid, $vettingStatus, array $checks = []) {
    $provMap = [
        'draft'             => 'pending',
        'pending'           => 'pending',
        'in_review'         => 'pending',
        'changes_requested' => 'pending',
        'approved'          => 'active',
        'rejected'          => 'suspended',
    ];
    $fields = [
        'verification_status' => $vettingStatus,
        'provider_status'     => $provMap[$vettingStatus] ?? 'pending',
    ];
    if (isset($checks['chk_identity'])) {
        if ($checks['chk_identity'] === 'ok') {
            $fields['identity_verified'] = 1;
        } elseif ($checks['chk_identity'] === 'rejected') {
            $fields['identity_verified'] = 0;
            $fields['face_verified'] = 'failed';
            $fields['stripe_identity_status'] = 'revoked';
        } else {
            // Preserve Stripe Identity verified status if staff only changed non-identity checks
            $cur = ob_user_get($uid);
            $stripeOk = is_array($cur) && (string) ($cur['stripe_identity_status'] ?? '') === 'verified';
            $fields['identity_verified'] = $stripeOk ? 1 : 0;
        }
    }
    ob_user_update($uid, $fields);
}

/** Find a user by email address (case-insensitive, excludes placeholder phone emails). */
function ob_find_user_by_email($rawEmail) {
    $email = strtolower(trim((string) filter_var(trim((string) $rawEmail), FILTER_VALIDATE_EMAIL)));
    if ($email === '' || ob_is_placeholder_email($email)) return null;
    $st = mk_db()->prepare('SELECT * FROM `users` WHERE LOWER(`email`) = ? LIMIT 1');
    $st->execute([$email]);
    return $st->fetch() ?: null;
}

/** Find a user by normalized phone number (supports +1XXXXXXXXXX or raw 10-digit formats). */
function ob_find_user_by_phone($phoneE164) {
    if (!ob_user_has('phone')) return null;
    $digits10 = preg_replace('/\D+/', '', $phoneE164);
    if (strlen($digits10) === 11 && $digits10[0] === '1') $digits10 = substr($digits10, 1);
    $st = mk_db()->prepare("SELECT * FROM `users` WHERE `phone` = ? OR REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`phone`, '+1', ''), '-', ''), ' ', ''), '(', ''), ')', '') = ? LIMIT 1");
    $st->execute([$phoneE164, $digits10]);
    return $st->fetch() ?: null;
}

/** Compute provider verification checklist summary (5 pillars matching UrbanTasker's hub). */
function ob_verification_summary($user, $profile) {
    $pd = ob_prof_data($user);
    $trades = $profile ? mk_trades($profile) : [];
    $needsLicence = in_array('mobile-mechanics', $trades, true);
    $emailOk = !empty($user['email_verified']);
    $phoneOk = !empty($user['phone_verified']);
    $contactOk = $emailOk && $phoneOk;
    $idStatus = ob_provider_identity_verified($user, $profile)
        ? 'ok'
        : (string) ($profile['chk_identity'] ?? 'missing');
    $insStatus = (string) ($profile['chk_insurance'] ?? 'missing');
    $licStatus = (string) ($profile['chk_licence'] ?? ($needsLicence ? 'missing' : 'na'));
    $grStatus = (string) ($pd['google_reviews_status'] ?? '');

    $requiredDone = 0;
    $requiredTotal = 2 + ($needsLicence ? 1 : 0); // ID + Insurance (+ Licence for mechanics)
    if (in_array($idStatus, ['review', 'ok'], true)) $requiredDone++;
    if (in_array($insStatus, ['review', 'ok'], true)) $requiredDone++;
    if ($needsLicence && in_array($licStatus, ['review', 'ok'], true)) $requiredDone++;

    return [
        'email_ok'       => $emailOk,
        'phone_ok'       => $phoneOk,
        'contact_ok'     => $contactOk,
        'id_status'      => $idStatus,
        'ins_status'     => $insStatus,
        'lic_status'     => $licStatus,
        'needs_licence'  => $needsLicence,
        'gr_status'      => $grStatus,
        'required_done'  => $requiredDone,
        'required_total' => $requiredTotal,
        'pct'            => $requiredTotal > 0 ? (int) round(($requiredDone / $requiredTotal) * 100) : 100,
    ];
}

/** Validate and normalize a 6-character Canadian postal code (returns e.g. "T5J 0N3" or '' if empty). */
function ob_postal_normalize($raw) {
    $clean = strtoupper(preg_replace('/\s+/', '', trim((string) $raw)));
    if ($clean === '') return '';
    if (!preg_match('/^[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z]\d[ABCEGHJ-NPRSTV-Z]\d$/', $clean)) {
        throw new MkError('Enter a valid 6-character Canadian postal code (e.g. T5J 0N3).');
    }
    return substr($clean, 0, 3) . ' ' . substr($clean, 3, 3);
}

/** True when a client signed up via SMS OTP without providing a real email address yet. */
function ob_is_placeholder_email($email) {
    return (bool) preg_match('/^phone_\d+@phone\.nuahn\.local$/i', trim((string) $email));
}

/**
 * Compute progressive non-blocking verification state for a client/customer account.
 * Mirrors UrbanTasker's non-blocking pending status labels while keeping task posting frictionless.
 */
function ob_client_verification_status($user) {
    $email = trim((string) ($user['email'] ?? ''));
    $hasRealEmail = $email !== '' && !ob_is_placeholder_email($email);
    $emailOk = $hasRealEmail && !empty($user['email_verified']);
    $phoneOk = !empty($user['phone_verified']) && trim((string) ($user['phone'] ?? '')) !== '';
    $pendingCount = ($emailOk ? 0 : 1) + ($phoneOk ? 0 : 1);

    if (!$emailOk && !$phoneOk) {
        $label = $hasRealEmail ? 'Email and phone verification pending' : 'Add your email & verify phone (optional)';
    } elseif (!$emailOk) {
        $label = $hasRealEmail ? 'Email verification pending' : 'Add an email address for receipts';
    } elseif (!$phoneOk) {
        $label = 'Phone verification pending (optional)';
    } else {
        $label = '';
    }

    return [
        'has_real_email' => $hasRealEmail,
        'email_ok'       => $emailOk,
        'phone_ok'       => $phoneOk,
        'pending_count'  => $pendingCount,
        'label'          => $label,
    ];
}

// ---------- Password Reset (Forgot Password & Reset Password) ----------

/** Idempotently create the `password_resets` table on first use. */
function ob_ensure_password_resets_table() {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        mk_db()->exec("CREATE TABLE IF NOT EXISTS `password_resets` (
            `id` int NOT NULL AUTO_INCREMENT,
            `user_id` int NOT NULL,
            `email` varchar(190) COLLATE utf8mb4_unicode_ci NOT NULL,
            `token_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
            `expires_at` datetime NOT NULL,
            `used_at` datetime DEFAULT NULL,
            `ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_token_hash` (`token_hash`),
            KEY `idx_user_expires` (`user_id`, `expires_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        error_log('ob_ensure_password_resets_table: ' . $e->getMessage());
    }
}

/** Validate strong password requirements (returns array of human error strings; empty = valid). */
function ob_password_validate($pw) {
    $pw = (string) $pw;
    $errors = [];
    if (strlen($pw) < 8) $errors[] = 'At least 8 characters long.';
    if (!preg_match('/[A-Z]/', $pw)) $errors[] = 'At least one uppercase letter.';
    if (!preg_match('/[a-z]/', $pw)) $errors[] = 'At least one lowercase letter.';
    if (!preg_match('/[0-9]/', $pw)) $errors[] = 'At least one number.';
    if (!preg_match('/[\W_]/', $pw)) $errors[] = 'At least one symbol (e.g. ! @ # $ %).';
    return $errors;
}

/**
 * Create a 30-minute single-use password reset link and email it to the user.
 * Never reveals whether an email exists when live email delivery is active.
 */
function ob_password_reset_request($rawEmail, $isStaffPortal = false) {
    $email = strtolower(trim((string) filter_var(trim((string) $rawEmail), FILTER_VALIDATE_EMAIL)));
    if ($email === '' || ob_is_placeholder_email($email)) {
        throw new MkError('Enter a valid email address.');
    }
    ob_ensure_password_resets_table();
    $db = mk_db();

    $user = ob_find_user_by_email($email);
    if ($user && $isStaffPortal && !in_array($user['role'] ?? '', ['manager', 'admin', 'superadmin'], true)) {
        $user = null;
    }
    if (!$user || ($user['status'] ?? 'active') === 'suspended') {
        return ['sent' => true, 'delivered' => true, 'preview_url' => null];
    }

    // Rate-limit: max 1 reset email every 30 seconds per account
    $recent = $db->prepare('SELECT COUNT(*) FROM `password_resets` WHERE `user_id` = ? AND `created_at` > DATE_SUB(NOW(), INTERVAL 30 SECOND)');
    $recent->execute([(int) $user['id']]);
    if ((int) $recent->fetchColumn() > 0) {
        throw new MkError('Please wait 30 seconds before requesting another reset link.');
    }

    // Invalidate older unused tokens for this user
    $db->prepare('UPDATE `password_resets` SET `used_at` = NOW() WHERE `user_id` = ? AND `used_at` IS NULL')->execute([(int) $user['id']]);

    $rawToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $ins = $db->prepare('INSERT INTO `password_resets` (`user_id`, `email`, `token_hash`, `expires_at`, `ip`) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE), ?)');
    $ins->execute([(int) $user['id'], $email, $tokenHash, mk_ip()]);

    $path = 'public/reset_password.php?token=' . rawurlencode($rawToken) . ($isStaffPortal ? '&portal=admin' : '');
    $resetUrl = ob_abs_url($path);
    $greet = 'Hi ' . ($user['name'] ?: 'there') . ',';
    $intro = 'We received a request to reset the password for your Nuahn Seasonal Hub account. Tap the button below within the next 30 minutes to choose a new password.';
    $html = ob_email_template([
        'heading'   => 'Reset your password',
        'greeting'  => $greet,
        'intro'     => $intro,
        'cta_label' => 'Choose a New Password',
        'cta_url'   => $resetUrl,
        'footnote'  => 'This link expires in 30 minutes and can only be used once. If you didn’t request a password reset, you can safely ignore this email — your password will remain unchanged.',
    ]);
    $text = "{$greet}\n\n{$intro}\n\nReset your password:\n{$resetUrl}\n\n(Expires in 30 minutes)\n\n— Nuahn Seasonal Hub";

    $sent = ob_send_email($email, 'Reset your password · Nuahn Seasonal Hub', $html, $text);
    if (empty($sent['delivered'])) {
        // Invalidate the undelivered token immediately and never return preview_url to HTTP callers.
        $db->prepare('UPDATE `password_resets` SET `used_at` = NOW() WHERE `token_hash` = ?')->execute([$tokenHash]);
        mk_audit('password.reset_failed', 'user', (int) $user['id'], $email . ' (' . ($sent['provider'] ?? 'error') . ')', (int) $user['id'], (string) ($user['role'] ?? 'client'));
        if (($sent['provider'] ?? '') === 'rate_limited') {
            throw new MkError('Too many reset requests right now. Please try again later.', 429);
        }
        throw new MkError('Could not deliver the reset email right now. Please try again later.', 503);
    }
    mk_audit('password.reset_requested', 'user', (int) $user['id'], $email . ' (emailed)', (int) $user['id'], (string) ($user['role'] ?? 'client'));

    return [
        'sent'        => true,
        'delivered'   => true,
        'preview_url' => null,
    ];
}

/** Look up an active, unexpired password reset record + user by raw 64-hex token. */
function ob_password_reset_lookup($rawToken) {
    $tok = strtolower(trim((string) $rawToken));
    if (!preg_match('/^[a-f0-9]{64}$/', $tok)) return null;
    ob_ensure_password_resets_table();
    $hash = hash('sha256', $tok);
    $st = mk_db()->prepare('SELECT pr.id AS reset_id, pr.user_id, pr.email AS reset_email, u.name, u.email, u.role, u.status
        FROM `password_resets` pr
        JOIN `users` u ON u.id = pr.user_id
        WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()
        LIMIT 1');
    $st->execute([$hash]);
    $row = $st->fetch();
    if (!$row || ($row['status'] ?? 'active') === 'suspended') return null;
    return $row;
}

/** Complete a password reset using a valid token and strong new password. */
function ob_password_reset_complete($rawToken, $newPassword, $confirmPassword) {
    $rec = ob_password_reset_lookup($rawToken);
    if (!$rec) {
        throw new MkError('This password reset link is invalid or has expired. Please request a fresh link.');
    }
    if ((string) $newPassword !== (string) $confirmPassword) {
        throw new MkError('Passwords do not match.');
    }
    $errs = ob_password_validate($newPassword);
    if ($errs) {
        throw new MkError('Password requirements: ' . implode(' ', $errs));
    }
    $db = mk_db();
    $hashed = password_hash((string) $newPassword, PASSWORD_DEFAULT);
    $db->prepare('UPDATE `users` SET `password` = ? WHERE `id` = ?')->execute([$hashed, (int) $rec['user_id']]);
    $db->prepare('UPDATE `password_resets` SET `used_at` = NOW() WHERE `user_id` = ? AND `used_at` IS NULL')->execute([(int) $rec['user_id']]);
    mk_audit('password.reset_completed', 'user', (int) $rec['user_id'], $rec['email'], (int) $rec['user_id'], (string) ($rec['role'] ?? 'client'));
    return $rec;
}


