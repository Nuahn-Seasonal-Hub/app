<?php
// public/weather_notifications.php — Dispatch weather-risk notifications for upcoming jobs.
// Restricted to CLI (cron) or authenticated staff (superadmin / manager / admin).
require_once("../config/init.php");

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    require_once __DIR__ . '/../includes/marketplace/core.php';
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        exit('Authentication required.');
    }
    if (!in_array($_SESSION['role'] ?? '', ['superadmin', 'manager', 'admin'], true)) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !mk_csrf_ok()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'POST with valid CSRF token required.']);
        exit;
    }
}

$warningDays = 3;
$sent        = 0;

try {
    $stmt = $pdo->prepare("
        SELECT
            j.id, j.client_id, j.title, j.city, j.job_date,
            a.provider_id,
            wf.temperature, wf.rain_probability, wf.wind_speed
        FROM jobs j
        LEFT JOIN applications a ON a.job_id = j.id AND a.status IN ('accepted', 'approved')
        INNER JOIN weather_forecasts wf
            ON LOWER(wf.city) = LOWER(j.city)
           AND wf.forecast_date = j.job_date
        WHERE j.job_date BETWEEN CURDATE() AND ?
          AND j.status NOT IN ('completed', 'cancelled', 'closed')
    ");
    $endDate = date('Y-m-d', strtotime('+' . max(1, (int) $warningDays) . ' days'));
    $stmt->execute([$endDate]);
    $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $checkDup = $pdo->prepare("
        SELECT id FROM notifications
        WHERE user_id = ? AND type = 'weather' AND related_job_id = ? AND DATE(created_at) = CURDATE()
        LIMIT 1
    ");
    $insertNotif = $pdo->prepare("
        INSERT INTO notifications (user_id, title, message, type, related_job_id, is_read, created_at)
        VALUES (?, ?, ?, 'weather', ?, 0, NOW())
    ");

    foreach ($jobs as $j) {
        $rain = (int) ($j['rain_probability'] ?? 0);
        $wind = (float) ($j['wind_speed'] ?? 0);
        $temp = $j['temperature'] !== null ? (float) $j['temperature'] : null;

        if (!($rain >= 70 || $wind >= 40 || ($temp !== null && $temp <= -20))) {
            continue;
        }

        $tempPart = $temp !== null ? ", Temp {$temp}°C" : '';
        $title = "Weather Alert: {$j['title']}";
        $msg   = "High weather risk forecast in {$j['city']} on {$j['job_date']} (Precip {$rain}%, Wind {$wind} km/h{$tempPart}). Consider rescheduling if needed.";

        $recipients = array_unique(array_filter([(int) $j['client_id'], (int) ($j['provider_id'] ?? 0)]));
        foreach ($recipients as $uid) {
            $checkDup->execute([$uid, (int) $j['id']]);
            if (!$checkDup->fetchColumn()) {
                $insertNotif->execute([$uid, $title, $msg, (int) $j['id']]);
                $sent++;
            }
        }
    }
} catch (Throwable $e) {
    if ($isCli) {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Weather notification run failed.']);
    exit;
}

if ($isCli) {
    echo "Weather notifications sent: {$sent}" . PHP_EOL;
    exit(0);
}

header('Content-Type: application/json');
echo json_encode(['success' => true, 'sent' => $sent]);
