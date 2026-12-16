<?php
// actions/update_application.php
require_once("../config/init.php");
require_once __DIR__ . '/../includes/marketplace/core.php';
requireLogin();

$role = (string) ($_SESSION['role'] ?? '');
$isClient = ($role === 'client');
$allowedRoles = ['client', 'manager', 'admin', 'superadmin'];
$returnUrl = $isClient ? '../public/client_applications.php' : '../public/manage_applications.php';

if (!in_array($role, $allowedRoles, true)) {
    flashError("Unauthorized action.");
    redirectByRole($role);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !mk_csrf_ok()) {
    flashError("Your session expired. Please refresh and try again.");
    header("Location: " . $returnUrl);
    exit;
}

$application_id = intval($_POST['application_id'] ?? 0);
$status = null;

if (isset($_POST['approve'])) {
    $status = 'approved';
} elseif (isset($_POST['reject'])) {
    $status = 'rejected';
}

if ($status && $application_id > 0) {
    // Fetch job + provider + client info first to verify existence and ownership
    $fetch = $pdo->prepare("
        SELECT applications.job_id, applications.provider_id, jobs.title, jobs.client_id,
               providers.email AS provider_email, clients.email AS client_email
        FROM applications
        JOIN jobs ON applications.job_id = jobs.id
        JOIN users AS providers ON applications.provider_id = providers.id
        JOIN users AS clients ON jobs.client_id = clients.id
        WHERE applications.id = ?
    ");
    $fetch->execute([$application_id]);
    $app = $fetch->fetch(PDO::FETCH_ASSOC);

    if (!$app) {
        flashError("Application not found.");
        header("Location: " . $returnUrl);
        exit;
    }

    if ($isClient && (int) $app['client_id'] !== (int) $_SESSION['user_id']) {
        flashError("Unauthorized action.");
        header("Location: " . $returnUrl);
        exit;
    }

    // Update application status
    $stmt = $pdo->prepare("UPDATE applications SET status = ? WHERE id = ?");
    $stmt->execute([$status, $application_id]);

    // Audit log entry
    $log = $pdo->prepare("INSERT INTO audit_logs (action, target_user_id, job_id, created_at, performed_by, role) 
                          VALUES (?, ?, ?, NOW(), ?, ?)");
    $log->execute([
        "Application $status",
        $app['provider_id'],
        $app['job_id'],
        $_SESSION['user_id'],
        $role
    ]);

    // Notify provider via Resend (strip CR/LF from job title to prevent mail header injection)
    require_once __DIR__ . '/../includes/onboarding.php';
    $safeTitle = preg_replace('/[\r\n]+/', ' ', (string) ($app['title'] ?? ''));
    $providerSubject = "Your application for '{$safeTitle}' has been $status";
    $providerIntro = "Your application for the job '{$safeTitle}' has been {$status} by {$role}.";
    $providerBody = "Hello,\n\n{$providerIntro}\n\nRegards,\nNuahn Seasonal Hub";
    $providerHtml = ob_email_template([
        'heading'  => 'Application ' . ucfirst($status),
        'greeting' => 'Hello,',
        'intro'    => $providerIntro,
    ]);
    ob_send_email($app['provider_email'], $providerSubject, $providerHtml, $providerBody, true);

    // Notify client via Resend
    if (!$isClient) {
        $clientSubject = "Application for your job '{$safeTitle}' has been $status";
        $clientIntro = "An application for your job '{$safeTitle}' has been {$status} by {$role}.";
        $clientBody = "Hello,\n\n{$clientIntro}\n\nRegards,\nNuahn Seasonal Hub";
        $clientHtml = ob_email_template([
            'heading'  => 'Application ' . ucfirst($status),
            'greeting' => 'Hello,',
            'intro'    => $clientIntro,
        ]);
        ob_send_email($app['client_email'], $clientSubject, $clientHtml, $clientBody, true);
    }

    flashSuccess("Application $status successfully.");
}

header("Location: " . $returnUrl);
exit;
