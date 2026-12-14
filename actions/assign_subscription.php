<?php
require_once "../config/init.php";
require_once __DIR__ . '/../includes/marketplace/core.php';
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!mk_csrf_ok()) {
        flashError("Your session expired. Please refresh and try again.", "alert");
        header("Location: ../public/admin/assign_subscription.php");
        exit;
    }
    $user_id = (int) ($_POST['user_id'] ?? 0);
    $plan_id = (int) ($_POST['plan_id'] ?? 0);

    // Verify target user exists
    $uChk = $pdo->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
    $uChk->execute([$user_id]);
    if (!$uChk->fetchColumn()) {
        flashError("Invalid user selected.", "alert");
        header("Location: ../public/admin/assign_subscription.php");
        exit;
    }

    // Fetch plan details
    $stmt = $pdo->prepare("SELECT name, duration FROM plans WHERE id = ?");
    $stmt->execute([$plan_id]);
    $plan = $stmt->fetch();

    if ($plan) {
        $start_date = date("Y-m-d");
        $expiry_date = date("Y-m-d", strtotime("+{$plan['duration']} days"));

        try {
            // subscriptions columns: client_id, plan (name), start_date, end_date, status
            $stmt = $pdo->prepare("INSERT INTO subscriptions (client_id, plan, start_date, end_date, status) 
                                   VALUES (?, ?, ?, ?, 'active')");
            $stmt->execute([$user_id, $plan['name'], $start_date, $expiry_date]);

            flashSuccess("Subscription assigned successfully!", "alert");
            header("Location: ../public/admin/subscriptions.php");
            exit;
        } catch (Exception $e) {
            flashError("Failed to assign subscription.", "alert");
            header("Location: ../public/admin/assign_subscription.php");
            exit;
        }
    } else {
        flashError("Invalid plan selected.", "alert");
        header("Location: ../public/admin/assign_subscription.php");
        exit;
    }
}
header("Location: ../public/admin/subscriptions.php");
exit;
