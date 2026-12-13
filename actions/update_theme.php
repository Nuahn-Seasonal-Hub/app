<?php
// actions/update_theme.php
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/marketplace/core.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit;
}
if (!mk_csrf_ok()) {
    http_response_code(403);
    exit;
}
if (isset($_POST['theme'])) {
    $theme = $_POST['theme'] === 'dark' ? 'dark' : 'light';
    $_SESSION['theme'] = $theme;

    $stmt = $pdo->prepare("UPDATE users SET theme_preference = ? WHERE id = ?");
    $stmt->execute([$theme, (int) $_SESSION['user_id']]);
}
