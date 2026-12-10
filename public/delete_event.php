<?php
// public/delete_event.php — Delete a schedule event with CSRF & ownership validation.
require_once("../config/init.php");
require_once("../config/csrf.php");

$isAjax = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
    || isset($_SERVER['HTTP_X_REQUESTED_WITH']);

if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Login required.']);
        exit;
    }
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: schedule.php");
    exit;
}

$input = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
    ? (json_decode((string) file_get_contents('php://input'), true) ?: [])
    : $_POST;

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['_csrf'] ?? ($input['csrf_token'] ?? null));
if (!csrf_validate($token)) {
    if ($isAjax) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
        exit;
    }
    $_SESSION['flash_error'] = 'Invalid security token.';
    header("Location: schedule.php");
    exit;
}

$userId  = (int) $_SESSION['user_id'];
$role    = $_SESSION['role'] ?? 'client';
$isStaff = in_array($role, ['superadmin', 'manager', 'admin'], true);
$eventId = (int) ($input['event_id'] ?? $input['id'] ?? 0);

$respond = function (bool $ok, string $msg) use ($isAjax) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => $ok, 'message' => $msg]);
        exit;
    }
    $_SESSION[$ok ? 'flash_success' : 'flash_error'] = $msg;
    header("Location: schedule.php");
    exit;
};

if ($eventId <= 0) {
    $respond(false, 'Invalid event.');
}

$stmt = $pdo->prepare("SELECT id, user_id FROM schedule_events WHERE id = ? LIMIT 1");
$stmt->execute([$eventId]);
$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    $respond(false, 'Event not found.');
}

if (!$isStaff && (int) $event['user_id'] !== $userId) {
    if ($isAjax) {
        http_response_code(403);
    }
    $respond(false, 'Permission denied.');
}

$del = $pdo->prepare("DELETE FROM schedule_events WHERE id = ?");
$ok  = $del->execute([$eventId]);
$respond((bool) $ok, $ok ? 'Event deleted.' : 'Unable to delete event.');
