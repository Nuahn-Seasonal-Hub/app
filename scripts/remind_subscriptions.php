<?php
// scripts/remind_subscriptions.php — CLI-only subscription expiry reminder cron.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/notify.php';

$stmt = $pdo->query("SELECT s.id, s.user_id, u.email, u.name, s.expiry_date
                     FROM subscriptions s
                     JOIN users u ON s.user_id = u.id
                     WHERE DATEDIFF(s.expiry_date, CURDATE()) = 7 AND s.status = 'active'");

$reminders = $stmt->fetchAll();

foreach ($reminders as $sub) {
    $safeName = htmlspecialchars((string) $sub['name'], ENT_QUOTES, 'UTF-8');
    $safeDate = htmlspecialchars((string) $sub['expiry_date'], ENT_QUOTES, 'UTF-8');
    $subject = "Subscription Expiry Reminder";
    $body = "Hello {$safeName},<br>Your subscription will expire on {$safeDate}. Please renew to continue enjoying our services.";
    sendNotification($sub['email'], $subject, $body);

    $log = $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)");
    $log->execute([(int) $sub['user_id'], "Expiry reminder sent"]);
}
