<?php
require_once "../config/init.php";
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

$type = $_GET['type'] ?? '';
$filter = $_GET['filter'] ?? '';

if ($type === 'notifications') {
    $stmt = $pdo->prepare("SELECT subject, message, sent_at 
                           FROM notifications_log 
                           WHERE recipient_group=? ORDER BY sent_at DESC LIMIT 20");
    $stmt->execute([$filter]);
    $rows = $stmt->fetchAll();
    echo "<table class='table table-striped'><thead><tr><th>Subject</th><th>Message</th><th>Sent At</th></tr></thead><tbody>";
    foreach ($rows as $row) {
        echo "<tr><td>" . htmlspecialchars((string) ($row['subject'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td><td>" . htmlspecialchars((string) ($row['message'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td><td>" . htmlspecialchars((string) ($row['sent_at'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td></tr>";
    }
    echo "</tbody></table>";
}

if ($type === 'subscriptions') {
    $stmt = $pdo->prepare("SELECT u.name, u.email, s.start_date, s.end_date AS expiry_date, s.status 
                           FROM subscriptions s 
                           JOIN users u ON s.client_id=u.id 
                           WHERE s.plan=? ORDER BY s.start_date DESC LIMIT 20");
    $stmt->execute([$filter]);
    $rows = $stmt->fetchAll();
    echo "<table class='table table-striped'><thead><tr><th>User</th><th>Email</th><th>Start</th><th>Expiry</th><th>Status</th></tr></thead><tbody>";
    foreach ($rows as $row) {
        echo "<tr><td>" . htmlspecialchars((string) ($row['name'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td><td>" . htmlspecialchars((string) ($row['email'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td><td>" . htmlspecialchars((string) ($row['start_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td><td>" . htmlspecialchars((string) ($row['expiry_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td><td>" . htmlspecialchars((string) ($row['status'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td></tr>";
    }
    echo "</tbody></table>";
}

if ($type === 'activity') {
    $stmt = $pdo->prepare("SELECT u.name, a.action, a.created_at 
                           FROM activity_logs a 
                           JOIN users u ON a.user_id=u.id 
                           WHERE DATE(a.created_at)=? ORDER BY a.created_at DESC LIMIT 20");
    $stmt->execute([$filter]);
    $rows = $stmt->fetchAll();
    echo "<table class='table table-striped'><thead><tr><th>User</th><th>Action</th><th>Date</th></tr></thead><tbody>";
    foreach ($rows as $row) {
        echo "<tr><td>" . htmlspecialchars((string) ($row['name'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td><td>" . htmlspecialchars((string) ($row['action'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td><td>" . htmlspecialchars((string) ($row['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td></tr>";
    }
    echo "</tbody></table>";
}
?>
