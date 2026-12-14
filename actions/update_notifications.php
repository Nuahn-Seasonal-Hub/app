<?php
// actions/update_notifications.php
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/marketplace/core.php';

requireLogin();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}
if (!mk_csrf_ok()) {
    flashError('Your session expired. Please refresh and try again.');
    header('Location: ../public/profile_notifications.php');
    exit;
}

$user_id    = (int) $_SESSION['user_id'];
$email_pref = isset($_POST['email_pref']) ? 1 : 0;
$sms_pref   = isset($_POST['sms_pref']) ? 1 : 0;
$inapp_pref = isset($_POST['inapp_pref']) ? 1 : 0;

$check = $pdo->prepare("SELECT 1 FROM notification_preferences WHERE user_id = ? LIMIT 1");
$check->execute([$user_id]);
if ($check->fetchColumn()) {
    $stmt = $pdo->prepare("UPDATE notification_preferences
                           SET email_pref = ?, sms_pref = ?, inapp_pref = ?
                           WHERE user_id = ?");
    $stmt->execute([$email_pref, $sms_pref, $inapp_pref, $user_id]);
} else {
    $stmt = $pdo->prepare("INSERT INTO notification_preferences (user_id, email_pref, sms_pref, inapp_pref)
                           VALUES (?, ?, ?, ?)");
    $stmt->execute([$user_id, $email_pref, $sms_pref, $inapp_pref]);
}

flashSuccess("Notification preferences updated!");
header("Location: ../public/profile_notifications.php");
exit;
