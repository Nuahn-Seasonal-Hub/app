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
$stmt = $pdo->prepare("UPDATE users SET role='manager' WHERE id=? AND role='superadmin' AND id<>?");
$stmt->execute([$id, $_SESSION['user_id']]);

if ($stmt->rowCount() > 0) {
    $actorId = (int) $_SESSION['user_id'];
    $log = $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)");
    $log->execute([$id, "Demoted from super-admin by user #{$actorId}"]);
    try {
        $aud = $pdo->prepare("INSERT INTO audit_logs (admin_id, action, target_user_id, created_at, performed_by, role) VALUES (?, 'Demoted from super-admin', ?, NOW(), ?, 'superadmin')");
        $aud->execute([$actorId, $id, $actorId]);
    } catch (Throwable $e) {}
    flashSuccess("Super-admin privileges removed.", "toast");
} else {
    flashError("That account can't be demoted.", "toast");
}
header("Location: ../public/admin/manage_admins.php");
exit;
