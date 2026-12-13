<?php
// includes/recaptcha.php — Google reCAPTCHA v3 integration (env-driven, safe fallback when unconfigured).

if (!function_exists('nu_recaptcha_config')) {
    function nu_recaptcha_config(): array {
        static $cfg = null;
        if ($cfg !== null) {
            return $cfg;
        }
        $local = [];
        $localFile = __DIR__ . '/../config/recaptcha.local.php';
        if (is_file($localFile)) {
            $loaded = include $localFile;
            if (is_array($loaded)) {
                $local = $loaded;
            }
        }
        $siteKey   = trim((string) (getenv('RECAPTCHA_SITE_KEY') ?: ($local['site_key'] ?? '')));
        $secretKey = trim((string) (getenv('RECAPTCHA_SECRET_KEY') ?: ($local['secret_key'] ?? '')));
        $minRaw    = getenv('RECAPTCHA_MIN_SCORE');
        $minScore  = ($minRaw !== false && is_numeric($minRaw))
            ? (float) $minRaw
            : (isset($local['min_score']) && is_numeric($local['min_score']) ? (float) $local['min_score'] : 0.5);

        $cfg = [
            'site_key'   => $siteKey,
            'secret_key' => $secretKey,
            'min_score'  => max(0.0, min(1.0, $minScore)),
        ];
        return $cfg;
    }

    function nu_recaptcha_enabled(): bool {
        $c = nu_recaptcha_config();
        return $c['site_key'] !== '' && $c['secret_key'] !== '';
    }

    function nu_recaptcha_site_key(): string {
        return nu_recaptcha_config()['site_key'];
    }

    /**
     * Render hidden reCAPTCHA v3 token + action fields inside a <form>.
     * Outputs nothing when reCAPTCHA keys are not configured.
     */
    function nu_recaptcha_field(string $action = 'submit'): string {
        if (!nu_recaptcha_enabled()) {
            return '';
        }
        $safeAction = preg_replace('/[^a-zA-Z0-9_\/]/', '_', $action) ?: 'submit';
        return '<input type="hidden" name="g-recaptcha-response" value="">'
             . '<input type="hidden" name="recaptcha_action" value="' . htmlspecialchars($safeAction, ENT_QUOTES, 'UTF-8') . '">';
    }

    /**
     * Verify a reCAPTCHA v3 token against Google's siteverify API.
     * Returns ['ok' => bool, 'score' => float|null, 'error' => string, 'skipped' => bool].
     */
    function nu_recaptcha_verify(string $expectedAction = '', ?float $minScore = null): array {
        if (PHP_SAPI === 'cli' || !nu_recaptcha_enabled()) {
            return ['ok' => true, 'score' => null, 'error' => '', 'skipped' => true];
        }
        $cfg = nu_recaptcha_config();
        $threshold = $minScore !== null ? $minScore : $cfg['min_score'];
        $token = trim((string) ($_POST['g-recaptcha-response'] ?? ''));
        if ($token === '') {
            error_log('nu_recaptcha blocked empty token for action=' . $expectedAction);
            return [
                'ok'      => false,
                'score'   => null,
                'error'   => 'Security verification failed. Please refresh the page and try again.',
                'skipped' => false,
            ];
        }

        $remoteIp = function_exists('nu_trusted_client_ip')
            ? nu_trusted_client_ip()
            : trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

        $postData = http_build_query([
            'secret'   => $cfg['secret_key'],
            'response' => $token,
            'remoteip' => $remoteIp,
        ]);

        $raw = false;
        if (function_exists('curl_init')) {
            $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $postData,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 6,
                CURLOPT_CONNECTTIMEOUT => 4,
            ]);
            $raw = curl_exec($ch);
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method'  => 'POST',
                    'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                    'content' => $postData,
                    'timeout' => 6,
                ],
            ]);
            $raw = @file_get_contents('https://www.google.com/recaptcha/api/siteverify', false, $ctx);
        }

        if ($raw === false || $raw === '') {
            error_log('nu_recaptcha siteverify network error for action=' . $expectedAction);
            return [
                'ok'      => false,
                'score'   => null,
                'error'   => 'Could not reach security verification service. Please try again.',
                'skipped' => false,
            ];
        }

        $json = json_decode((string) $raw, true);
        if (!is_array($json) || empty($json['success'])) {
            $codes = isset($json['error-codes']) && is_array($json['error-codes']) ? implode(',', $json['error-codes']) : 'unknown';
            error_log('nu_recaptcha rejected token (' . $codes . ') for action=' . $expectedAction);
            return [
                'ok'      => false,
                'score'   => isset($json['score']) ? (float) $json['score'] : null,
                'error'   => 'Security check did not pass. Please refresh the page and try again.',
                'skipped' => false,
            ];
        }

        if (!isset($json['score']) || !is_numeric($json['score'])) {
            error_log('nu_recaptcha missing score for action=' . $expectedAction);
            return [
                'ok'      => false,
                'score'   => null,
                'error'   => 'Security check did not return a valid score. Please refresh and try again.',
                'skipped' => false,
            ];
        }
        $score = (float) $json['score'];
        $gotAction = (string) ($json['action'] ?? '');

        if ($expectedAction !== '' && $gotAction !== $expectedAction) {
            error_log('nu_recaptcha action mismatch: expected=' . $expectedAction . ' got=' . $gotAction);
            return [
                'ok'      => false,
                'score'   => $score,
                'error'   => 'Security verification mismatch. Please refresh the page and try again.',
                'skipped' => false,
            ];
        }

        if ($score < $threshold) {
            error_log('nu_recaptcha low score=' . $score . ' threshold=' . $threshold . ' action=' . $expectedAction);
            return [
                'ok'      => false,
                'score'   => $score,
                'error'   => 'Suspicious activity detected. Please try again in a moment.',
                'skipped' => false,
            ];
        }

        return ['ok' => true, 'score' => $score, 'error' => '', 'skipped' => false];
    }

    /**
     * Convenience wrapper for onboarding/marketplace handlers that throw MkError.
     */
    function nu_recaptcha_require(string $expectedAction = '', ?float $minScore = null): void {
        $res = nu_recaptcha_verify($expectedAction, $minScore);
        if (empty($res['ok'])) {
            $msg = $res['error'] ?: 'Security verification failed. Please try again.';
            if (class_exists('MkError')) {
                throw new MkError($msg);
            }
            throw new RuntimeException($msg);
        }
    }
}
