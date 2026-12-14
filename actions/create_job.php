<?php
// actions/create_job.php — Hardened legacy job creation handler
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/marketplace/core.php';
require_once __DIR__ . '/../includes/marketplace/photos.php';

requireLogin('client');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}

if (!mk_csrf_ok()) {
    flashError('Your session expired. Please refresh and try again.');
    header('Location: ../public/jobs.php');
    exit;
}

$user_id     = (int) $_SESSION['user_id'];
$title       = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$price       = max(0.0, (float) ($_POST['price'] ?? 0));
$deadline    = !empty($_POST['deadline']) ? (string) $_POST['deadline'] : null;
$latitude    = is_numeric($_POST['latitude'] ?? null) ? (float) $_POST['latitude'] : null;
$longitude   = is_numeric($_POST['longitude'] ?? null) ? (float) $_POST['longitude'] : null;
$address     = trim((string) ($_POST['location_address'] ?? $_POST['address'] ?? ''));

if (mb_strlen($title) < 3) {
    flashError('Enter a valid job title.');
    header('Location: ../public/jobs.php');
    exit;
}

// Handle image upload strictly through GD re-encoding (strips EXIF and rejects non-images)
$image_path = null;
if (!empty($_FILES['image']['name']) && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
    try {
        $uploadDir = __DIR__ . '/../uploads/jobs';
        if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
        $re = mk_image_reencode($_FILES['image'], $uploadDir);
        if (function_exists('nu_cloudinary_enabled') && nu_cloudinary_enabled()) {
            $up = nu_cloudinary_upload($re['path'], 'jobs', 'image');
            if (!empty($up['ok']) && $up['url'] !== '') {
                @unlink($re['path']);
                $image_path = $up['url'];
            }
        }
        if ($image_path === null) {
            $image_path = $re['name'];
        }
    } catch (Throwable $e) {
        flashError($e instanceof MkError ? $e->getMessage() : 'Invalid job photo upload.');
        header('Location: ../public/jobs.php');
        exit;
    }
}

$stmt = $pdo->prepare("INSERT INTO jobs (client_id, title, description, payment_amount, location_lat, location_lng, location_address, image, status, created_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())");
$stmt->execute([$user_id, $title, $description, $price, $latitude, $longitude, $address, $image_path]);

flashSuccess('Job posted successfully!');
header('Location: ../public/jobs.php');
exit;
