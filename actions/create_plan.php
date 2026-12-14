<?php
require_once "../config/init.php";
require_once __DIR__ . '/../includes/marketplace/core.php';
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!mk_csrf_ok()) {
        flashError("Your session expired. Please refresh and try again.", "alert");
        header("Location: ../public/admin/create_plan.php");
        exit;
    }
    $name = trim((string) ($_POST['name'] ?? ''));
    $price = max(0.0, floatval($_POST['price'] ?? 0));
    $duration = max(1, intval($_POST['duration'] ?? 30));

    if ($name === '' || mb_strlen($name) > 50) {
        flashError("Plan name is required (max 50 characters).", "alert");
        header("Location: ../public/admin/create_plan.php");
        exit;
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO plans (name, price, duration) VALUES (?, ?, ?)");
        $stmt->execute([$name, $price, $duration]);

        flashSuccess("Plan created successfully!", "alert");
        header("Location: ../public/admin/subscriptions.php");
        exit;
    } catch (Exception $e) {
        flashError("Failed to create plan.", "alert");
        header("Location: ../public/admin/create_plan.php");
        exit;
    }
}

header("Location: ../public/admin/subscriptions.php");
exit;
?>
