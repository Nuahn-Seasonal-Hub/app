<?php
// Run: php tests/stripe_identity_test.php
// Standalone unit & security tests for Stripe Identity provider verification (no DB or network required).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

if (session_status() === PHP_SESSION_NONE) {
    $_SESSION = [];
}

require_once __DIR__ . '/../services/StripeIdentityService.php';

$pass = 0;
$fail = 0;
function idv_check(string $name, bool $cond, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  PASS $name\n";
    } else {
        $fail++;
        echo "  FAIL $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

echo "== StripeIdentityService Configuration & Guards\n";
putenv('APP_ENV=local');
$svcTest = new StripeIdentityService('sk_test_1234567890');
idv_check('accepts sk_test_ in local env', $svcTest->isConfigured() && $svcTest->isTestMode());

putenv('APP_ENV=production');
idv_check('rejects sk_test_ in production env', !$svcTest->isConfigured());
$svcLive = new StripeIdentityService('sk_live_1234567890');
idv_check('accepts sk_live_ in production env', $svcLive->isConfigured() && !$svcLive->isTestMode());
putenv('APP_ENV=local');

$svcEmpty = new StripeIdentityService('');
idv_check('rejects empty key', !$svcEmpty->isConfigured());

idv_check('isSafeHostedUrl accepts verify.stripe.com', StripeIdentityService::isSafeHostedUrl('https://verify.stripe.com/start/live_abc123'));
idv_check('isSafeHostedUrl rejects evil domain', !StripeIdentityService::isSafeHostedUrl('https://verify.stripe.com.evil.example/start'));
idv_check('isSafeHostedUrl rejects http scheme', !StripeIdentityService::isSafeHostedUrl('http://verify.stripe.com/start/abc'));
idv_check('isValidSessionId accepts vs_ id', StripeIdentityService::isValidSessionId('vs_1QxyzABC123456789'));
idv_check('isValidSessionId rejects path traversal', !StripeIdentityService::isValidSessionId('vs_../payment_intents/pi_1'));

echo "== Create & Retrieve VerificationSession (Mock Transport)\n";
$calls = [];
$mockTx = function (string $method, string $path, array $params, ?string $idem) use (&$calls) {
    $calls[] = [$method, $path, $params, $idem];
    if ($method === 'POST' && $path === '/identity/verification_sessions') {
        if (($params['return_url'] ?? '') === 'https://evil-redirect-test') {
            return [200, ['id' => 'vs_1EvilUrlTest12345', 'status' => 'requires_input', 'url' => 'https://phish.example/steal']];
        }
        return [200, [
            'id'            => 'vs_1TestSession9999',
            'status'        => 'requires_input',
            'url'           => 'https://verify.stripe.com/start/test_YWNjdF8xMjM',
            'client_secret' => 'vs_1TestSession9999_secret_abc',
        ]];
    }
    if ($method === 'GET' && $path === '/identity/verification_sessions/vs_1TestSession9999') {
        return [200, [
            'id'       => 'vs_1TestSession9999',
            'status'   => 'verified',
            'metadata' => ['user_id' => '42'],
        ]];
    }
    return [400, ['error' => ['message' => 'Unexpected mock request']]];
};

$svc = new StripeIdentityService('sk_test_dummy', $mockTx);
$res = $svc->createVerificationSession(42, 'https://nuahnseasonalhub.com/public/contractor_setup.php?tab=identity&identity_return=1', [
    'email'           => 'pro@example.ca',
    'idempotency_key' => 'idv-42-test1',
]);

idv_check('createVerificationSession succeeds with hosted URL', !empty($res['ok']) && $res['id'] === 'vs_1TestSession9999' && strpos($res['url'], 'https://verify.stripe.com/') === 0);
idv_check('sends document type with live capture & biometric selfie match',
    ($calls[0][2]['type'] ?? '') === 'document'
    && ($calls[0][2]['options[document][require_live_capture]'] ?? '') === 'true'
    && ($calls[0][2]['options[document][require_matching_selfie]'] ?? '') === 'true'
);
idv_check('restricts IDs to driving_license, passport, id_card',
    ($calls[0][2]['options[document][allowed_types][0]'] ?? '') === 'driving_license'
    && ($calls[0][2]['options[document][allowed_types][1]'] ?? '') === 'passport'
    && ($calls[0][2]['options[document][allowed_types][2]'] ?? '') === 'id_card'
);
idv_check('attaches user_id metadata, email, and idempotency key',
    ($calls[0][2]['metadata[user_id]'] ?? '') === '42'
    && ($calls[0][2]['provided_details[email]'] ?? '') === 'pro@example.ca'
    && $calls[0][3] === 'idv-42-test1'
);

$resPlaceholder = $svc->createVerificationSession(43, 'https://nuahnseasonalhub.com/return', ['email' => 'phone_7805551234@phone.nuahn.local']);
idv_check('omits placeholder @phone.nuahn.local email', !isset($calls[1][2]['provided_details[email]']));

$resEvil = $svc->createVerificationSession(44, 'https://evil-redirect-test');
idv_check('blocks unsafe non-Stripe hosted redirect URL', empty($resEvil['ok']));

$ret = $svc->retrieveVerificationSession('vs_1TestSession9999');
idv_check('retrieveVerificationSession returns verified session', !empty($ret['ok']) && ($ret['session']['status'] ?? '') === 'verified');

$retBad = $svc->retrieveVerificationSession('../../payment_intents/pi_1');
idv_check('retrieveVerificationSession blocks malformed session id', empty($retBad['ok']));

echo "== Error Formatting & Webhook Secrets\n";
$errMismatch = StripeIdentityService::formatLastError(['code' => 'selfie_face_mismatch', 'reason' => 'internal']);
idv_check('formats selfie_face_mismatch cleanly', stripos($errMismatch, 'live selfie') !== false);
$errXss = StripeIdentityService::formatLastError(['code' => 'unknown_err', 'reason' => '<script>alert(1)</script>Blurry photo']);
idv_check('strips HTML from unknown Stripe error reason', strpos($errXss, '<script>') === false && strpos($errXss, 'Blurry photo') !== false);

$body = '{"id":"evt_idv_1","type":"identity.verification_session.verified"}';
$now = 1700000000;
$idvSec = 'whsec_identity_only_secret';
$sig = hash_hmac('sha256', $now . '.' . $body, $idvSec);
idv_check('separate Stripe Identity webhook secret verifies HMAC signature', StripeProvider::verifySignature($body, "t=$now,v1=$sig", $idvSec, 300, $now));

echo "== Wiring & Static Invariants\n";
$whSrc = (string) file_get_contents(__DIR__ . '/../public/stripe_webhook.php');
idv_check('stripe_webhook handles identity.verification_session.verified', strpos($whSrc, "case 'identity.verification_session.verified':") !== false);
idv_check('stripe_webhook handles identity.verification_session.requires_input', strpos($whSrc, "case 'identity.verification_session.requires_input':") !== false);
idv_check('stripe_webhook supports identity_webhook fallback secret', strpos($whSrc, "identity_webhook") !== false);

$obActSrc = (string) file_get_contents(__DIR__ . '/../actions/onboarding.php');
idv_check('actions/onboarding enforces biometric_consent before starting Stripe Identity', strpos($obActSrc, "case 'stripe_identity_start':") !== false && strpos($obActSrc, "biometric_consent") !== false);

$coreSrc = (string) file_get_contents(__DIR__ . '/../includes/marketplace/core.php');
idv_check('mk_contractor_card emits id_checked badge for verified providers', strpos($coreSrc, "\$badges[] = 'id_checked'") !== false);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
