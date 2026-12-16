<?php
// services/TrackingNotificationService.php
// Multi-channel live tracking milestone notifications:
//   1. In-app notifications (job_notifications via mk_notify)
//   2. Email notifications (Resend API when configured, or SMTP / PHPMailer via includes/notify.php)
//   3. SMS notifications (Twilio REST API via app_settings or env vars)
// Respects per-user notification_preferences (inapp_pref, email_pref, sms_pref).

class TrackingNotificationService
{
    public const ARRIVING_SOON_NOTIFY_SECONDS = 300; // ~5 minutes
    public const ARRIVING_SOON_NOTIFY_METERS  = 500; // 500 meters
    public const DELAY_THRESHOLD_SECONDS      = 600; // +10 minutes jump
    public const DELAY_COOLDOWN_SECONDS       = 900; // 15 minutes between delay alerts

    /**
     * Normalize a phone number to E.164 (defaults 10-digit North American numbers to +1).
     */
    public static function normalizePhone(?string $raw): ?string
    {
        require_once __DIR__ . '/SmsService.php';
        return SmsService::normalizePhone($raw);
    }

    /**
     * Build the title, short body, SMS text, and HTML email for a tracking milestone.
     * Milestones: on_the_way | arriving_soon | arrived | eta_delayed | sharing_paused
     */
    public static function composeMessage(string $milestone, array $task, array $ctx = []): array
    {
        $provider = trim((string) ($task['contractor_name'] ?? 'Your provider'));
        if ($provider === '') {
            $provider = 'Your provider';
        }
        $ref = function_exists('mk_ref') ? mk_ref($task) : ('JOB-' . (1000 + (int) ($task['id'] ?? 0)));
        $etaLabel = trim((string) ($ctx['eta_label'] ?? ''));
        $distLabel = trim((string) ($ctx['distance_label'] ?? ''));
        $trackUrl = trim((string) ($ctx['track_url'] ?? ''));
        if ($trackUrl === '') {
            $rel = function_exists('nu_url') ? nu_url('public/track.php') : '/public/track.php';
            $trackUrl = (function_exists('nu_app_url') ? nu_app_url('public/track.php') : $rel) . '?id=' . (int) ($task['id'] ?? 0);
        }

        switch ($milestone) {
            case 'on_the_way':
                $title = $provider . ' is on the way';
                $etaPart = $etaLabel !== '' ? (' Estimated arrival: ~' . $etaLabel . '.') : '';
                $body = $provider . ' has departed for your property.' . $etaPart . ' Watch live movement on the map.';
                $sms = "Nuahn ($ref): $provider is on the way." . ($etaLabel !== '' ? " ETA ~$etaLabel." : '') . " Track live: $trackUrl";
                break;

            case 'arriving_soon':
                $title = $provider . ' is arriving soon';
                $detail = [];
                if ($etaLabel !== '') $detail[] = '~' . $etaLabel . ' away';
                if ($distLabel !== '') $detail[] = $distLabel;
                $suffix = $detail ? (' (' . implode(', ', $detail) . ')') : '';
                $body = $provider . ' is almost at your property' . $suffix . '.';
                $sms = "Nuahn ($ref): $provider is arriving soon$suffix. Track live: $trackUrl";
                break;

            case 'arrived':
                $title = $provider . ' has arrived';
                $body = $provider . ' has arrived at your property and is getting ready to start.';
                $sms = "Nuahn ($ref): $provider has arrived at your property. Details: $trackUrl";
                break;

            case 'eta_delayed':
                $title = 'Updated arrival estimate';
                $etaPart = $etaLabel !== '' ? (' New ETA is ~' . $etaLabel . '.') : '';
                $body = $provider . ' is experiencing a traffic delay.' . $etaPart;
                $sms = "Nuahn ($ref): Arrival delay for $provider." . ($etaLabel !== '' ? " New ETA ~$etaLabel." : '') . " Track live: $trackUrl";
                break;

            case 'sharing_paused':
                $title = 'Live GPS temporarily paused';
                $body = $provider . ' paused live GPS sharing while en route. You can still message them on your tracking page.';
                $sms = "Nuahn ($ref): $provider paused live GPS sharing while en route. View job: $trackUrl";
                break;

            default:
                $title = 'Job tracking update';
                $body = 'There is a new update on your booking ' . $ref . '.';
                $sms = "Nuahn ($ref): New tracking update. View: $trackUrl";
                break;
        }

        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safeBody = htmlspecialchars($body, ENT_QUOTES, 'UTF-8');
        $safeRef = htmlspecialchars($ref, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($trackUrl, ENT_QUOTES, 'UTF-8');

        $html = '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;max-width:520px;margin:0 auto;padding:20px;color:#111827">'
            . '<p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#0F5E8C">Nuahn Seasonal Hub &middot; ' . $safeRef . '</p>'
            . '<h2 style="margin:0 0 10px;font-size:20px;line-height:1.3">' . $safeTitle . '</h2>'
            . '<p style="margin:0 0 18px;font-size:15px;line-height:1.5;color:#374151">' . $safeBody . '</p>'
            . '<p style="margin:0 0 18px"><a href="' . $safeUrl . '" style="display:inline-block;padding:11px 18px;background:#0F5E8C;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;font-size:14px">Track live on map</a></p>'
            . '<p style="margin:0;font-size:12px;color:#6B7280">You can adjust email and SMS arrival alerts anytime in your Notification Settings.</p>'
            . '</div>';

        return [
            'milestone' => $milestone,
            'title' => $title,
            'body' => $body,
            'sms' => $sms,
            'email_subject' => $title . ' (' . $ref . ') · Nuahn Seasonal Hub',
            'email_html' => $html,
            'track_url' => $trackUrl,
        ];
    }

    /** Load user contact info + notification_preferences (gracefully defaults if table/row missing). */
    public static function loadRecipient(PDO $db, int $userId): array
    {
        $out = [
            'user_id' => $userId,
            'name' => '',
            'email' => '',
            'phone' => '',
            'inapp_pref' => true,
            'email_pref' => true,
            'sms_pref' => false,
        ];
        if ($userId <= 0) {
            return $out;
        }
        try {
            $st = $db->prepare('SELECT name, email, phone FROM users WHERE id = ? LIMIT 1');
            $st->execute([$userId]);
            $u = $st->fetch(PDO::FETCH_ASSOC);
            if ($u) {
                $out['name'] = trim((string) ($u['name'] ?? ''));
                $out['email'] = trim((string) ($u['email'] ?? ''));
                $out['phone'] = trim((string) ($u['phone'] ?? ''));
            }
        } catch (Throwable $e) {
            error_log('TrackingNotificationService loadRecipient user: ' . $e->getMessage());
        }
        try {
            $st = $db->prepare('SELECT email_pref, sms_pref, inapp_pref FROM notification_preferences WHERE user_id = ? LIMIT 1');
            $st->execute([$userId]);
            $p = $st->fetch(PDO::FETCH_ASSOC);
            if ($p) {
                $out['email_pref'] = !empty($p['email_pref']);
                $out['sms_pref'] = !empty($p['sms_pref']);
                $out['inapp_pref'] = !empty($p['inapp_pref']);
            }
        } catch (Throwable $e) {
            // Table may not exist in minimal setups; keep sensible defaults
        }
        return $out;
    }

    /** Read setting from app_settings first, falling back to environment variable. */
    private static function cfg(string $settingKey, string $envKey): string
    {
        if (function_exists('nu_setting_get')) {
            $v = trim((string) nu_setting_get($settingKey, ''));
            if ($v !== '') {
                return $v;
            }
        }
        $env = getenv($envKey);
        return is_string($env) ? trim($env) : '';
    }

    /** Send SMS via unified SmsService (Twilio API Key or Auth Token). */
    public static function sendSms(
        string $toPhone,
        string $body,
        ?callable $httpTransport = null,
        ?array $credsOverride = null
    ): array {
        require_once __DIR__ . '/SmsService.php';
        $cfg = null;
        if ($credsOverride !== null) {
            $cfg = [
                'account_sid'           => trim((string) ($credsOverride['account_sid'] ?? $credsOverride['sid'] ?? '')),
                'api_key_sid'           => trim((string) ($credsOverride['api_key_sid'] ?? '')),
                'api_key_secret'        => trim((string) ($credsOverride['api_key_secret'] ?? '')),
                'auth_token'            => trim((string) ($credsOverride['auth_token'] ?? $credsOverride['token'] ?? '')),
                'from'                  => trim((string) ($credsOverride['from'] ?? '')),
                'messaging_service_sid' => trim((string) ($credsOverride['messaging_service_sid'] ?? '')),
            ];
        }
        return SmsService::send($toPhone, $body, $httpTransport, $cfg);
    }

    /** Send Email via Resend API (if configured) or fallback to SMTP/PHPMailer (includes/notify.php). */
    public static function sendEmail(
        string $toEmail,
        string $subject,
        string $htmlBody,
        string $textBody,
        ?callable $emailTransport = null
    ): array {
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'skipped' => true, 'provider' => 'none'];
        }
        if ($emailTransport !== null) {
            $ok = (bool) $emailTransport($toEmail, $subject, $htmlBody, $textBody);
            return ['ok' => $ok, 'skipped' => false, 'provider' => 'custom'];
        }

        $resendKey = self::cfg('resend_api_key', 'RESEND_API_KEY');
        $from = self::cfg('mail_from', 'MAIL_FROM');
        if ($from === '') {
            $from = 'no-reply@nuahnseasonalhub.com';
        }

        if ($resendKey !== '' && function_exists('curl_init')) {
            $senders = ['Nuahn Seasonal Hub <' . $from . '>'];
            if (stripos($from, '@resend.dev') === false) {
                $senders[] = 'Nuahn Seasonal Hub <onboarding@resend.dev>';
            }
            foreach ($senders as $fromHeader) {
                $ch = curl_init('https://api.resend.com/emails');
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode([
                        'from' => $fromHeader,
                        'to' => [$toEmail],
                        'subject' => $subject,
                        'html' => $htmlBody,
                        'text' => $textBody,
                    ]),
                    CURLOPT_HTTPHEADER => [
                        'Authorization: Bearer ' . $resendKey,
                        'Content-Type: application/json',
                    ],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT => 5,
                ]);
                $resp = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlErr = ($resp === false) ? curl_error($ch) : '';
                curl_close($ch);
                if ($resp !== false && $code >= 200 && $code < 300) {
                    return ['ok' => true, 'skipped' => false, 'provider' => 'resend'];
                }
                $detail = $curlErr !== '' ? ('cURL: ' . $curlErr) : ('HTTP ' . $code . ': ' . (string) $resp);
                error_log('TrackingNotificationService Resend (' . $fromHeader . ' -> ' . $toEmail . ') failed: ' . $detail);
                if ($code !== 403) {
                    break;
                }
            }
        }

        if (!function_exists('sendNotification')) {
            $notifyPath = __DIR__ . '/../includes/notify.php';
            if (is_file($notifyPath)) {
                require_once $notifyPath;
            }
        }
        if (function_exists('sendNotification')) {
            $ok = (bool) sendNotification($toEmail, $subject, $htmlBody, $textBody);
            return ['ok' => $ok, 'skipped' => !$ok, 'provider' => 'smtp'];
        }
        return ['ok' => false, 'skipped' => true, 'provider' => 'none'];
    }

    /**
     * Dispatch a live tracking milestone to the client across all enabled channels (in-app, email, SMS)
     * and persist last_event on task_live_tracking so browser desktop/toast alerts fire immediately.
     */
    public static function notifyMilestone(
        PDO $db,
        array $task,
        string $milestone,
        array $ctx = [],
        ?callable $smsTransport = null,
        ?callable $emailTransport = null
    ): array {
        $taskId = (int) ($task['id'] ?? 0);
        $clientId = (int) ($task['client_id'] ?? 0);
        $msg = self::composeMessage($milestone, $task, $ctx);
        $recip = self::loadRecipient($db, $clientId);

        $results = [
            'milestone' => $milestone,
            'inapp' => false,
            'email' => false,
            'sms' => false,
        ];

        // 1. In-app notification
        if ($recip['inapp_pref'] && function_exists('mk_notify') && $clientId > 0) {
            $relLink = function_exists('nu_url') ? (nu_url('public/track.php') . '?id=' . $taskId) : ('public/track.php?id=' . $taskId);
            mk_notify($clientId, $taskId, 'tracking_' . $milestone, $msg['title'], $msg['body'], $relLink);
            $results['inapp'] = true;
        }

        // 2. Persist last_event on task_live_tracking so live-track.js fires browser desktop/toast alerts
        if ($taskId > 0) {
            try {
                $db->prepare(
                    'UPDATE task_live_tracking
                        SET last_event_type = ?, last_event_title = ?, last_event_body = ?, last_event_at = ?
                      WHERE task_id = ?'
                )->execute([
                    substr($milestone, 0, 32),
                    substr($msg['title'], 0, 160),
                    substr($msg['body'], 0, 300),
                    gmdate('Y-m-d H:i:s'),
                    $taskId,
                ]);
            } catch (Throwable $e) {
                error_log('TrackingNotificationService last_event update: ' . $e->getMessage());
            }
        }

        // 3. Email notification
        if ($recip['email_pref'] && $recip['email'] !== '') {
            $er = self::sendEmail($recip['email'], $msg['email_subject'], $msg['email_html'], $msg['body'] . "\n\n" . $msg['track_url'], $emailTransport);
            $results['email'] = !empty($er['ok']);
        }

        // 4. SMS notification (Twilio)
        if ($recip['sms_pref'] && $recip['phone'] !== '') {
            $sr = self::sendSms($recip['phone'], $msg['sms'], $smsTransport);
            $results['sms'] = !empty($sr['ok']);
        }

        return $results;
    }
}
