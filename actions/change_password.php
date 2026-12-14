<?php
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/csrf.php';

requireLogin();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_validate($_POST['_csrf'] ?? null)) {
    flashError('Your session expired. Please refresh and try again.');
    header("Location: ../public/profile.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$current_password = (string) ($_POST['current_password'] ?? '');
$new_password = (string) ($_POST['new_password'] ?? '');
$confirm_password = (string) ($_POST['confirm_password'] ?? '');

// Fetch current user
$stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user || !password_verify($current_password, (string) $user['password'])) {
    flashError('Your current password is incorrect.');
    header("Location: ../public/profile.php");
    exit;
}

if ($new_password !== $confirm_password) {
    flashError('New password and confirmation do not match.');
    header("Location: ../public/profile.php");
    exit;
}

// Server-side validation rules
$errors = [];
if (strlen($new_password) < 8) {
    $errors[] = "Password must be at least 8 characters.";
}
if (!preg_match("/[A-Z]/", $new_password)) {
    $errors[] = "Password must contain at least one uppercase letter.";
}
if (!preg_match("/[a-z]/", $new_password)) {
    $errors[] = "Password must contain at least one lowercase letter.";
}
if (!preg_match("/[0-9]/", $new_password)) {
    $errors[] = "Password must contain at least one number.";
}
if (!preg_match("/[\W]/", $new_password)) {
    $errors[] = "Password must contain at least one special character.";
}

if (!empty($errors)) {
    flashError(implode(' ', $errors));
    header("Location: ../public/profile.php");
    exit;
}

// Hash new password
$hashed = password_hash($new_password, PASSWORD_DEFAULT);

// Update DB
$stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
$stmt->execute([$hashed, $user_id]);

session_regenerate_id(true);
flashSuccess('Password updated successfully.');
header("Location: ../public/profile.php");
exit;
