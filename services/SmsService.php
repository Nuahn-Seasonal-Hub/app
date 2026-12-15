<?php
// services/SmsService.php
// Unified Twilio SMS delivery service for Nuahn Seasonal Hub (live tracking alerts, job lifecycle
// notifications, and phone verification OTPs).
// Supports Twilio API Key auth (SK... + secret, recommended) with Auth Token fallback, and both
// E.164 From phone numbers and Twilio Messaging Service SIDs (MG...).

class SmsService
{
    /**
     * Normalize a phone number to E.164 (defaults 10-digit North American numbers to +1).
     */
    public static function normalizePhone(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        $hasPlus = strpos($trimmed, '+') === 0;
        $digits = preg_replace('/\D+/', '', $trimmed);
        if ($digits === '' || $digits === null) {
            return null;
        }
        if ($hasPlus) {
            return (strlen($digits) >= 8 && strlen($digits) <= 15) ? ('+' . $digits) : null;
        }
        if (strlen($digits) === 10) {
            return '+1' . $digits;
        }
        if (strlen($digits) === 11 && $digits[0] === '1') {
            return '+' . $digits;
        }
        return (strlen($digits) >= 8 && strlen($digits) <= 15) ? ('+' . $digits) : null;
    }

    /**
     * Load Twilio config in priority order:
     *   1. config/onboarding.local.php (gitignored local file)
     *   2. DB app_settings (nu_setting_get)
     *   3. Environment variables (highest priority)
     */
    public static function config(bool $refresh = false): array
    {
        static $cached = null;
        if ($cached !== null && !$refresh) {
            return $cached;
        }

        $localFile = __DIR__ . '/../config/onboarding.local.php';
        $local = is_file($localFile) ? (array) include $localFile : [];

        $pick = static function (string $settingKey, array $envNames) use ($local): string {
            $val = isset($local[$settingKey]) ? trim((string) $local[$settingKey]) : '';
            if (function_exists('nu_setting_get')) {
                $dbVal = trim((string) nu_setting_get($settingKey, ''));
                if ($dbVal !== '') {
                    $val = $dbVal;
                }
            }
            foreach ($envNames as $env) {
                $e = getenv($env);
                if (is_string($e) && trim($e) !== '') {
                    $val = trim($e);
                    break;
                }
            }
            return $val;
        };

        $cached = [
            'account_sid'           => $pick('twilio_sid', ['TWILIO_ACCOUNT_SID', 'TWILIO_SID']),
            'api_key_sid'           => $pick('twilio_api_key_sid', ['TWILIO_API_KEY_SID']),
            'api_key_secret'        => $pick('twilio_api_key_secret', ['TWILIO_API_KEY_SECRET']),
            'auth_token'            => $pick('twilio_token', ['TWILIO_AUTH_TOKEN', 'TWILIO_TOKEN']),
            'from'                  => $pick('twilio_from', ['TWILIO_FROM_NUMBER', 'TWILIO_FROM']),
            'messaging_service_sid' => $pick('twilio_messaging_service_sid', ['TWILIO_MESSAGING_SERVICE_SID']),
        ];

        return $cached;
    }

    /** True when Account SID + API Key (or Auth Token) are present. */
    public static function hasCredentials(?array $cfg = null): bool
    {
        $c = $cfg ?? self::config();
        $hasAccount = !empty($c['account_sid']);
        $hasApiKey = !empty($c['api_key_sid']) && !empty($c['api_key_secret']);
        $hasToken = !empty($c['auth_token']);
        return $hasAccount && ($hasApiKey || $hasToken);
    }

    /** True when ready to send live SMS (credentials + From number or Messaging Service SID). */
    public static function isConfigured(?array $cfg = null): bool
    {
        $c = $cfg ?? self::config();
        return self::hasCredentials($c) && (!empty($c['from']) || !empty($c['messaging_service_sid']));
    }

    /** Resolve HTTP Basic Auth [user, pass] preferring API Key SID + Secret over Account SID + Auth Token. */
    public static function resolveAuth(array $c): array
    {
        if (!empty($c['api_key_sid']) && !empty($c['api_key_secret'])) {
            return [$c['api_key_sid'], $c['api_key_secret']];
        }
        return [(string) ($c['account_sid'] ?? ''), (string) ($c['auth_token'] ?? '')];
    }

    /**
     * Send an SMS message via Twilio REST API.
     * Returns ['ok' => bool, 'skipped' => bool, 'http_code' => int, 'sid' => ?string, 'error' => ?string].
     */
    public static function send(
        string $toPhone,
        string $body,
        ?callable $httpTransport = null,
        ?array $cfgOverride = null
    ): array {
        $to = self::normalizePhone($toPhone);
        if ($to === null) {
            return ['ok' => false, 'skipped' => true, 'http_code' => 0, 'sid' => null, 'error' => 'Invalid recipient phone number.'];
        }

        $c = $cfgOverride !== null ? array_merge([
            'account_sid' => '',
            'api_key_sid' => '',
            'api_key_secret' => '',
            'auth_token' => '',
            'from' => '',
            'messaging_service_sid' => '',
        ], $cfgOverride) : self::config();

        if (!self::hasCredentials($c)) {
            return ['ok' => false, 'skipped' => true, 'http_code' => 0, 'sid' => null, 'error' => 'Twilio credentials are not configured.'];
        }
        if (empty($c['from']) && empty($c['messaging_service_sid'])) {
            return ['ok' => false, 'skipped' => true, 'http_code' => 0, 'sid' => null, 'error' => 'Twilio From number or Messaging Service SID is required.'];
        }

        $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($c['account_sid']) . '/Messages.json';
        $fields = [
            'To' => $to,
            'Body' => function_exists('mb_substr') ? mb_substr(trim($body), 0, 480) : substr(trim($body), 0, 480),
        ];
        if (!empty($c['messaging_service_sid'])) {
            $fields['MessagingServiceSid'] = $c['messaging_service_sid'];
        } else {
            $fields['From'] = $c['from'];
        }
        $postFields = http_build_query($fields);
        [$authUser, $authPass] = self::resolveAuth($c);

        if ($httpTransport !== null) {
            [$code, $resp] = $httpTransport($url, $authUser, $authPass, $postFields);
        } elseif (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $postFields,
                CURLOPT_USERPWD        => $authUser . ':' . $authPass,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_FOLLOWLOCATION => false,
            ]);
            $resp = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($resp === false) {
                return ['ok' => false, 'skipped' => false, 'http_code' => 0, 'sid' => null, 'error' => 'Could not reach Twilio API.'];
            }
        } else {
            return ['ok' => false, 'skipped' => true, 'http_code' => 0, 'sid' => null, 'error' => 'PHP cURL extension is required for SMS.'];
        }

        $json = is_string($resp) ? json_decode($resp, true) : (is_array($resp) ? $resp : null);
        if ((int) $code >= 200 && (int) $code < 300) {
            return [
                'ok' => true,
                'skipped' => false,
                'http_code' => (int) $code,
                'sid' => is_array($json) ? ($json['sid'] ?? null) : null,
                'error' => null,
            ];
        }

        $errMsg = is_array($json) && !empty($json['message'])
            ? (string) $json['message']
            : ('Twilio returned HTTP ' . (int) $code);
        error_log('SmsService::send failed: HTTP ' . (int) $code . ' - ' . $errMsg);
        return [
            'ok' => false,
            'skipped' => false,
            'http_code' => (int) $code,
            'sid' => null,
            'error' => $errMsg,
        ];
    }

    /**
     * Send an SMS to a user by ID, respecting their notification_preferences.sms_pref opt-in.
     */
    public static function notifyUser(
        PDO $db,
        int $userId,
        string $body,
        bool $requireOptIn = true,
        ?callable $httpTransport = null
    ): array {
        if ($userId <= 0 || !self::isConfigured()) {
            return ['ok' => false, 'skipped' => true, 'http_code' => 0, 'sid' => null, 'error' => 'not_applicable'];
        }

        if ($requireOptIn) {
            try {
                $pSt = $db->prepare('SELECT sms_pref FROM notification_preferences WHERE user_id = ? LIMIT 1');
                $pSt->execute([$userId]);
                $optIn = $pSt->fetchColumn();
                if (empty($optIn)) {
                    return ['ok' => false, 'skipped' => true, 'http_code' => 0, 'sid' => null, 'error' => 'sms_opted_out'];
                }
            } catch (Throwable $e) {
                return ['ok' => false, 'skipped' => true, 'http_code' => 0, 'sid' => null, 'error' => 'prefs_unavailable'];
            }
        }

        $phone = '';
        try {
            $uSt = $db->prepare('SELECT phone FROM users WHERE id = ? LIMIT 1');
            $uSt->execute([$userId]);
            $phone = trim((string) $uSt->fetchColumn());
        } catch (Throwable $e) {
            return ['ok' => false, 'skipped' => true, 'http_code' => 0, 'sid' => null, 'error' => 'user_lookup_failed'];
        }

        if ($phone === '') {
            return ['ok' => false, 'skipped' => true, 'http_code' => 0, 'sid' => null, 'error' => 'no_phone'];
        }

        return self::send($phone, $body, $httpTransport);
    }
}
