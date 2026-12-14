<?php
// public/update_event.php — Update a schedule event (JSON or form POST) with CSRF & ownership checks.
require_once("../config/init.php");
require_once("../config/csrf.php");

$isJson = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
    || isset($_SERVER['HTTP_X_REQUESTED_WITH']);

if ($isJson) {
    header('Content-Type: application/json');
}

if (!isset($_SESSION['user_id'])) {
    if ($isJson) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Authentication required.']);
        exit;
    }
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($isJson) {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
        exit;
    }
    header("Location: schedule.php");
    exit;
}

$input = $isJson ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : $_POST;
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['_csrf'] ?? ($input['csrf_token'] ?? null));
if (!csrf_validate($token)) {
    if ($isJson) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
        exit;
    }
    flashError('Invalid security token.');
    header("Location: schedule.php");
    exit;
}

$userId  = (int) $_SESSION['user_id'];
$role    = $_SESSION['role'] ?? 'client';
$isStaff = in_array($role, ['superadmin', 'manager', 'admin'], true);

$eventId       = (int) ($input['id'] ?? $input['event_id'] ?? 0);
$title         = trim((string) ($input['title'] ?? ''));
$startDatetime = trim((string) ($input['start'] ?? $input['start_datetime'] ?? ''));
$endDatetime   = trim((string) ($input['end'] ?? $input['end_datetime'] ?? ''));
$status        = trim((string) ($input['status'] ?? ''));

$startTs = $startDatetime !== '' ? strtotime($startDatetime) : false;
$endTs   = $endDatetime !== '' ? strtotime($endDatetime) : false;

if ($eventId <= 0 || $startTs === false || ($endDatetime !== '' && $endTs === false) || ($endTs !== false && $endTs < $startTs)) {
    $msg = 'Invalid event data.';
    if ($isJson) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $msg]);
        exit;
    }
    flashError($msg);
    header("Location: schedule.php");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM schedule_events WHERE id = ? LIMIT 1");
$stmt->execute([$eventId]);
$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    if ($isJson) {
        echo json_encode(['success' => false, 'message' => 'Event not found.']);
        exit;
    }
    flashError('Event not found.');
    header("Location: schedule.php");
    exit;
}

if (!$isStaff && (int) $event['user_id'] !== $userId) {
    if ($isJson) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Permission denied.']);
        exit;
    }
    flashError('Permission denied.');
    header("Location: schedule.php");
    exit;
}

// Recalculate weather risk
$weatherRisk = $event['weather_risk'] ?? 'low';
if (!empty($event['city'])) {
    try {
        $wStmt = $pdo->prepare("
            SELECT rain_probability, wind_speed
            FROM weather_forecasts
            WHERE city = ? AND forecast_date = DATE(?)
            LIMIT 1
        ");
        $wStmt->execute([$event['city'], $startDatetime]);
        $forecast = $wStmt->fetch(PDO::FETCH_ASSOC);
        if ($forecast) {
            $rain = (int) ($forecast['rain_probability'] ?? 0);
            $wind = (float) ($forecast['wind_speed'] ?? 0);
            if ($rain >= 70 || $wind >= 40) {
                $weatherRisk = 'high';
            } elseif ($rain >= 40 || $wind >= 20) {
                $weatherRisk = 'moderate';
            } else {
                $weatherRisk = 'low';
            }
        }
    } catch (Throwable $e) {
    }
}

$newTitle  = $title !== '' ? $title : $event['title'];
$newStatus = in_array($status, ['scheduled', 'completed', 'cancelled'], true) ? $status : $event['status'];
$startSql  = date('Y-m-d H:i:s', $startTs);
$endSql    = $endTs !== false ? date('Y-m-d H:i:s', $endTs) : null;

$uStmt = $pdo->prepare("
    UPDATE schedule_events
    SET title = ?, start_datetime = ?, end_datetime = ?, weather_risk = ?, status = ?
    WHERE id = ?
");
$ok = $uStmt->execute([$newTitle, $startSql, $endSql, $weatherRisk, $newStatus, $eventId]);

if ($isJson) {
    echo json_encode([
        'success'      => (bool) $ok,
        'weather_risk' => $weatherRisk,
        'message'      => $ok ? 'Event updated successfully.' : 'Unable to update event.',
    ]);
    exit;
}

if ($ok) { flashSuccess('Event updated successfully.'); } else { flashError('Unable to update event.'); }
header("Location: schedule.php");
exit;
