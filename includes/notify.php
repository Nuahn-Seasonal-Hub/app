<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// PHPMailer via Composer is optional: without vendor/ the app still works and just logs.
if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

function sendNotification($to, $subject, $body, $altBody = null) {
    $to = trim((string) $to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $cleanSubject = trim((string) preg_replace('/[\r\n]+/', ' ', (string) $subject));
    $htmlBody = (string) $body;
    $plainBody = $altBody !== null ? (string) $altBody : strip_tags($htmlBody);

    // 1. Prefer Resend HTTP API (configured via RESEND_API_KEY env var or Operations -> Settings)
    if (!function_exists('ob_send_email') && is_file(__DIR__ . '/onboarding.php')) {
        require_once __DIR__ . '/onboarding.php';
    }
    if (function_exists('ob_cfg') && function_exists('ob_send_email') && ob_cfg('resend_api_key') !== '') {
        $res = ob_send_email($to, $cleanSubject, $htmlBody, $plainBody, true);
        if (!empty($res['delivered'])) {
            return true;
        }
        error_log("sendNotification via Resend failed ($cleanSubject -> $to): " . (string) ($res['error'] ?? 'unknown'));
    }

    // 2. Optional SMTP / PHPMailer fallback when explicitly configured
    $host = trim((string) getenv('SMTP_HOST'));
    $user = trim((string) getenv('SMTP_USER'));
    $pass = (string) getenv('SMTP_PASS');
    $port = (int) (getenv('SMTP_PORT') ?: 587);
    $from = trim((string) (getenv('MAIL_FROM') ?: 'no-reply@nuahnseasonalhub.com'));

    if (!class_exists(PHPMailer::class) || $host === '' || $user === '' || $pass === '') {
        error_log("Notification not emailed (Resend and SMTP/PHPMailer not configured): $cleanSubject -> $to");
        return false;
    }
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $user;
        $mail->Password   = $pass;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $port;

        $mail->setFrom($from, 'Nuahn Seasonal Hub');
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $cleanSubject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = $plainBody;

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Notification failed: {$mail->ErrorInfo}");
        return false;
    }
}
?>
