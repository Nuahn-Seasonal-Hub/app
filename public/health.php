<?php
// public/health.php — Lightweight liveness & DB readiness check for Docker / Fly.io / Railway.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$ok = true;
$dbOk = false;
try {
    require_once __DIR__ . '/../config/db.php';
    if (isset($pdo) && $pdo instanceof PDO) {
        $pdo->query('SELECT 1');
        $dbOk = true;
    }
} catch (Throwable $e) {
    $ok = false;
}

if (!$dbOk) {
    $ok = false;
}
http_response_code($ok ? 200 : 503);
echo json_encode(['ok' => $ok, 'db' => $dbOk, 'ts' => gmdate('c')]);
