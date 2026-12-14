<?php
// public/save_event.php — Create a new schedule event (with weather risk lookup & CSRF protection).
require_once("../config/init.php");
require_once("../config/csrf.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

$userId = (int) $_SESSION['user_id'];
$role   = $_SESSION['role'] ?? 'client';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: schedule.php");
    exit;
}

if (!csrf_validate($_POST['_csrf'] ?? $_POST['csrf_token'] ?? null)) {
    flashError('Invalid security token. Please try again.');
    header("Location: schedule.php");
    exit;
}

$title         = trim((string) ($_POST['title'] ?? ''));
$description   = trim((string) ($_POST['description'] ?? ''));
$location      = trim((string) ($_POST['location'] ?? ''));
$city          = trim((string) ($_POST['city'] ?? ''));
$eventType     = trim((string) ($_POST['event_type'] ?? 'appointment'));
$jobId         = !empty($_POST['job_id']) ? (int) $_POST['job_id'] : null;
$startDatetime = trim((string) ($_POST['start_datetime'] ?? ''));
$endDatetime   = trim((string) ($_POST['end_datetime'] ?? ''));

$allowedTypes = ['job', 'appointment', 'availability', 'personal', 'weather_alert'];
if (!in_array($eventType, $allowedTypes, true)) {
    $eventType = 'appointment';
}

$startTs = $startDatetime !== '' ? strtotime($startDatetime) : false;
$endTs   = $endDatetime !== '' ? strtotime($endDatetime) : false;

$errors = [];
if ($title === '') {
    $errors[] = 'Event title is required.';
}
if ($startDatetime === '' || $startTs === false) {
    $errors[] = 'A valid start date and time are required.';
}
if ($endDatetime !== '' && $endTs === false) {
    $errors[] = 'End date and time are invalid.';
}
if ($startTs !== false && $endTs !== false && $endTs < $startTs) {
    $errors[] = 'End date cannot be earlier than start date.';
}

if ($errors) {
    flashError(implode(' ', $errors));
    header("Location: schedule.php");
    exit;
}

// Always verify job ownership/assignment before linking job_id (prevents cross-user job title disclosure)
if ($jobId) {
    try {
        $isStaff = in_array($_SESSION['role'] ?? '', ['superadmin', 'manager', 'admin'], true);
        if ($isStaff) {
            $stmt = $pdo->prepare("SELECT city, location_address FROM jobs WHERE id = ? LIMIT 1");
            $stmt->execute([$jobId]);
        } else {
            $stmt = $pdo->prepare("
                SELECT j.city, j.location_address
                FROM jobs j
                WHERE j.id = ?
                  AND (
                      j.client_id = ?
                      OR EXISTS (
                          SELECT 1 FROM applications a
                          WHERE a.job_id = j.id AND a.provider_id = ? AND a.status IN ('approved', 'accepted')
                      )
                  )
                LIMIT 1
            ");
            $stmt->execute([$jobId, $userId, $userId]);
        }
        $j = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($j) {
            if ($city === '') {
                $city = trim((string) ($j['city'] ?: ''));
            }
            if ($location === '' && !empty($j['location_address'])) {
                $location = (string) $j['location_address'];
            }
        } else {
            $jobId = null;
        }
    } catch (Throwable $e) {
        $jobId = null;
    }
}
if ($city === '' && $location !== '') {
    $parts = array_map('trim', explode(',', $location));
    $city = $parts[0] ?? '';
}

// Lookup weather risk from weather_forecasts
$weatherRisk = 'low';
if ($city !== '') {
    try {
        $stmt = $pdo->prepare("
            SELECT rain_probability, wind_speed
            FROM weather_forecasts
            WHERE city = ? AND forecast_date = DATE(?)
            LIMIT 1
        ");
        $stmt->execute([$city, $startDatetime]);
        $forecast = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($forecast) {
            $rain = (int) ($forecast['rain_probability'] ?? 0);
            $wind = (float) ($forecast['wind_speed'] ?? 0);
            if ($rain >= 70 || $wind >= 40) {
                $weatherRisk = 'high';
            } elseif ($rain >= 40 || $wind >= 20) {
                $weatherRisk = 'moderate';
            }
        }
    } catch (Throwable $e) {
        $weatherRisk = 'low';
    }
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO schedule_events (
            user_id, role, job_id, title, event_type, description,
            location, city, start_datetime, end_datetime,
            weather_risk, status, created_at
        ) VALUES (
            :user_id, :role, :job_id, :title, :event_type, :description,
            :location, :city, :start_datetime, :end_datetime,
            :weather_risk, 'scheduled', NOW()
        )
    ");
    $stmt->execute([
        'user_id'        => $userId,
        'role'           => $role,
        'job_id'         => $jobId,
        'title'          => $title,
        'event_type'     => $eventType,
        'description'    => $description,
        'location'       => $location,
        'city'           => $city,
        'start_datetime' => date('Y-m-d H:i:s', $startTs),
        'end_datetime'   => $endTs !== false ? date('Y-m-d H:i:s', $endTs) : null,
        'weather_risk'   => $weatherRisk,
    ]);
    flashSuccess('Event scheduled successfully.');
} catch (Throwable $e) {
    flashError('Could not save event. Please ensure database migrations have been applied.');
}

header("Location: schedule.php");
exit;
