<?php
// actions/save_job.php
require_once("../config/init.php");
require_once __DIR__ . '/../includes/marketplace/core.php';
requireLogin('provider');

$provider_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['job_id'])) {
    if (!mk_csrf_ok()) {
        flashError("Your session expired. Please refresh and try again.");
        header("Location: ../public/jobs.php");
        exit;
    }
    $job_id = (int)$_POST['job_id'];

    // Verify job exists and is posted
    $chk = $pdo->prepare("SELECT 1 FROM jobs WHERE id = ? AND status = 'posted' LIMIT 1");
    $chk->execute([$job_id]);
    if (!$chk->fetchColumn()) {
        flashError("That job is no longer available.");
        header("Location: ../public/jobs.php");
        exit;
    }

    // Insert or ignore if already saved
    $stmt = $pdo->prepare("INSERT IGNORE INTO saved_jobs (provider_id, job_id) VALUES (?, ?)");
    $stmt->execute([$provider_id, $job_id]);

    // Audit log
    $log = $pdo->prepare("INSERT INTO audit_logs (action, target_user_id, job_id, created_at) VALUES (?, ?, ?, NOW())");
    $log->execute(["Job saved", $provider_id, $job_id]);

    flashSuccess("Job saved successfully.");
    header("Location: ../public/jobs.php");
    exit;
} else {
    flashError("Invalid request.");
    header("Location: ../public/jobs.php");
    exit;
}
