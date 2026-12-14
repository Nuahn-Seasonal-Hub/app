<?php
require_once "../config/init.php";
require_once "../includes/notify.php";
require_once __DIR__ . '/../includes/marketplace/core.php';
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!mk_csrf_ok()) {
        flashError("Your session expired. Please refresh and try again.", "alert");
        header("Location: ../public/admin/notifications.php");
        exit;
    }
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));
    $group   = (string) ($_POST['recipient_group'] ?? 'all');
    $override = isset($_POST['override']);

    if ($subject === '' || mb_strlen($subject) > 255 || $message === '') {
        flashError("Please enter both a subject (max 255 characters) and a message.", "alert");
        header("Location: ../public/admin/notifications.php");
        exit;
    }
    if (!in_array($group, ['all', 'manager', 'provider', 'client'], true)) {
        flashError("Invalid recipient group.", "alert");
        header("Location: ../public/admin/notifications.php");
        exit;
    }

    // Build query based on recipient group (active accounts only)
    $query = "SELECT id, name, email FROM users WHERE COALESCE(status, 'active') = 'active'";
    if ($group !== "all") {
        $query .= " AND role = ?";
        $stmt = $pdo->prepare($query);
        $stmt->execute([$group]);
    } else {
        $stmt = $pdo->query($query);
    }
    $recipients = $stmt->fetchAll();
    $deliveredInApp = 0;

    $prefStmt = null;
    try {
        $prefStmt = $pdo->prepare("SELECT email_pref, inapp_pref FROM notification_preferences WHERE user_id = ? LIMIT 1");
    } catch (Throwable $e) {
        $prefStmt = null;
    }
    $inAppStmt = null;
    try {
        $inAppStmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, is_read, created_at) VALUES (?, ?, ?, 'admin_notice', 0, NOW())");
    } catch (Throwable $e) {
        $inAppStmt = null;
    }
    $logStmt = null;
    try {
        $logStmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)");
    } catch (Throwable $e) {
        $logStmt = null;
    }

    $htmlBody = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));

    foreach ($recipients as $user) {
        // Default missing/unavailable preferences to opted-in (matches profile_notifications.php)
        $pref = ['email_pref' => 1, 'inapp_pref' => 1];
        if (!$override && $prefStmt) {
            try {
                $prefStmt->execute([$user['id']]);
                $rowPref = $prefStmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($rowPref)) {
                    $pref = $rowPref;
                }
            } catch (Throwable $e) {
            }
        }

        // Email
        if ($override || !empty($pref['email_pref'])) {
            sendNotification($user['email'], $subject, $htmlBody, $message);
        }

        // In-app notification persisted to recipient's notifications inbox
        if (($override || !empty($pref['inapp_pref'])) && $inAppStmt) {
            try {
                $inAppStmt->execute([$user['id'], $subject, $message]);
                $deliveredInApp++;
            } catch (Throwable $e) {
            }
        }

        // Log activity
        if ($logStmt) {
            try { $logStmt->execute([$user['id'], "Admin notification sent"]); } catch (Throwable $e) {}
        }
    }

    // Record the send for history / analytics / CSV export
    try {
        $nlog = $pdo->prepare("INSERT INTO notifications_log (subject, message, recipient_group, override, sent_by) VALUES (?, ?, ?, ?, ?)");
        $nlog->execute([$subject, $message, $group, $override ? 1 : 0, $_SESSION['user_id']]);
    } catch (Throwable $e) {
        error_log('send_notification log failed: ' . $e->getMessage());
    }

    flashSuccess("Notification sent to " . count($recipients) . " recipient(s)" . ($deliveredInApp > 0 ? " ({$deliveredInApp} in-app)." : "."), "alert");
    header("Location: ../public/admin/notifications.php");
    exit;
}

header("Location: ../public/admin/notifications.php");
exit;
?>
