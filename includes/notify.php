<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// PHPMailer via Composer is optional: without vendor/ the app still works and just logs.
if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

function sendNotification($to, $subject, $body) {
    $host = trim((string) getenv('SMTP_HOST'));
    $user = trim((string) getenv('SMTP_USER'));
    $pass = (string) getenv('SMTP_PASS');
    $port = (int) (getenv('SMTP_PORT') ?: 587);
    $from = trim((string) (getenv('MAIL_FROM') ?: 'no-reply@nuahnseasonalhub.com'));

    if (!class_exists(PHPMailer::class) || $host === '' || $user === '' || $pass === '') {
        error_log("Notification not emailed (SMTP/PHPMailer not configured): $subject -> $to");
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
        $mail->Subject = $subject;
        $mail->Body    = $body;

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Notification failed: {$mail->ErrorInfo}");
        return false;
    }
}
?>
