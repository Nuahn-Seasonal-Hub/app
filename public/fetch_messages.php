<?php
// public/fetch_messages.php — JSON message feed for direct & job-scoped chat threads.
require_once("../config/init.php");

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode([]);
    exit;
}

$userId      = (int) $_SESSION['user_id'];
$otherUserId = (int) ($_GET['user_id'] ?? 0);
$jobId       = (int) ($_GET['job_id'] ?? 0);

if ($otherUserId <= 0 || $otherUserId === $userId) {
    http_response_code(400);
    echo json_encode([]);
    exit;
}

try {
    $chk = $pdo->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
    $chk->execute([$otherUserId]);
    if (!$chk->fetchColumn()) {
        http_response_code(404);
        echo json_encode([]);
        exit;
    }

    if ($jobId > 0) {
        $stmt = $pdo->prepare("
            SELECT id, sender_id, receiver_id, job_id, content, created_at, is_read
            FROM messages
            WHERE job_id = ?
              AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
            ORDER BY created_at ASC, id ASC
            LIMIT 200
        ");
        $stmt->execute([$jobId, $userId, $otherUserId, $otherUserId, $userId]);
    } else {
        $stmt = $pdo->prepare("
            SELECT id, sender_id, receiver_id, job_id, content, created_at, is_read
            FROM messages
            WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)
            ORDER BY created_at ASC, id ASC
            LIMIT 200
        ");
        $stmt->execute([$userId, $otherUserId, $otherUserId, $userId]);
    }

    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Mark received messages as read
    if ($jobId > 0) {
        $mark = $pdo->prepare("
            UPDATE messages SET is_read = 1
            WHERE sender_id = ? AND receiver_id = ? AND job_id = ? AND is_read = 0
        ");
        $mark->execute([$otherUserId, $userId, $jobId]);
    } else {
        $mark = $pdo->prepare("
            UPDATE messages SET is_read = 1
            WHERE sender_id = ? AND receiver_id = ? AND is_read = 0
        ");
        $mark->execute([$otherUserId, $userId]);
    }

    $out = [];
    foreach ($messages as $m) {
        $out[] = [
            'id'          => (int) $m['id'],
            'sender_id'   => (int) $m['sender_id'],
            'receiver_id' => (int) $m['receiver_id'],
            'job_id'      => $m['job_id'] ? (int) $m['job_id'] : null,
            'me'          => ((int) $m['sender_id'] === $userId),
            'content'     => $m['content'],
            'is_read'     => (int) $m['is_read'],
            'time'        => date('M j, g:i A', strtotime($m['created_at'])),
            'created_at'  => $m['created_at'],
        ];
    }

    echo json_encode($out);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([]);
}
