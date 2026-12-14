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

    if ($id <= 0 || $name === '' || mb_strlen($name) > 50) {
        flashError("Valid plan ID and name (max 50 characters) are required.", "alert");
        header("Location: ../public/admin/subscriptions.php");
        exit;
    }

    try {
        $oldStmt = $pdo->prepare("SELECT name FROM plans WHERE id = ? LIMIT 1");
        $oldStmt->execute([$id]);
        $oldPlan = $oldStmt->fetch(PDO::FETCH_ASSOC);
        if (!$oldPlan) {
            flashError("Plan not found.", "alert");
            header("Location: ../public/admin/subscriptions.php");
            exit;
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE plans SET name=?, price=?, duration=? WHERE id=?");
        $stmt->execute([$name, $price, $duration, $id]);
        if ($oldPlan['name'] !== $name) {
            $syncSub = $pdo->prepare("UPDATE subscriptions SET plan = ? WHERE plan = ?");
            $syncSub->execute([$name, $oldPlan['name']]);
        }
        $pdo->commit();

        flashSuccess("Plan updated successfully!", "alert");
        header("Location: ../public/admin/subscriptions.php");
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flashError("Failed to update plan.", "alert");
        header("Location: ../public/admin/edit_plan.php?id=$id");
        exit;
    }
}

header("Location: ../public/admin/subscriptions.php");
exit;
?>
