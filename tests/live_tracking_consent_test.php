<?php
// Run against an isolated, local MySQL/MariaDB server: php tests/live_tracking_consent_test.php /path/to/socket (or a loopback TCP port)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../services/LiveTrackingService.php';

$endpoint = $argv[1] ?? '';
if (ctype_digit($endpoint) && (int) $endpoint > 0 && (int) $endpoint < 65536) {
    $dsn = 'mysql:host=127.0.0.1;port=' . (int) $endpoint;
} elseif ($endpoint !== '' && !str_contains($endpoint, ';') && is_readable($endpoint) && filetype($endpoint) === 'socket') {
    $dsn = 'mysql:unix_socket=' . $endpoint;
} else {
    throw new RuntimeException('Supply a local test database socket or loopback TCP port.');
}
$user = getenv('TRACKING_TEST_DB_USER') ?: 'root';
$pass = getenv('TRACKING_TEST_DB_PASSWORD') ?: '';
$db = new PDO($dsn, $user, $pass);
$testDb = 'tracking_test_' . bin2hex(random_bytes(8));
$db->exec("CREATE DATABASE `$testDb`");
$db->exec("USE `$testDb`");
$second = new PDO($dsn . ';dbname=' . $testDb, $user, $pass);

function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
function rejected(callable $action, string $message): void {
    try { $action(); } catch (DomainException $e) { check(true, $message); return; }
    check(false, $message);
}

try {
    $db->exec('CREATE TABLE tasks (id int PRIMARY KEY, contractor_id int NOT NULL,
        status varchar(30) NOT NULL, eta_minutes int DEFAULT NULL) ENGINE=InnoDB');
    $db->exec("INSERT INTO tasks VALUES (1, 42, 'on_the_way', 5), (2, 42, 'on_the_way', 6)");
    $job = ['id' => 1, 'status' => 'on_the_way', 'lat' => 53.52, 'lng' => -113.5, 'eta_minutes' => 5];
    $otherJob = array_replace($job, ['id' => 2]);
    putenv('GOOGLE_MAPS_SERVER_KEY=synthetic-tracking-key');
    $route = static fn () => [200, '{"routes":[{"duration":"200s","distanceMeters":2500}]}'];
    $ping = static fn (int $generation, ?callable $transport = null) => LiveTrackingService::recordPing(
        $db, $job, 42, ['lat' => 53.545, 'lng' => -113.49, 'sharing_generation' => $generation], $transport ?? $route
    );
    $initial = LiveTrackingService::getSnapshot($db, $job)['tracking'];
    check(!$initial['sharing_paused'] && !$initial['active'] && $initial['sharing_generation'] === 0, 'No first GPS fix is distinct from Pause');
    $paused = LiveTrackingService::setSharingPaused($db, $job, 42, true)['tracking'];
    check($paused['sharing_paused'] && $paused['lat'] === null && $paused['arrival_iso'] === null && $paused['eta_label'] === '', 'Pause before first fix persists without location or ETA');
    check((int) $db->query('SELECT COUNT(*) FROM task_live_tracking')->fetchColumn() === 0, 'Pause does not create fake coordinates');
    check(!LiveTrackingService::getSnapshot($db, $otherJob)['tracking']['sharing_paused'], 'Pause is isolated to the job');
    check(LiveTrackingService::getSnapshot($second, $job)['tracking']['sharing_paused'], 'Another connection or reload reads Pause');
    rejected(fn () => $ping($paused['sharing_generation']), 'Ordinary GPS callback cannot resume even with current generation');
    rejected(fn () => LiveTrackingService::setSharingPaused($db, $job, 99, false, $paused['sharing_generation']), 'Only assigned provider can resume');
    $resumed = LiveTrackingService::setSharingPaused($db, $job, 42, false, $paused['sharing_generation'])['tracking'];
    check(!$resumed['sharing_paused'] && !$resumed['active'] && $resumed['lat'] === null, 'Resume waits for fresh GPS');
    rejected(fn () => $ping(0), 'Old ping cannot be saved after Resume');
    // Pause and Resume while the mocked route calculation is in flight.
    $generation = $resumed['sharing_generation'];
    rejected(fn () => $ping($generation, static function () use ($second, $job, $route) {
        $p = LiveTrackingService::setSharingPaused($second, $job, 42, true)['tracking'];
        LiveTrackingService::setSharingPaused($second, $job, 42, false, $p['sharing_generation']);
        return $route();
    }), 'Late route callback cannot write across Pause and Resume');
    $current = LiveTrackingService::getSnapshot($second, $job)['tracking'];
    $live = $ping($current['sharing_generation'])['tracking'];
    check($live['active'] && $live['lat'] === 53.545, 'Fresh GPS after explicit Resume is published');
    $pausedAgain = LiveTrackingService::setSharingPaused($second, $job, 42, true)['tracking'];
    check($pausedAgain['sharing_paused'] && !$pausedAgain['active'] && $pausedAgain['lat'] === null
        && $pausedAgain['eta_label'] === '' && !$pausedAgain['arriving_soon'], 'Pause hides prior pin and live ETA');
    rejected(fn () => LiveTrackingService::setSharingPaused($db, $job, 42, false, $current['sharing_generation']), 'Stale Resume cannot override newer Pause');
    $resumedAgain = LiveTrackingService::setSharingPaused($db, $job, 42, false, $pausedAgain['sharing_generation'])['tracking'];
    check(!$resumedAgain['active'] && $resumedAgain['lat'] === null, 'Old point is not re-published during Resume');
    $db->exec("UPDATE tasks SET status = 'arrived' WHERE id = 1");
    LiveTrackingService::stopSharing($db, 1, 42);
    rejected(fn () => $ping($resumedAgain['sharing_generation']), 'Arrival rejects further GPS updates');
} finally {
    $db->exec("DROP DATABASE `$testDb`");
}
