<?php
// public/get_events.php — FullCalendar JSON feed for schedule_events.
require_once("../config/init.php");

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode([]);
    exit;
}

$userId  = (int) $_SESSION['user_id'];
$role    = $_SESSION['role'] ?? 'client';
$isStaff = in_array($role, ['superadmin', 'manager', 'admin'], true);

$start = $_GET['start'] ?? null;
$end   = $_GET['end'] ?? null;

try {
    if ($isStaff) {
        if ($start && $end) {
            $stmt = $pdo->prepare("
                SELECT se.*, j.title AS job_title
                FROM schedule_events se
                LEFT JOIN jobs j ON j.id = se.job_id
                WHERE se.start_datetime BETWEEN ? AND ?
                ORDER BY se.start_datetime ASC
            ");
            $stmt->execute([$start, $end]);
        } else {
            $stmt = $pdo->query("
                SELECT se.*, j.title AS job_title
                FROM schedule_events se
                LEFT JOIN jobs j ON j.id = se.job_id
                ORDER BY se.start_datetime ASC
            ");
        }
    } else {
        if ($start && $end) {
            $stmt = $pdo->prepare("
                SELECT se.*, j.title AS job_title
                FROM schedule_events se
                LEFT JOIN jobs j ON j.id = se.job_id
                WHERE se.user_id = ? AND se.start_datetime BETWEEN ? AND ?
                ORDER BY se.start_datetime ASC
            ");
            $stmt->execute([$userId, $start, $end]);
        } else {
            $stmt = $pdo->prepare("
                SELECT se.*, j.title AS job_title
                FROM schedule_events se
                LEFT JOIN jobs j ON j.id = se.job_id
                WHERE se.user_id = ?
                ORDER BY se.start_datetime ASC
            ");
            $stmt->execute([$userId]);
        }
    }

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    echo json_encode([]);
    exit;
}

$riskColors = [
    'severe'   => '#b91c1c',
    'high'     => '#dc2626',
    'moderate' => '#d97706',
    'low'      => '#0f766e',
    'none'     => '#0f5e8c',
];

$out = [];
foreach ($rows as $row) {
    $risk = $row['weather_risk'] ?? 'low';
    $out[] = [
        'id'              => (int) $row['id'],
        'title'           => $row['title'],
        'start'           => date('c', strtotime($row['start_datetime'])),
        'end'             => !empty($row['end_datetime']) ? date('c', strtotime($row['end_datetime'])) : null,
        'backgroundColor' => $riskColors[$risk] ?? '#0f766e',
        'borderColor'     => $riskColors[$risk] ?? '#0f766e',
        'extendedProps'   => [
            'description'  => $row['description'] ?? '',
            'location'     => $row['location'] ?? '',
            'city'         => $row['city'] ?? '',
            'weather_risk' => $risk,
            'status'       => $row['status'] ?? 'scheduled',
            'event_type'   => $row['event_type'] ?? 'appointment',
            'job_id'       => $row['job_id'] ? (int) $row['job_id'] : null,
            'job_title'    => $row['job_title'] ?? null,
        ],
    ];
}

// Merge active/scheduled marketplace bookings (tasks) so Client, Provider & Staff schedules stay in sync
try {
    $tSql = "SELECT id, title, service, status, address, scheduled_for, created_at
             FROM tasks
             WHERE status IN ('confirmed','on_the_way','arrived','in_progress','paused','pending_approval','awaiting_payment')";
    $tParams = [];
    if (!$isStaff) {
        $tSql .= " AND (client_id = ? OR contractor_id = ?)";
        $tParams[] = $userId;
        $tParams[] = $userId;
    }
    $tSql .= " ORDER BY COALESCE(scheduled_for, created_at) DESC LIMIT 100";
    $tSt = $pdo->prepare($tSql);
    $tSt->execute($tParams);
    foreach ($tSt->fetchAll(PDO::FETCH_ASSOC) as $tk) {
        $whenStr = !empty($tk['scheduled_for']) ? $tk['scheduled_for'] : $tk['created_at'];
        $ts = strtotime((string) $whenStr);
        if ($ts === false) continue;
        $out[] = [
            'id'              => 'task-' . (int) $tk['id'],
            'title'           => $tk['title'],
            'start'           => date('c', $ts),
            'end'             => date('c', $ts + 3600),
            'url'             => nu_url('public/track.php') . '?id=' . (int) $tk['id'],
            'backgroundColor' => '#0f5e8c',
            'borderColor'     => '#0f5e8c',
            'editable'        => false,
            'extendedProps'   => [
                'description'  => ucfirst(str_replace('_', ' ', (string) $tk['status'])),
                'location'     => $tk['address'] ?? '',
                'city'         => '',
                'weather_risk' => 'none',
                'status'       => $tk['status'],
                'event_type'   => 'job',
                'job_id'       => (int) $tk['id'],
                'job_title'    => $tk['title'],
            ],
        ];
    }
} catch (Throwable $e) {
}

echo json_encode($out);
