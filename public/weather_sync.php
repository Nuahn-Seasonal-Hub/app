<?php
// public/weather_sync.php — Sync 7-day Open-Meteo forecasts & weather alerts into DB.
// Accessible via CLI (cron) or authenticated staff (superadmin / manager / admin).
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

$cities = [];
try {
    $stmt = $pdo->query("
        SELECT MIN(city) AS city,
               AVG(COALESCE(latitude, location_lat)) AS lat,
               AVG(COALESCE(longitude, location_lng)) AS lng
        FROM jobs
        WHERE city IS NOT NULL AND city <> ''
          AND COALESCE(latitude, location_lat) IS NOT NULL
          AND COALESCE(longitude, location_lng) IS NOT NULL
        GROUP BY LOWER(TRIM(city))
        LIMIT 25
    ");
    $cities = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $cities = [];
}

// Default Canadian hubs if no geocoded jobs exist yet
if (!$cities) {
    $cities = [
        ['city' => 'Edmonton',  'lat' => 53.5461, 'lng' => -113.4938],
        ['city' => 'Calgary',   'lat' => 51.0447, 'lng' => -114.0719],
        ['city' => 'Toronto',   'lat' => 43.6532, 'lng' => -79.3832],
        ['city' => 'Vancouver', 'lat' => 49.2827, 'lng' => -123.1207],
    ];
}

$processed     = 0;
$alertsCreated = 0;

try {
    $upsertForecast = $pdo->prepare("
        INSERT INTO weather_forecasts (city, forecast_date, temperature, rain_probability, wind_speed, weather_description, created_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            temperature = VALUES(temperature),
            rain_probability = VALUES(rain_probability),
            wind_speed = VALUES(wind_speed),
            weather_description = VALUES(weather_description)
    ");

    $checkAlert = $pdo->prepare("
        SELECT id FROM weather_alerts
        WHERE city = ? AND forecast_date = ? AND alert_type = ?
        LIMIT 1
    ");

    $insertAlert = $pdo->prepare("
        INSERT INTO weather_alerts (city, alert_type, severity, message, forecast_date, created_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
} catch (Throwable $e) {
    if (!$isCli) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'success' => false, 'message' => 'Weather tables are not initialized. Run migrations first.']);
        exit;
    }
    fwrite(STDERR, "Weather sync failed: " . $e->getMessage() . "\n");
    exit(1);
}

foreach ($cities as $c) {
    $city = trim((string) ($c['city'] ?? ''));
    $lat  = (float) ($c['lat'] ?? 0);
    $lng  = (float) ($c['lng'] ?? 0);
    if ($city === '' || !$lat || !$lng) {
        continue;
    }

    $url = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
        'latitude'      => $lat,
        'longitude'     => $lng,
        'daily'         => 'temperature_2m_max,precipitation_probability_max,wind_speed_10m_max',
        'forecast_days' => 7,
        'timezone'      => 'auto',
    ]);

    $ctx  = stream_context_create(['http' => ['timeout' => 10, 'user_agent' => 'NuahnSeasonalHub/1.0']]);
    $raw  = @file_get_contents($url, false, $ctx);
    $data = $raw ? json_decode($raw, true) : null;
    if (empty($data['daily']['time'])) {
        continue;
    }

    $dates = $data['daily']['time'];
    $temps = $data['daily']['temperature_2m_max'] ?? [];
    $rains = $data['daily']['precipitation_probability_max'] ?? [];
    $winds = $data['daily']['wind_speed_10m_max'] ?? [];

    foreach ($dates as $idx => $date) {
        $temp = isset($temps[$idx]) ? (float) $temps[$idx] : null;
        $rain = isset($rains[$idx]) ? (int) $rains[$idx] : 0;
        $wind = isset($winds[$idx]) ? (float) $winds[$idx] : 0.0;

        $desc = 'Clear / Mild';
        if ($rain >= 70) {
            $desc = 'Heavy Precipitation Risk';
        } elseif ($wind >= 40) {
            $desc = 'High Wind Risk';
        } elseif ($temp !== null && $temp <= -15) {
            $desc = 'Extreme Cold';
        } elseif ($rain >= 40) {
            $desc = 'Moderate Precipitation';
        }

        try {
            $upsertForecast->execute([$city, $date, $temp, $rain, $wind, $desc]);
            $processed++;
        } catch (Throwable $e) {
            continue;
        }

        // Create weather alerts for high-risk days
        $alertType = null;
        $severity  = 'moderate';
        $msg       = '';
        if ($rain >= 70) {
            $alertType = 'Heavy Precipitation';
            $severity  = 'high';
            $msg       = "High precipitation probability ({$rain}%) forecast in {$city} on {$date}.";
        } elseif ($wind >= 40) {
            $alertType = 'High Wind';
            $severity  = 'high';
            $msg       = "Strong wind gusts ({$wind} km/h) forecast in {$city} on {$date}.";
        } elseif ($temp !== null && $temp <= -20) {
            $alertType = 'Extreme Cold';
            $severity  = 'severe';
            $msg       = "Extreme cold ({$temp}°C) forecast in {$city} on {$date}.";
        }

        if ($alertType) {
            try {
                $checkAlert->execute([$city, $date, $alertType]);
                if (!$checkAlert->fetchColumn()) {
                    $insertAlert->execute([$city, $alertType, $severity, $msg, $date]);
                    $alertsCreated++;
                }
            } catch (Throwable $e) {
            }
        }
    }
}

$summary = "Weather sync complete: {$processed} forecast rows updated, {$alertsCreated} new alerts created.";
if ($isCli) {
    echo $summary . PHP_EOL;
    exit(0);
}

header('Content-Type: application/json');
echo json_encode([
    'success'        => true,
    'processed'      => $processed,
    'alerts_created' => $alertsCreated,
    'message'        => $summary,
]);
