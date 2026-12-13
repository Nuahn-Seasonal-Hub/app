<?php
require_once "../config/init.php";
require_once __DIR__ . '/../includes/marketplace/core.php';
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!mk_csrf_ok()) {
        flashError("Your session expired. Please refresh and try again.", "alert");
        header("Location: ../public/admin/subscriptions.php");
        exit;
    }
    $id = intval($_POST['id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $price = max(0.0, floatval($_POST['price'] ?? 0));
    $duration = max(1, intval($_POST['duration'] ?? 30));

    try {
        $stmt = $pdo->prepare("UPDATE plans SET name=?, price=?, duration=? WHERE id=?");
        $stmt->execute([$name, $price, $duration, $id]);

        flashSuccess("Plan updated successfully!", "alert");
        header("Location: ../public/admin/subscriptions.php");
        exit;
    } catch (Exception $e) {
        flashError("Failed to update plan.", "alert");
        header("Location: ../public/admin/edit_plan.php?id=$id");
        exit;
    }
}
?>
