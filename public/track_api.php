<?php
// public/track_api.php — JSON API for Uber-style live provider en-route tracking & ETA.
//   GET  ?id=<task_id>  — Returns current job status, destination pin, live provider coords, heading, ETA & polyline.
//   POST                — Assigned contractor pushes live GPS ping (action=ping) or changes sharing (action=stop/resume).
//                         Requires valid session, provider role, task ownership, status === 'on_the_way', and CSRF token.

require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/marketplace/bootstrap.php';
require_once __DIR__ . '/../services/LiveTrackingService.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function trk_json(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    trk_json(401, ['ok' => false, 'error' => 'Sign in required.']);
}

$role = (string) ($_SESSION['role'] ?? '');
if (!in_array($role, ['client', 'provider', 'superadmin', 'manager', 'admin'], true)) {
    trk_json(403, ['ok' => false, 'error' => 'Not allowed.']);
}

if (!mk_ready()) {
    trk_json(503, ['ok' => false, 'error' => 'Service unavailable.']);
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    $taskId = (int) ($_GET['id'] ?? 0);
    $access = mk_task_access($taskId);
    if (!$access || !in_array($access[1], ['client', 'contractor', 'staff'], true)) {
        trk_json(404, ['ok' => false, 'error' => 'Job not found.']);
    }
    [$task] = $access;
    $snap = LiveTrackingService::getSnapshot(mk_db(), $task);
    trk_json(200, $snap);
}

if ($method === 'POST') {
    if ($role !== 'provider') {
        trk_json(403, ['ok' => false, 'error' => 'Only the assigned provider can update live location.']);
    }

    $raw = (string) file_get_contents('php://input');
    $json = $raw !== '' ? json_decode($raw, true) : null;
    $in = is_array($json) ? $json : $_POST;

    // Accept CSRF token via X-CSRF-Token header, POST body, or JSON body
    if (!isset($_POST['_csrf']) && isset($in['_csrf']) && is_string($in['_csrf'])) {
        $_POST['_csrf'] = $in['_csrf'];
    }
    if (!mk_csrf_ok()) {
        trk_json(403, ['ok' => false, 'error' => 'Session expired. Refresh the page and try again.']);
    }

    $taskId = (int) ($in['task_id'] ?? 0);
    $access = mk_task_access($taskId);
    if (!$access || $access[1] !== 'contractor') {
        trk_json(404, ['ok' => false, 'error' => 'Job not found.']);
    }
    [$task] = $access;

    $action = (string) ($in['action'] ?? 'ping');
    try {
        if ($action === 'stop' || $action === 'resume') {
            $generation = $in['sharing_generation'] ?? null;
            $snap = LiveTrackingService::setSharingPaused(
                mk_db(), $task, mk_uid(), $action === 'stop', is_int($generation) ? $generation : null
            );
        } elseif ($action === 'ping') {
            $snap = LiveTrackingService::recordPing(mk_db(), $task, mk_uid(), $in);
        } else {
            trk_json(422, ['ok' => false, 'error' => 'Unknown tracking action.']);
        }
        trk_json(200, $snap);
    } catch (DomainException $e) {
        $snap = LiveTrackingService::getSnapshot(mk_db(), $task);
        trk_json(409, array_replace($snap, ['ok' => false, 'error' => $e->getMessage()]));
    } catch (InvalidArgumentException $e) {
        trk_json(422, ['ok' => false, 'error' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log('track_api POST: ' . $e->getMessage());
        trk_json(500, ['ok' => false, 'error' => 'Could not save location update.']);
    }
}

header('Allow: GET, POST');
trk_json(405, ['ok' => false, 'error' => 'Method not allowed.']);
