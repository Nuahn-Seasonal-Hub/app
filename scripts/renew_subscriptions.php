<?php
// scripts/renew_subscriptions.php — CLI-only subscription auto-renewal cron.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/notify.php';

$stmt = $pdo->query("SELECT s.id, s.user_id, s.plan_id, p.duration, u.email, u.name
                     FROM subscriptions s
                     JOIN plans p ON s.plan_id = p.id
                     JOIN users u ON s.user_id = u.id
                     WHERE s.expiry_date < CURDATE() AND s.status = 'active'");

$expired = $stmt->fetchAll();

foreach ($expired as $sub) {
    $days = max(1, (int) $sub['duration']);
    $start_date = gmdate("Y-m-d");
    $expiry_date = gmdate("Y-m-d", strtotime("+{$days} days"));

    $update = $pdo->prepare("UPDATE subscriptions 
                             SET start_date = ?, expiry_date = ?, status = 'active' 
                             WHERE id = ?");
    $update->execute([$start_date, $expiry_date, (int) $sub['id']]);

    $safeName = htmlspecialchars((string) $sub['name'], ENT_QUOTES, 'UTF-8');
    $subject = "Subscription Renewed";
    $body = "Hello {$safeName},<br>Your subscription has been renewed until {$expiry_date}.";
    sendNotification($sub['email'], $subject, $body);

    $log = $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)");
    $log->execute([(int) $sub['user_id'], "Subscription auto-renewed"]);
}
