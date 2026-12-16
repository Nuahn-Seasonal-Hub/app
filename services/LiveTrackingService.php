<?php
// services/LiveTrackingService.php
// Uber-style live provider en-route GPS tracking, throttled Google Maps Platform Routes API v2
// (computeRoutes) ETA + polyline computation, and Haversine road-factor fallback.

class LiveTrackingService
{
    public const STALE_AFTER_SECONDS = 45;
    public const ARRIVING_SOON_METERS = 150;
    public const ARRIVING_SOON_SECONDS = 90;
    public const ROUTE_MIN_INTERVAL_SECONDS = 30;
    public const ROUTE_MAX_INTERVAL_SECONDS = 60;
    public const ROUTE_MIN_MOVE_METERS = 120;
    public const ROUTE_ERROR_COOLDOWN_SECONDS = 180;

    private static bool $schemaEnsured = false;

    /**
     * Idempotently ensure task_live_tracking exists (safe on shared hosts without migration CLI).
     */
    public static function ensureSchema(PDO $db): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        try {
            if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
                return;
            }
            $db->exec(
                "CREATE TABLE IF NOT EXISTS `task_live_tracking` (
                  `task_id` int NOT NULL,
                  `contractor_id` int NOT NULL,
                  `lat` decimal(9,6) NOT NULL,
                  `lng` decimal(9,6) NOT NULL,
                  `heading` smallint unsigned DEFAULT NULL,
                  `speed_mps` decimal(6,2) DEFAULT NULL,
                  `accuracy_m` smallint unsigned DEFAULT NULL,
                  `eta_seconds` int unsigned DEFAULT NULL,
                  `distance_meters` int unsigned DEFAULT NULL,
                  `route_polyline` mediumtext COLLATE utf8mb4_unicode_ci,
                  `route_source` enum('google_routes','haversine') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'haversine',
                  `route_computed_at` datetime DEFAULT NULL,
                  `route_origin_lat` decimal(9,6) DEFAULT NULL,
                  `route_origin_lng` decimal(9,6) DEFAULT NULL,
                  `route_error_until` datetime DEFAULT NULL,
                  `is_sharing` tinyint(1) NOT NULL DEFAULT 1,
                  `baseline_eta_seconds` int unsigned DEFAULT NULL,
                  `notified_arriving_at` datetime DEFAULT NULL,
                  `notified_delay_at` datetime DEFAULT NULL,
                  `notified_paused_at` datetime DEFAULT NULL,
                  `last_event_type` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                  `last_event_title` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                  `last_event_body` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                  `last_event_at` datetime DEFAULT NULL,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`task_id`),
                  KEY `idx_tlt_contractor` (`contractor_id`, `updated_at`),
                  CONSTRAINT `fk_tlt_task` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            $db->exec("CREATE TABLE IF NOT EXISTS `task_tracking_consent` (
                  `task_id` int NOT NULL,
                  `contractor_id` int NOT NULL,
                  `paused` tinyint(1) NOT NULL,
                  `generation` int unsigned NOT NULL,
                  PRIMARY KEY (`task_id`),
                  CONSTRAINT `fk_ttc_task` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            // Idempotently add milestone columns if table was created prior to notifications support
            $cols = [
                'baseline_eta_seconds' => 'int unsigned DEFAULT NULL',
                'notified_arriving_at' => 'datetime DEFAULT NULL',
                'notified_delay_at'    => 'datetime DEFAULT NULL',
                'notified_paused_at'   => 'datetime DEFAULT NULL',
                'last_event_type'      => 'varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL',
                'last_event_title'     => 'varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL',
                'last_event_body'      => 'varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL',
                'last_event_at'        => 'datetime DEFAULT NULL',
            ];
            $existingCols = $db->query("SHOW COLUMNS FROM `task_live_tracking`")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($cols as $col => $def) {
                if (!in_array($col, $existingCols, true)) {
                    $db->exec("ALTER TABLE `task_live_tracking` ADD COLUMN `$col` $def");
                }
            }
            self::$schemaEnsured = true;
        } catch (Throwable $e) {
            error_log('LiveTrackingService::ensureSchema: ' . $e->getMessage());
        }
    }

    /** Great-circle distance in meters. */
    public static function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000.0;
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $dp = $p2 - $p1;
        $dl = deg2rad($lng2 - $lng1);
        $a = sin($dp / 2.0) ** 2 + cos($p1) * cos($p2) * sin($dl / 2.0) ** 2;
        return 2.0 * $r * asin(min(1.0, sqrt($a)));
    }

    /** Compass bearing (0..359 degrees, clockwise from North) between two points. */
    public static function bearingDegrees(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $dl = deg2rad($lng2 - $lng1);
        $y = sin($dl) * cos($p2);
        $x = cos($p1) * sin($p2) - sin($p1) * cos($p2) * cos($dl);
        $deg = (int) round(rad2deg(atan2($y, $x)));
        return ($deg + 360) % 360;
    }

    /** Parse Google Routes API duration string (e.g. "482s" or "482.4s") to integer seconds. */
    public static function parseGoogleDurationSeconds(?string $duration): ?int
    {
        if ($duration === null) {
            return null;
        }
        if (preg_match('/^\s*(\d+(?:\.\d+)?)s\s*$/', $duration, $m)) {
            return max(0, (int) round((float) $m[1]));
        }
        return null;
    }

    /**
     * Road-factor Haversine fallback when Google Routes API is unconfigured, throttled, or unavailable.
     * Applies a 1.32x urban road multiplier and blends observed GPS speed with a 36 km/h urban baseline.
     */
    public static function estimateFallbackEta(float $straightMeters, ?float $speedMps = null): array
    {
        $straightMeters = max(0.0, $straightMeters);
        if ($straightMeters <= 30.0) {
            return ['distance_meters' => (int) round($straightMeters), 'eta_seconds' => 30];
        }
        $roadMeters = (int) round($straightMeters * 1.32);
        $baseSpeed = 10.0; // ~36 km/h urban average
        if ($speedMps !== null && $speedMps >= 2.0 && $speedMps <= 35.0) {
            // Smoothly blend live speed (60%) with urban baseline (40%) to prevent wild jumps at traffic lights
            $effectiveSpeed = ($speedMps * 0.6) + ($baseSpeed * 0.4);
        } else {
            $effectiveSpeed = $baseSpeed;
        }
        $etaSeconds = max(30, (int) round($roadMeters / max(3.0, $effectiveSpeed)));
        return ['distance_meters' => $roadMeters, 'eta_seconds' => $etaSeconds];
    }

    public static function formatEtaLabel(?int $seconds): string
    {
        if ($seconds === null) {
            return '';
        }
        if ($seconds < 60) {
            return '< 1 min';
        }
        $mins = (int) round($seconds / 60);
        if ($mins < 60) {
            return $mins . ' min';
        }
        $hrs = intdiv($mins, 60);
        $rem = $mins % 60;
        return $rem > 0 ? ($hrs . ' hr ' . $rem . ' min') : ($hrs . ' hr');
    }

    public static function formatDistanceLabel(?int $meters): string
    {
        if ($meters === null) {
            return '';
        }
        if ($meters < 1000) {
            $rounded = (int) (round($meters / 10) * 10);
            return max(10, $rounded) . ' m';
        }
        return number_format($meters / 1000, 1) . ' km';
    }

    /** Resolve the server-side Google Maps API key (prefers dedicated server key, falls back to map config). */
    public static function googleApiKey(): string
    {
        $srv = getenv('GOOGLE_MAPS_SERVER_KEY');
        if (is_string($srv) && trim($srv) !== '') {
            return trim($srv);
        }
        if (function_exists('nu_map_config')) {
            $cfg = nu_map_config();
            if (!empty($cfg['google_maps_key'])) {
                return trim((string) $cfg['google_maps_key']);
            }
        }
        $env = getenv('GOOGLE_MAPS_API_KEY');
        return is_string($env) ? trim($env) : '';
    }

    /**
     * Call Google Maps Platform Routes API v2 (computeRoutes) server-side.
     * Returns ['ok' => bool, 'eta_seconds' => ?int, 'distance_meters' => ?int, 'polyline' => ?string, 'halted' => bool, 'http_code' => int].
     */
    public static function computeGoogleRoute(
        float $origLat,
        float $origLng,
        float $destLat,
        float $destLng,
        ?int $heading = null,
        ?callable $httpTransport = null,
        ?string $apiKeyOverride = null
    ): array {
        $apiKey = $apiKeyOverride !== null ? trim($apiKeyOverride) : self::googleApiKey();
        if ($apiKey === '') {
            return ['ok' => false, 'halted' => false, 'http_code' => 0, 'error' => 'missing_key'];
        }

        $originLoc = [
            'latLng' => [
                'latitude' => round($origLat, 6),
                'longitude' => round($origLng, 6),
            ],
        ];
        if ($heading !== null && $heading >= 0 && $heading <= 359) {
            $originLoc['heading'] = $heading;
        }

        $payload = [
            'origin' => ['location' => $originLoc],
            'destination' => [
                'location' => [
                    'latLng' => [
                        'latitude' => round($destLat, 6),
                        'longitude' => round($destLng, 6),
                    ],
                ],
            ],
            'travelMode' => 'DRIVE',
            'routingPreference' => 'TRAFFIC_AWARE',
            'languageCode' => 'en-CA',
            'units' => 'METRIC',
        ];

        $url = 'https://routes.googleapis.com/directions/v2:computeRoutes';
        $headers = [
            'Content-Type: application/json',
            'X-Goog-Api-Key: ' . $apiKey,
            'X-Goog-FieldMask: routes.duration,routes.distanceMeters,routes.polyline.encodedPolyline',
            'X-Goog-Maps-Solution-ID: gmp_git_agentskills_v1',
        ];
        $body = json_encode($payload);

        if ($httpTransport !== null) {
            [$code, $respBody] = $httpTransport($url, $headers, $body);
        } elseif (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 5,
            ]);
            $respBody = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($respBody === false) {
                return ['ok' => false, 'halted' => false, 'http_code' => 0, 'error' => 'curl_failed'];
            }
        } else {
            return ['ok' => false, 'halted' => false, 'http_code' => 0, 'error' => 'no_curl'];
        }

        // Guardrail: halt retries on 400 / 403 / 429
        if (in_array((int) $code, [400, 403, 429], true)) {
            return ['ok' => false, 'halted' => true, 'http_code' => (int) $code, 'error' => 'routes_http_' . $code];
        }
        if ((int) $code < 200 || (int) $code >= 300) {
            return ['ok' => false, 'halted' => false, 'http_code' => (int) $code, 'error' => 'routes_http_' . $code];
        }

        $json = is_string($respBody) ? json_decode($respBody, true) : (is_array($respBody) ? $respBody : null);
        $route = is_array($json) && !empty($json['routes'][0]) ? $json['routes'][0] : null;
        if (!is_array($route)) {
            return ['ok' => false, 'halted' => false, 'http_code' => (int) $code, 'error' => 'no_route'];
        }

        $etaSec = self::parseGoogleDurationSeconds(isset($route['duration']) ? (string) $route['duration'] : null);
        $distM = isset($route['distanceMeters']) ? max(0, (int) $route['distanceMeters']) : null;
        $poly = isset($route['polyline']['encodedPolyline']) ? (string) $route['polyline']['encodedPolyline'] : null;

        if ($etaSec === null && $distM === null) {
            return ['ok' => false, 'halted' => false, 'http_code' => (int) $code, 'error' => 'empty_route'];
        }

        return [
            'ok' => true,
            'halted' => false,
            'http_code' => (int) $code,
            'eta_seconds' => $etaSec,
            'distance_meters' => $distM,
            'polyline' => $poly,
        ];
    }

    /**
     * Decide whether to call Google Routes API on this ping based on throttle windows & movement.
     */
    public static function shouldRecomputeRoute(?array $existing, float $lat, float $lng, int $nowTs): bool
    {
        if (!$existing || empty($existing['route_computed_at'])) {
            return true;
        }
        if (!empty($existing['route_error_until'])) {
            $errUntil = strtotime($existing['route_error_until'] . ' UTC');
            if ($errUntil !== false && $errUntil > $nowTs) {
                return false;
            }
        }
        $lastTs = strtotime($existing['route_computed_at'] . ' UTC');
        if ($lastTs === false) {
            return true;
        }
        $elapsed = max(0, $nowTs - $lastTs);
        if ($elapsed >= self::ROUTE_MAX_INTERVAL_SECONDS) {
            return true;
        }
        if ($elapsed >= self::ROUTE_MIN_INTERVAL_SECONDS
            && $existing['route_origin_lat'] !== null
            && $existing['route_origin_lng'] !== null
        ) {
            $moved = self::haversineMeters(
                (float) $existing['route_origin_lat'],
                (float) $existing['route_origin_lng'],
                $lat,
                $lng
            );
            if ($moved >= self::ROUTE_MIN_MOVE_METERS) {
                return true;
            }
        }
        return false;
    }

    /** Read consent and the last fix from one database snapshot. Older stopped rows remain paused. */
    private static function trackingState(PDO $db, int $taskId): array
    {
        $st = $db->prepare(
            'SELECT l.*, t.status AS job_status, t.contractor_id AS assigned_contractor,
                    COALESCE(c.paused, l.is_sharing = 0, 0) AS sharing_paused,
                    COALESCE(c.generation, 0) AS sharing_generation
             FROM tasks t
             LEFT JOIN task_live_tracking l ON l.task_id = t.id AND l.contractor_id = t.contractor_id
             LEFT JOIN task_tracking_consent c ON c.task_id = t.id AND c.contractor_id = t.contractor_id
             WHERE t.id = ?'
        );
        $st->execute([$taskId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** Serialize consent changes and the final GPS write for this job, not the route lookup. */
    private static function withTrackingLock(PDO $db, int $taskId, int $contractorId, callable $operation): bool
    {
        $db->beginTransaction();
        try {
            $st = $db->prepare('SELECT contractor_id, status FROM tasks WHERE id = ? FOR UPDATE');
            $st->execute([$taskId]);
            $current = $st->fetch(PDO::FETCH_ASSOC);
            $result = $current && (int) $current['contractor_id'] === $contractorId
                && $current['status'] === 'on_the_way' && $operation();
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /** Persist explicit Pause/Resume, even when there is no GPS sample yet. */
    public static function setSharingPaused(PDO $db, array $task, int $contractorId, bool $paused, ?int $expectedGeneration = null): array
    {
        self::ensureSchema($db);
        $taskId = (int) $task['id'];
        $notify = false;
        $accepted = self::withTrackingLock($db, $taskId, $contractorId, function () use ($db, $taskId, $contractorId, $paused, $expectedGeneration, &$notify): bool {
            $current = self::trackingState($db, $taskId);
            if (!$paused && $expectedGeneration !== (int) $current['sharing_generation']) {
                throw new DomainException('Sharing changed. Check the current status before resuming.');
            }
            if ((bool) $current['sharing_paused'] === $paused) {
                return true;
            }
            $db->prepare(
                'INSERT INTO task_tracking_consent (task_id, contractor_id, paused, generation)
                 VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE contractor_id = VALUES(contractor_id),
                 paused = VALUES(paused), generation = VALUES(generation)'
            )->execute([$taskId, $contractorId, (int) $paused, (int) $current['sharing_generation'] + 1]);
            if ($paused) {
                $notify = !empty($current['is_sharing']);
                $db->prepare('UPDATE task_live_tracking SET is_sharing = 0 WHERE task_id = ? AND contractor_id = ?')
                    ->execute([$taskId, $contractorId]);
                // The mirrored estimate must not look live in server-rendered cards while paused.
                $db->prepare('UPDATE tasks SET eta_minutes = NULL WHERE id = ?')->execute([$taskId]);
            }
            return true;
        });
        if (!$accepted) {
            throw new DomainException('Live location sharing is only active while you are on the way.');
        }
        if ($notify) {
            require_once __DIR__ . '/TrackingNotificationService.php';
            TrackingNotificationService::notifyMilestone($db, $task, 'sharing_paused');
        }
        return self::getSnapshot($db, $task);
    }

    /**
     * Record a live GPS ping from the assigned contractor, refresh ETA/polyline (throttled), and return snapshot.
     */
    public static function recordPing(
        PDO $db,
        array $task,
        int $contractorId,
        array $input,
        ?callable $httpTransport = null
    ): array {
        self::ensureSchema($db);
        $taskId = (int) $task['id'];

        $lat = isset($input['lat']) && is_numeric($input['lat']) ? round((float) $input['lat'], 6) : null;
        $lng = isset($input['lng']) && is_numeric($input['lng']) ? round((float) $input['lng'], 6) : null;
        if ($lat === null || $lng === null || $lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            throw new InvalidArgumentException('Valid latitude and longitude are required.');
        }

        $heading = null;
        if (isset($input['heading']) && is_numeric($input['heading'])) {
            $h = (int) round((float) $input['heading']);
            if ($h >= 0 && $h <= 360) {
                $heading = $h % 360;
            }
        }
        $speedMps = null;
        if (isset($input['speed_mps']) && is_numeric($input['speed_mps'])) {
            $sp = (float) $input['speed_mps'];
            if ($sp >= 0.0 && $sp <= 60.0) {
                $speedMps = round($sp, 2);
            }
        }
        $accuracyM = null;
        if (isset($input['accuracy_m']) && is_numeric($input['accuracy_m'])) {
            $acc = (int) round((float) $input['accuracy_m']);
            if ($acc >= 0 && $acc <= 50000) {
                $accuracyM = $acc;
            }
        }

        $state = self::trackingState($db, $taskId);
        $generation = $input['sharing_generation'] ?? null;
        if (!is_int($generation) || !$state || (int) $state['assigned_contractor'] !== $contractorId
            || $state['job_status'] !== 'on_the_way' || $state['sharing_paused']
            || $generation !== (int) $state['sharing_generation']) {
            throw new DomainException('Sharing changed. Refresh the job before sending a new location.');
        }
        // Route and location from before Pause must not be reused when Resume is waiting for a fix.
        $existing = !empty($state['is_sharing']) ? $state : null;

        // If device didn't supply heading, derive it from movement since last ping (if moved >= 8m)
        if ($heading === null && $existing) {
            $moved = self::haversineMeters((float) $existing['lat'], (float) $existing['lng'], $lat, $lng);
            if ($moved >= 8.0) {
                $heading = self::bearingDegrees((float) $existing['lat'], (float) $existing['lng'], $lat, $lng);
            } elseif ($existing['heading'] !== null) {
                $heading = (int) $existing['heading'];
            }
        }

        $destLat = isset($task['lat']) && is_numeric($task['lat']) ? (float) $task['lat'] : null;
        $destLng = isset($task['lng']) && is_numeric($task['lng']) ? (float) $task['lng'] : null;

        $etaSec = $existing && $existing['eta_seconds'] !== null ? (int) $existing['eta_seconds'] : null;
        $distM = $existing && $existing['distance_meters'] !== null ? (int) $existing['distance_meters'] : null;
        $polyline = $existing ? ($existing['route_polyline'] ?? null) : null;
        $routeSource = $existing ? ($existing['route_source'] ?? 'haversine') : 'haversine';
        $routeComputedAt = $existing ? ($existing['route_computed_at'] ?? null) : null;
        $routeOriginLat = $existing && $existing['route_origin_lat'] !== null ? (float) $existing['route_origin_lat'] : null;
        $routeOriginLng = $existing && $existing['route_origin_lng'] !== null ? (float) $existing['route_origin_lng'] : null;
        $routeErrorUntil = $existing ? ($existing['route_error_until'] ?? null) : null;

        $nowTs = time();
        $nowSql = gmdate('Y-m-d H:i:s', $nowTs);

        if ($destLat !== null && $destLng !== null) {
            $straightM = self::haversineMeters($lat, $lng, $destLat, $destLng);
            $recompute = self::shouldRecomputeRoute($existing, $lat, $lng, $nowTs);

            if ($recompute) {
                $g = self::computeGoogleRoute($lat, $lng, $destLat, $destLng, $heading, $httpTransport);
                if (!empty($g['ok'])) {
                    $etaSec = $g['eta_seconds'] ?? self::estimateFallbackEta($straightM, $speedMps)['eta_seconds'];
                    $distM = $g['distance_meters'] ?? (int) round($straightM * 1.32);
                    $polyline = $g['polyline'] ?? null;
                    $routeSource = 'google_routes';
                    $routeComputedAt = $nowSql;
                    $routeOriginLat = $lat;
                    $routeOriginLng = $lng;
                    $routeErrorUntil = null;
                } else {
                    if (!empty($g['halted'])) {
                        $routeErrorUntil = gmdate('Y-m-d H:i:s', $nowTs + self::ROUTE_ERROR_COOLDOWN_SECONDS);
                    }
                    $fb = self::estimateFallbackEta($straightM, $speedMps);
                    $etaSec = $fb['eta_seconds'];
                    $distM = $fb['distance_meters'];
                    if ($routeSource !== 'google_routes') {
                        $polyline = null;
                        $routeSource = 'haversine';
                    }
                    $routeComputedAt = $nowSql;
                    $routeOriginLat = $lat;
                    $routeOriginLng = $lng;
                }
            } elseif ($routeSource === 'google_routes' && $routeOriginLat !== null && $routeOriginLng !== null && $etaSec !== null && $distM !== null) {
                // Between Google Routes refreshes, smoothly scale ETA/distance as provider closes in
                $origStraight = self::haversineMeters($routeOriginLat, $routeOriginLng, $destLat, $destLng);
                if ($origStraight > 50.0) {
                    $ratio = max(0.05, min(1.25, $straightM / $origStraight));
                    $etaSec = max(30, (int) round($etaSec * $ratio));
                    $distM = max(10, (int) round($distM * $ratio));
                }
            } else {
                $fb = self::estimateFallbackEta($straightM, $speedMps);
                $etaSec = $fb['eta_seconds'];
                $distM = $fb['distance_meters'];
            }
        }

        $sql = "INSERT INTO task_live_tracking
                (task_id, contractor_id, lat, lng, heading, speed_mps, accuracy_m, eta_seconds, distance_meters, route_polyline, route_source, route_computed_at, route_origin_lat, route_origin_lng, route_error_until, is_sharing, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
                ON DUPLICATE KEY UPDATE
                  contractor_id = VALUES(contractor_id),
                  lat = VALUES(lat),
                  lng = VALUES(lng),
                  heading = VALUES(heading),
                  speed_mps = VALUES(speed_mps),
                  accuracy_m = VALUES(accuracy_m),
                  eta_seconds = VALUES(eta_seconds),
                  distance_meters = VALUES(distance_meters),
                  route_polyline = VALUES(route_polyline),
                  route_source = VALUES(route_source),
                  route_computed_at = VALUES(route_computed_at),
                  route_origin_lat = VALUES(route_origin_lat),
                  route_origin_lng = VALUES(route_origin_lng),
                  route_error_until = VALUES(route_error_until),
                  is_sharing = 1,
                  updated_at = VALUES(updated_at)";
        $saved = self::withTrackingLock($db, $taskId, $contractorId, function () use (
            $db, $taskId, $contractorId, $generation, $sql, $lat, $lng, $heading, $speedMps,
            $accuracyM, $etaSec, $distM, $polyline, $routeSource, $routeComputedAt,
            $routeOriginLat, $routeOriginLng, $routeErrorUntil, $nowSql
        ): bool {
            $current = self::trackingState($db, $taskId);
            if ($current['sharing_paused'] || $generation !== (int) $current['sharing_generation']) {
                return false;
            }
            $db->prepare($sql)->execute([
                $taskId,
                $contractorId,
                $lat,
                $lng,
                $heading,
                $speedMps,
                $accuracyM,
                $etaSec,
                $distM,
                $polyline,
                $routeSource,
                $routeComputedAt,
                $routeOriginLat,
                $routeOriginLng,
                $routeErrorUntil,
                $nowSql,
            ]);

            // Mirror live ETA minutes onto tasks.eta_minutes so dashboards & cards stay in sync
            if ($etaSec !== null) {
                $etaMins = max(1, (int) round($etaSec / 60));
                try {
                    $db->prepare('UPDATE tasks SET eta_minutes = ? WHERE id = ?')->execute([$etaMins, $taskId]);
                } catch (Throwable $e) {
                    error_log('LiveTrackingService mirror eta_minutes: ' . $e->getMessage());
                }
            }

            return true;
        });
        if (!$saved) {
            throw new DomainException('Sharing changed. Refresh the job before sending a new location.');
        }

        $snapshot = self::getSnapshot($db, $task);
        if (!empty($snapshot['tracking']['active']) && $snapshot['tracking']['sharing_generation'] === $generation) {
            self::evaluatePingNotifications($db, $task, $state, $etaSec, $distM, $nowTs, $nowSql);
            return self::getSnapshot($db, $task);
        }
        return $snapshot;
    }

    /**
     * Decide whether this ping crossed an arrival-soon or ETA-delay threshold and dispatch notifications.
     */
    private static function evaluatePingNotifications(
        PDO $db,
        array $task,
        ?array $existing,
        ?int $etaSec,
        ?int $distM,
        int $nowTs,
        string $nowSql
    ): void {
        require_once __DIR__ . '/TrackingNotificationService.php';
        $taskId = (int) $task['id'];

        $baseline = $existing && isset($existing['baseline_eta_seconds']) && $existing['baseline_eta_seconds'] !== null
            ? (int) $existing['baseline_eta_seconds']
            : null;
        $notifiedArrivingAt = $existing['notified_arriving_at'] ?? null;
        $notifiedDelayAt = $existing['notified_delay_at'] ?? null;
        $wasPaused = !empty($existing['notified_paused_at']);

        // Clear paused flag when provider resumes sharing
        if ($wasPaused) {
            try {
                $db->prepare('UPDATE task_live_tracking SET notified_paused_at = NULL WHERE task_id = ?')->execute([$taskId]);
            } catch (Throwable $e) {}
        }

        if ($etaSec === null && $distM === null) {
            return;
        }

        // Initialize or lower baseline ETA as the provider gets closer
        $newBaseline = $baseline;
        if ($etaSec !== null && ($newBaseline === null || $etaSec < $newBaseline)) {
            $newBaseline = $etaSec;
            try {
                $db->prepare('UPDATE task_live_tracking SET baseline_eta_seconds = ? WHERE task_id = ?')->execute([$newBaseline, $taskId]);
            } catch (Throwable $e) {}
        }

        $ctx = [
            'eta_label' => self::formatEtaLabel($etaSec),
            'distance_label' => self::formatDistanceLabel($distM),
        ];

        // 1. Arriving soon (~5 min / 500m away) — fires once per task
        $isNear = ($etaSec !== null && $etaSec <= TrackingNotificationService::ARRIVING_SOON_NOTIFY_SECONDS)
            || ($distM !== null && $distM <= TrackingNotificationService::ARRIVING_SOON_NOTIFY_METERS);
        if ($isNear && empty($notifiedArrivingAt)) {
            try {
                $db->prepare('UPDATE task_live_tracking SET notified_arriving_at = ? WHERE task_id = ?')->execute([$nowSql, $taskId]);
            } catch (Throwable $e) {}
            TrackingNotificationService::notifyMilestone($db, $task, 'arriving_soon', $ctx);
            return;
        }

        // 2. Significant ETA delay (+10 min jump above baseline, max once per 15 min)
        if ($etaSec !== null && $baseline !== null && $etaSec >= ($baseline + TrackingNotificationService::DELAY_THRESHOLD_SECONDS)) {
            $delayTs = $notifiedDelayAt ? strtotime($notifiedDelayAt . ' UTC') : false;
            if ($delayTs === false || ($nowTs - $delayTs) >= TrackingNotificationService::DELAY_COOLDOWN_SECONDS) {
                try {
                    $db->prepare('UPDATE task_live_tracking SET notified_delay_at = ?, baseline_eta_seconds = ? WHERE task_id = ?')
                        ->execute([$nowSql, $etaSec, $taskId]);
                } catch (Throwable $e) {}
                TrackingNotificationService::notifyMilestone($db, $task, 'eta_delayed', $ctx);
            }
        }
    }

    /** End the location feed when the job advances (not an explicit provider Pause). */
    public static function stopSharing(PDO $db, int $taskId, int $contractorId): void
    {
        self::ensureSchema($db);
        try {
            $db->prepare('UPDATE task_live_tracking SET is_sharing = 0 WHERE task_id = ? AND contractor_id = ?')
                ->execute([$taskId, $contractorId]);
        } catch (Throwable $e) {
            error_log('LiveTrackingService::stopSharing: ' . $e->getMessage());
        }
    }

    /** Build the JSON-serializable tracking snapshot for a task. */
    public static function getSnapshot(PDO $db, array $task): array
    {
        self::ensureSchema($db);
        $taskId = (int) $task['id'];
        $status = (string) ($task['status'] ?? '');
        $destLat = isset($task['lat']) && is_numeric($task['lat']) ? (float) $task['lat'] : null;
        $destLng = isset($task['lng']) && is_numeric($task['lng']) ? (float) $task['lng'] : null;

        $row = null;
        try {
            $row = self::trackingState($db, $taskId);
            $status = $row['job_status'] ?? $status;
        } catch (Throwable $e) {
            error_log('LiveTrackingService::getSnapshot: ' . $e->getMessage());
        }

        $paused = $status === 'on_the_way' && !empty($row['sharing_paused']);
        $awaitingFreshFix = !empty($row['sharing_generation']) && empty($row['is_sharing']);
        $fallbackEta = !$paused && !$awaitingFreshFix && isset($task['eta_minutes']) && is_numeric($task['eta_minutes'])
            ? (int) $task['eta_minutes'] : null;
        $tracking = [
            'active' => false,
            'is_sharing' => false,
            'lat' => null,
            'lng' => null,
            'heading' => null,
            'speed_mps' => null,
            'accuracy_m' => null,
            'eta_seconds' => null,
            'eta_minutes' => $fallbackEta,
            'eta_label' => $fallbackEta !== null ? self::formatEtaLabel($fallbackEta * 60) : '',
            'arrival_iso' => null,
            'distance_meters' => null,
            'distance_label' => '',
            'route_polyline' => null,
            'route_source' => null,
            'age_seconds' => null,
            'is_stale' => false,
            'arriving_soon' => false,
            'updated_at' => null,
        ];

        if (!$paused && !empty($row['is_sharing']) && $status === 'on_the_way') {
            $updatedTs = !empty($row['updated_at']) ? strtotime($row['updated_at'] . ' UTC') : false;
            $ageSec = $updatedTs !== false ? max(0, time() - $updatedTs) : 0;
            $etaSec = $row['eta_seconds'] !== null ? (int) $row['eta_seconds'] : null;
            $distM = $row['distance_meters'] !== null ? (int) $row['distance_meters'] : null;
            $isSharing = (bool) ($row['is_sharing'] ?? false);
            $isStale = !$isSharing || $ageSec > self::STALE_AFTER_SECONDS;
            $arrivingSoon = ($distM !== null && $distM <= self::ARRIVING_SOON_METERS)
                || ($etaSec !== null && $etaSec <= self::ARRIVING_SOON_SECONDS);

            $tracking = [
                'active' => true,
                'is_sharing' => $isSharing,
                'lat' => (float) $row['lat'],
                'lng' => (float) $row['lng'],
                'heading' => $row['heading'] !== null ? (int) $row['heading'] : null,
                'speed_mps' => $row['speed_mps'] !== null ? (float) $row['speed_mps'] : null,
                'accuracy_m' => $row['accuracy_m'] !== null ? (int) $row['accuracy_m'] : null,
                'eta_seconds' => $etaSec,
                'eta_minutes' => $etaSec !== null ? max(1, (int) round($etaSec / 60)) : $tracking['eta_minutes'],
                'eta_label' => $etaSec !== null ? self::formatEtaLabel($etaSec) : $tracking['eta_label'],
                'arrival_iso' => $etaSec !== null ? gmdate('c', time() + $etaSec) : null,
                'distance_meters' => $distM,
                'distance_label' => self::formatDistanceLabel($distM),
                'route_polyline' => $row['route_polyline'] ?: null,
                'route_source' => $row['route_source'] ?: 'haversine',
                'age_seconds' => $ageSec,
                'is_stale' => $isStale,
                'arriving_soon' => $arrivingSoon,
                'updated_at' => $updatedTs !== false ? gmdate('c', $updatedTs) : null,
            ];
        }

        $lastEvent = null;
        if ($row && !empty($row['last_event_type']) && !empty($row['last_event_at'])
            && ($row['last_event_type'] !== 'sharing_paused' || $paused)) {
            $evTs = strtotime($row['last_event_at'] . ' UTC');
            $lastEvent = [
                'type' => (string) $row['last_event_type'],
                'title' => (string) ($row['last_event_title'] ?? ''),
                'body' => (string) ($row['last_event_body'] ?? ''),
                'at' => $evTs !== false ? gmdate('c', $evTs) : (string) $row['last_event_at'],
            ];
        }

        return [
            'ok' => true,
            'task_id' => $taskId,
            'status' => $status,
            'destination' => ($destLat !== null && $destLng !== null) ? ['lat' => $destLat, 'lng' => $destLng] : null,
            'tracking' => $tracking + [
                'sharing_paused' => $paused,
                'sharing_generation' => $row ? (int) $row['sharing_generation'] : null,
            ],
            'last_event' => $lastEvent,
        ];
    }
}
