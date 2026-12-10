<?php
require_once "../config/init.php";
require_once "../config/csrf.php";
requireLogin('superadmin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_validate($_POST['_csrf'] ?? null)) {
    flashError("Invalid security token.", "toast");
    header("Location: ../public/admin/manage_admins.php");
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
$stmt = $pdo->prepare("UPDATE users SET role='superadmin' WHERE id=? AND role='manager'");
$stmt->execute([$id]);

if ($stmt->rowCount() > 0) {
    $log = $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)");
    $log->execute([$id, "Promoted to super-admin"]);
    flashSuccess("Manager promoted to super-admin!", "toast");
} else {
    flashError("Only managers can be promoted.", "toast");
}
header("Location: ../public/admin/manage_admins.php");
exit;
