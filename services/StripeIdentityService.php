<?php
declare(strict_types=1);

// services/StripeIdentityService.php — Stripe Identity biometric ID + live selfie verification helper.
// Uses direct HTTPS cURL against https://api.stripe.com/v1 (no Composer dependency) and reads credentials
// from mk_pay_config() (env STRIPE_SECRET_KEY / STRIPE_IDENTITY_WEBHOOK_SECRET / STRIPE_WEBHOOK_SECRET
// or DB app_settings / config/payments.local.php). $transport is injectable for offline unit tests.

require_once __DIR__ . '/../includes/marketplace/payments.php';

class StripeIdentityService
{
    private string $secret = '';
    private string $webhookSecret = '';
    private string $identityWebhookSecret = '';
    /** @var callable|null */
    private $transport = null;

    public function __construct(?string $secret = null, ?callable $transport = null, ?string $identityWebhookSecret = null)
    {
        $cfg = mk_pay_config();
        $this->secret = trim($secret !== null ? $secret : (string) ($cfg['secret'] ?? ''));
        $this->webhookSecret = trim((string) ($cfg['webhook'] ?? ''));
        $this->identityWebhookSecret = trim($identityWebhookSecret !== null ? $identityWebhookSecret : (string) ($cfg['identity_webhook'] ?? ''));
        $this->transport = $transport;
    }

    /** True when a valid Stripe secret key is configured (enforces live key in APP_ENV=production). */
    public function isConfigured(): bool
    {
        $isProd = strtolower(trim((string) getenv('APP_ENV'))) === 'production';
        if ($isProd) {
            return (bool) preg_match('/^(sk|rk)_live_/', $this->secret);
        }
        return (bool) preg_match('/^(sk|rk)_(test|live)_/', $this->secret);
    }

    public function isTestMode(): bool
    {
        return (bool) preg_match('/^(sk|rk)_test_/', $this->secret);
    }

    /** All configured webhook signing secrets that may validly sign Stripe Identity webhooks. */
    public function webhookSecrets(): array
    {
        $secrets = [];
        if ($this->identityWebhookSecret !== '') {
            $secrets[] = $this->identityWebhookSecret;
        }
        if ($this->webhookSecret !== '' && $this->webhookSecret !== $this->identityWebhookSecret) {
            $secrets[] = $this->webhookSecret;
        }
        return $secrets;
    }

    /** Validate that a Stripe hosted verification URL points strictly to https://verify.stripe.com/... */
    public static function isSafeHostedUrl(string $url): bool
    {
        return (bool) preg_match('#^https://verify\.stripe\.com/[^\s<>"]+$#i', trim($url));
    }

    /** Validate Stripe VerificationSession id format (vs_...) before calling the API. */
    public static function isValidSessionId(string $sessionId): bool
    {
        return (bool) preg_match('/^vs_[A-Za-z0-9_]{8,120}$/', trim($sessionId));
    }

    private function call(string $method, string $path, array $params = [], ?string $idem = null): array
    {
        if ($this->transport !== null) {
            return (array) call_user_func($this->transport, $method, $path, $params, $idem);
        }
        $ch = curl_init('https://api.stripe.com/v1' . $path);
        $headers = [
            'Authorization: Bearer ' . $this->secret,
            'Stripe-Version: 2024-06-20',
        ];
        if ($idem !== null && $idem !== '') {
            $headers[] = 'Idempotency-Key: ' . $idem;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return [$code, is_array($decoded) ? $decoded : []];
    }

    private function apiError(array $body): string
    {
        $msg = trim((string) ($body['error']['message'] ?? ''));
        return $msg !== '' ? $msg : 'Stripe Identity could not process the verification request right now.';
    }

    /**
     * Create a Stripe Identity VerificationSession requiring a live government ID capture
     * and biometric matching selfie (liveness + facial match).
     *
     * @return array{ok:bool, id?:string, url?:string, status?:string, client_secret?:string, message?:string}
     */
    public function createVerificationSession(int $userId, string $returnUrl, array $opts = []): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'Stripe Identity is not configured yet.'];
        }
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'Invalid provider account.'];
        }

        $params = [
            'type'                                           => 'document',
            'return_url'                                     => $returnUrl,
            'client_reference_id'                            => 'provider_' . $userId,
            'metadata[user_id]'                              => (string) $userId,
            'metadata[role]'                                 => 'provider',
            'metadata[app]'                                  => 'nuahn_seasonal_hub',
            'options[document][require_live_capture]'        => 'true',
            'options[document][require_matching_selfie]'     => 'true',
            'options[document][require_id_number]'           => 'false',
            'options[document][allowed_types][0]'            => 'driving_license',
            'options[document][allowed_types][1]'            => 'passport',
            'options[document][allowed_types][2]'            => 'id_card',
        ];

        $email = trim((string) ($opts['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && stripos($email, '@phone.nuahn.local') === false) {
            $params['provided_details[email]'] = $email;
        }

        $idem = trim((string) ($opts['idempotency_key'] ?? ''));
        if ($idem === '') {
            $bucket = (int) floor(time() / 60);
            $idem = 'idv-' . $userId . '-' . $bucket;
        }

        [$code, $body] = $this->call('POST', '/identity/verification_sessions', $params, $idem);
        if ($code >= 200 && $code < 300 && !empty($body['id']) && !empty($body['url']) && self::isSafeHostedUrl((string) $body['url'])) {
            return [
                'ok'            => true,
                'id'            => (string) $body['id'],
                'url'           => (string) $body['url'],
                'status'        => (string) ($body['status'] ?? 'requires_input'),
                'client_secret' => (string) ($body['client_secret'] ?? ''),
            ];
        }

        return ['ok' => false, 'message' => $this->apiError($body)];
    }

    /**
     * Retrieve a Stripe Identity VerificationSession by ID (vs_...) to check latest status.
     *
     * @return array{ok:bool, session?:array, message?:string}
     */
    public function retrieveVerificationSession(string $sessionId): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'Stripe Identity is not configured yet.'];
        }
        $cleanId = trim($sessionId);
        if (!self::isValidSessionId($cleanId)) {
            return ['ok' => false, 'message' => 'Invalid verification session reference.'];
        }

        [$code, $body] = $this->call('GET', '/identity/verification_sessions/' . rawurlencode($cleanId));
        if ($code >= 200 && $code < 300 && !empty($body['id'])) {
            return ['ok' => true, 'session' => $body];
        }

        return ['ok' => false, 'message' => $this->apiError($body)];
    }

    /** Convert Stripe Identity last_error into a clean, safe, user-facing retry message (no sensitive data). */
    public static function formatLastError($lastError): string
    {
        if (!is_array($lastError) || empty($lastError)) {
            return '';
        }
        $code = (string) ($lastError['code'] ?? '');
        $map = [
            'consent_declined'                     => 'Verification consent was declined. You can restart whenever you are ready.',
            'device_unsupported'                   => 'Your device camera was not supported. Try again on a smartphone with a working camera.',
            'document_expired'                     => 'The government ID submitted has expired. Please use a valid, unexpired ID.',
            'document_type_not_supported'          => 'That document type is not accepted. Please use a valid Driver’s Licence, Passport, or Provincial Photo ID.',
            'document_unverified_other'            => 'Your government ID could not be verified clearly. Please retry in bright lighting with no glare.',
            'selfie_document_missing_photo'        => 'The ID photo could not be read clearly. Please retry with a sharp, well-lit photo of your ID.',
            'selfie_face_mismatch'                 => 'The live selfie did not match the photo on your government ID. Please retry in good lighting.',
            'selfie_manipulated'                   => 'Live facial verification could not confirm a real-time capture. Please look directly into the camera and retry.',
            'selfie_unverified_other'              => 'Live selfie verification could not be completed. Please retry in bright, even lighting.',
            'under_supported_age'                  => 'Providers must meet the minimum age requirement to verify on Nuahn.',
        ];
        if (isset($map[$code])) {
            return $map[$code];
        }
        $reason = trim((string) ($lastError['reason'] ?? ''));
        if ($reason === '') {
            return 'Verification needs another attempt. Please retry with a valid government ID and live selfie.';
        }
        $clean = strip_tags($reason);
        return function_exists('mb_substr') ? mb_substr($clean, 0, 240) : substr($clean, 0, 240);
    }

    /**
     * Synchronize a Stripe Identity VerificationSession payload into `users` and `contractor_profiles`.
     * Idempotent and safe to call from both Stripe webhooks and the return-URL refresh.
     * Never downgrades an already-verified provider when a stale/older session is canceled or incomplete.
     *
     * @return array{applied:bool, transitioned_to_verified:bool, status:string, reason:string}
     */
    public static function applySessionResult(PDO $db, int $userId, array $session, string $source = 'webhook'): array
    {
        $vsId = trim((string) ($session['id'] ?? ''));
        $status = strtolower(trim((string) ($session['status'] ?? '')));
        if ($userId <= 0 || !self::isValidSessionId($vsId) || !in_array($status, ['requires_input', 'processing', 'verified', 'canceled'], true)) {
            return ['applied' => false, 'transitioned_to_verified' => false, 'status' => $status, 'reason' => 'invalid_session'];
        }

        if (function_exists('ob_ensure_users_schema')) {
            ob_ensure_users_schema();
        }

        $uStmt = $db->prepare('SELECT * FROM `users` WHERE `id` = ? LIMIT 1');
        $uStmt->execute([$userId]);
        $user = $uStmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || (string) ($user['role'] ?? '') !== 'provider') {
            return ['applied' => false, 'transitioned_to_verified' => false, 'status' => $status, 'reason' => 'not_provider'];
        }

        $alreadyVerified = !empty($user['identity_verified']) && (string) ($user['stripe_identity_status'] ?? '') === 'verified';
        if ($alreadyVerified && $status !== 'verified') {
            return ['applied' => false, 'transitioned_to_verified' => false, 'status' => 'verified', 'reason' => 'already_verified'];
        }

        $lastErrText = self::formatLastError($session['last_error'] ?? null);
        $transitioned = false;

        $updateFields = [
            'stripe_identity_session_id' => $vsId,
            'stripe_identity_status'     => $status,
        ];

        if ($status === 'verified') {
            $transitioned = !$alreadyVerified;
            $updateFields['identity_verified'] = 1;
            $updateFields['face_verified']     = 'verified';
            if (empty($user['stripe_identity_verified_at'])) {
                $updateFields['stripe_identity_verified_at'] = '@now';
            }
        } elseif ($status === 'processing') {
            $updateFields['face_verified'] = 'pending';
        } elseif ($status === 'requires_input') {
            if ($lastErrText !== '') {
                $updateFields['face_verified'] = 'failed';
            }
        }

        if (function_exists('ob_user_update')) {
            ob_user_update($userId, $updateFields);
        } else {
            // Minimal fallback when onboarding.php is not loaded
            $cols = array_flip($db->query('SHOW COLUMNS FROM `users`')->fetchAll(PDO::FETCH_COLUMN));
            $set = [];
            $args = [];
            foreach ($updateFields as $k => $v) {
                if (!isset($cols[$k])) continue;
                if ($v === '@now') {
                    $set[] = "`$k` = NOW()";
                } else {
                    $set[] = "`$k` = ?";
                    $args[] = $v;
                }
            }
            if ($set) {
                $args[] = $userId;
                $db->prepare('UPDATE `users` SET ' . implode(', ', $set) . ' WHERE `id` = ?')->execute($args);
            }
        }

        // Persist safe non-PII error summary in professional_data JSON
        if (function_exists('ob_prof_data_merge')) {
            ob_prof_data_merge($userId, [
                'stripe_identity_status'     => $status,
                'stripe_identity_last_error' => $status === 'verified' ? '' : $lastErrText,
                'stripe_identity_updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // Sync contractor_profiles.chk_identity when marketplace tables are installed
        if (function_exists('mk_ready') && mk_ready()) {
            $prof = function_exists('mk_profile_ensure')
                ? mk_profile_ensure($userId)
                : (function_exists('mk_profile') ? mk_profile($userId) : null);
            if ($prof) {
                if ($status === 'verified') {
                    $db->prepare("UPDATE `contractor_profiles` SET `chk_identity` = 'ok' WHERE `user_id` = ?")
                        ->execute([$userId]);
                } elseif ($status === 'processing' && in_array((string) ($prof['chk_identity'] ?? 'missing'), ['missing', 'rejected'], true)) {
                    $db->prepare("UPDATE `contractor_profiles` SET `chk_identity` = 'review' WHERE `user_id` = ?")
                        ->execute([$userId]);
                }
            }
        }

        if (function_exists('mk_audit')) {
            $shortErr = $lastErrText !== '' ? (function_exists('mb_substr') ? mb_substr($lastErrText, 0, 120) : substr($lastErrText, 0, 120)) : '';
            $detail = $vsId . ' via ' . $source . ($shortErr !== '' ? ' (' . $shortErr . ')' : '');
            mk_audit('identity.stripe_' . $status, 'user', $userId, $detail, $source === 'webhook' ? null : $userId, $source === 'webhook' ? 'system' : 'provider');
        }

        if ($transitioned && function_exists('mk_notify')) {
            mk_notify(
                $userId,
                null,
                'vetting',
                'Identity verified — badge unlocked',
                'Your government ID and live selfie check passed via Stripe Identity. Your Verified Identity badge is now visible to clients.',
                nu_url('public/contractor_setup.php') . '?tab=identity'
            );
        } elseif ($status === 'requires_input' && $lastErrText !== '' && $source === 'webhook' && function_exists('mk_notify')) {
            mk_notify(
                $userId,
                null,
                'vetting',
                'Identity verification needs another try',
                $lastErrText,
                nu_url('public/contractor_setup.php') . '?tab=identity'
            );
        }

        return [
            'applied'                  => true,
            'transitioned_to_verified' => $transitioned,
            'status'                   => $status,
            'reason'                   => $lastErrText,
        ];
    }
}
