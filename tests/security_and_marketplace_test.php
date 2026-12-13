<?php
// Run: php tests/security_and_marketplace_test.php
// Standalone CLI unit & security regression tests (no database or network required).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$pass = 0;
$fail = 0;
function t_check(string $name, bool $cond, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  PASS $name\n";
    } else {
        $fail++;
        echo "  FAIL $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

// Stub minimal session / globals so libraries can be tested without live DB
if (session_status() === PHP_SESSION_NONE) {
    $_SESSION = [];
}

// 1. Load core helpers & CSRF
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../includes/marketplace/core.php';
require_once __DIR__ . '/../includes/marketplace/payments.php';
require_once __DIR__ . '/../includes/settings.php';
require_once __DIR__ . '/../includes/cloudinary.php';
require_once __DIR__ . '/../includes/weather.php';
require_once __DIR__ . '/../services/FaceVerificationService.php';

// 2. Unified CSRF session key check
echo "== CSRF & Session Helpers\n";
$tok = csrf_token();
t_check('csrf_token writes to unified mk_csrf key', !empty($_SESSION['mk_csrf']) && $_SESSION['mk_csrf'] === $tok);
t_check('csrf_validate accepts valid token', csrf_validate($tok));
t_check('csrf_validate rejects wrong token', !csrf_validate('bad_token'));
t_check('csrf_validate rejects empty token', !csrf_validate(''));
$uiSrc = (string) file_get_contents(__DIR__ . '/../includes/ui.php');
t_check('includes/ui.php defines nu_csrf_token()', strpos($uiSrc, 'function nu_csrf_token(') !== false);

// 3. Marketplace money math (integer cents) & state graph
echo "== Marketplace Money Math & State Graph\n";
$splitStd = mk_split(100.00, 12.0);
t_check('mk_split 12% on $100.00', (float) $splitStd['commission'] === 12.0 && (float) $splitStd['payout'] === 88.0, json_encode($splitStd));
$splitPrem = mk_split(100.00, MK_PREMIUM_COMMISSION_PCT);
t_check('mk_split 15% Premium on $100.00', (float) $splitPrem['commission'] === 15.0 && (float) $splitPrem['payout'] === 85.0, json_encode($splitPrem));
$splitOdd = mk_split(33.33, 12.0);
t_check('mk_split preserves exact cent sum on $33.33', abs(($splitOdd['commission'] + $splitOdd['payout']) - 33.33) < 0.0001, json_encode($splitOdd));
[$gst, $pst] = mk_tax(85.00);
t_check('mk_tax computes 5% GST in cents', (float) $gst === 4.25 && (float) $pst === 0.0, json_encode([$gst, $pst]));

$graph = mk_state_graph();
t_check('state graph allows paused -> arrived (before-photo resume)', in_array('arrived', $graph['paused'] ?? [], true));
t_check('state graph allows paused -> in_progress', in_array('in_progress', $graph['paused'] ?? [], true));
t_check('state graph does not allow open_for_bids -> approved', !in_array('approved', $graph['open_for_bids'] ?? [], true));

// 4. Payment mode fail-closed & StripeProvider status fields
echo "== Payment Mode & StripeProvider Hardening\n";
$expectPayThrow = function (callable $fn): bool {
    try { $fn(); return false; } catch (MkError $e) { return true; }
};
putenv('STRIPE_SECRET_KEY=');
putenv('STRIPE_PUBLISHABLE_KEY=');
putenv('NUAHN_PAYMENTS=stripe');
putenv('APP_ENV=local');
mk_pay_config(true);
t_check('mk_pay_mode throws MkError when NUAHN_PAYMENTS=stripe without keys', $expectPayThrow('mk_pay_mode'));

putenv('NUAHN_PAYMENTS=');
putenv('APP_ENV=production');
mk_pay_config(true);
t_check('mk_pay_mode throws MkError in production without Stripe keys', $expectPayThrow('mk_pay_mode'));

putenv('STRIPE_SECRET_KEY=sk_test_123');
putenv('STRIPE_PUBLISHABLE_KEY=pk_test_123');
mk_pay_config(true);
t_check('mk_pay_mode blocks test keys in production', $expectPayThrow('mk_pay_mode'));

putenv('STRIPE_SECRET_KEY=sk_live_123');
putenv('STRIPE_PUBLISHABLE_KEY=pk_live_123');
mk_pay_config(true);
t_check('mk_pay_mode allows live keys in production', mk_pay_mode() === 'stripe', mk_pay_mode());

putenv('APP_ENV=local');
putenv('STRIPE_SECRET_KEY=');
putenv('STRIPE_PUBLISHABLE_KEY=');
putenv('NUAHN_PAYMENTS=');
mk_pay_config(true);
t_check('mk_pay_mode falls back to sandbox in local dev', mk_pay_mode() === 'sandbox', mk_pay_mode());

$mockTx = function ($method, $path, $params, $idem) {
    if ($path === '/payment_intents/pi_chk' && $method === 'GET') {
        return [200, ['status' => 'requires_capture', 'amount_capturable' => 8925, 'amount' => 8925, 'currency' => 'cad']];
    }
    return [400, ['error' => ['message' => 'unexpected']]];
};
$sp = new StripeProvider('sk_test_x', 'pk_test_x', $mockTx);
$st = $sp->status('pi_chk');
t_check('StripeProvider::status returns amount_capturable & currency',
    $st['status'] === 'authorized' && $st['amount_capturable'] === 8925 && strtolower((string) $st['currency']) === 'cad',
    json_encode($st)
);

// 5. Encrypted settings at rest (libsodium AEAD)
echo "== Encrypted Settings (AEAD)\n";
if (function_exists('sodium_crypto_secretbox')) {
    putenv('NUAHN_APP_KEY=unit-test-secret-key-2026');
    $enc = nu_setting_encrypt('sk_live_very_secret_value');
    t_check('nu_setting_encrypt produces enc:v1: ciphertext', strpos($enc, 'enc:v1:') === 0 && strpos($enc, 'sk_live') === false);
    t_check('nu_setting_decrypt recovers original plaintext', nu_setting_decrypt($enc) === 'sk_live_very_secret_value');
    t_check('nu_setting_decrypt passes legacy plaintext through unchanged', nu_setting_decrypt('plain_val') === 'plain_val');
    putenv('NUAHN_APP_KEY=');
} else {
    echo "  SKIP sodium extension not loaded in CLI PHP\n";
}

// 6. Cloudinary URL & path traversal hardening
echo "== Cloudinary & Media Security\n";
t_check('nu_is_remote_url accepts https://', nu_is_remote_url('https://res.cloudinary.com/demo/image/upload/a.jpg'));
t_check('nu_is_remote_url rejects http://', !nu_is_remote_url('http://res.cloudinary.com/demo/image/upload/a.jpg'));
t_check('nu_is_remote_url rejects local relative path', !nu_is_remote_url('jobs/12/before.jpg'));
t_check('nu_upload_exists rejects path traversal', !nu_upload_exists('../../config/init.php'));

putenv('CLOUDINARY_CLOUD_NAME=demo_cloud');
putenv('CLOUDINARY_API_KEY=12345');
putenv('CLOUDINARY_API_SECRET=my_api_secret');
$signed = nu_cloudinary_signed_url('https://res.cloudinary.com/demo_cloud/image/authenticated/v1700000000/nuahn/evidence/12/doc.jpg');
t_check('nu_cloudinary_signed_url adds s--SIGNATURE-- segment for authenticated assets',
    (bool) preg_match('#/image/authenticated/s--[A-Za-z0-9_-]{8}--/(?:v\d+/)?nuahn/evidence/12/doc\.jpg$#', $signed),
    $signed
);
putenv('CLOUDINARY_CLOUD_NAME=');
putenv('CLOUDINARY_API_KEY=');
putenv('CLOUDINARY_API_SECRET=');

// 7. Weather city XSS sanitization
echo "== Weather Input Sanitization\n";
$dirtyCity = 'Edmonton</script><img src=x onerror=alert(1)>';
$cleanCity = nu_wx_clean_city($dirtyCity);
t_check('nu_wx_clean_city strips script/HTML injection', strpos($cleanCity, '<') === false && strpos($cleanCity, '>') === false && strpos($cleanCity, 'Edmonton') === 0, $cleanCity);

// 8. Azure Face SSRF protection
echo "== Azure Face SSRF Guard\n";
putenv('AZURE_FACE_ENDPOINT=https://169.254.169.254/latest/meta-data');
putenv('AZURE_FACE_KEY=test-key');
$badSvc = new FaceVerificationService();
t_check('FaceVerificationService blocks non-Azure SSRF endpoint', !$badSvc->isConfigured());

putenv('AZURE_FACE_ENDPOINT=https://nuahn-face.cognitiveservices.azure.com');
putenv('AZURE_FACE_KEY=test-key');
$goodSvc = new FaceVerificationService();
t_check('FaceVerificationService accepts valid *.cognitiveservices.azure.com endpoint', $goodSvc->isConfigured());
putenv('AZURE_FACE_ENDPOINT=');
putenv('AZURE_FACE_KEY=');

// 9. Trusted proxy IP & app URL host-header guards (defined in config/init.php helpers — test via isolated parse)
echo "== Host Header & Proxy IP Guard Verification\n";
$initSrc = (string) file_get_contents(__DIR__ . '/../config/init.php');
t_check('init.php defines nu_trusted_client_ip', strpos($initSrc, 'function nu_trusted_client_ip(') !== false);
t_check('init.php defines nu_app_url', strpos($initSrc, 'function nu_app_url(') !== false);
t_check('init.php configures UTC timezone', strpos($initSrc, "date_default_timezone_set('UTC')") !== false);
t_check('init.php enables session.use_strict_mode', strpos($initSrc, 'session.use_strict_mode') !== false);

// 10. Static security invariants across codebase
echo "== Codebase Security Invariants\n";
$obSrc = (string) file_get_contents(__DIR__ . '/../includes/onboarding.php');
t_check('onboarding.php never populates a non-null preview_url', !preg_match("/'preview_url'\s*=>\s+(?!null\b)/", $obSrc));
t_check('onboarding.php never assigns ob_last_verify_link', !preg_match("/\\\$_SESSION\['ob_last_verify_link'\]\s*=/", $obSrc));
t_check('onboarding.php never assigns ob_last_email_otp', !preg_match("/\\\$_SESSION\['ob_last_email_otp'\]\s*=/", $obSrc));

$jobsSrc = (string) file_get_contents(__DIR__ . '/../includes/marketplace/jobs.php');
t_check('marketplace/jobs.php uses professional_data (not broken profile_data)', strpos($jobsSrc, 'profile_data') === false && strpos($jobsSrc, 'professional_data') !== false);

$dbSql = (string) file_get_contents(__DIR__ . '/../database/nuahseasonalapp_db.sql');
t_check('base schema SQL has zero INSERT INTO rows', stripos($dbSql, 'INSERT INTO') === false);
t_check('base schema SQL has zero MyISAM tables', stripos($dbSql, 'MyISAM') === false);

$htaccess = (string) file_get_contents(__DIR__ . '/../.htaccess');
t_check('root .htaccess exists and denies dotfiles/internal dirs', strpos($htaccess, 'Options -Indexes') !== false && strpos($htaccess, 'Content-Security-Policy') !== false);

$uploadsHt = (string) file_get_contents(__DIR__ . '/../uploads/.htaccess');
t_check('uploads/.htaccess blocks SVG/HTML/JS execution', strpos($uploadsHt, 'svg') !== false && strpos($uploadsHt, 'nosniff') !== false);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
