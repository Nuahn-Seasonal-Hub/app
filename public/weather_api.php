<?php
// public/weather_api.php — Live weather forecast & city geocoding JSON API for Calendar & Home.
require_once __DIR__ . '/../includes/gate.php';
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/weather.php';

header('Content-Type: application/json; charset=utf-8');

// 1. City autocomplete / search (publicly cacheable, no cookies/IP used)
if (isset($_GET['suggest'])) {
    header('Cache-Control: public, max-age=300');
    $q = trim((string) $_GET['suggest']);
    $results = $q === '' ? nu_wx_presets() : nu_wx_geocode($q, 6);
    echo json_encode(['ok' => true, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// 2. Forecast responses may depend on visitor IP or set location cookie — never allow shared proxy caching
header('Cache-Control: private, no-store');

// Resolve coordinates from ?q=City or ?lat=&lon=
$city = trim((string) ($_GET['city'] ?? ''));
$lat  = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
$lon  = isset($_GET['lon']) && is_numeric($_GET['lon']) ? (float) $_GET['lon'] : null;
// Only authenticated staff may bypass the 15-min weather cache via ?refresh=1
$isStaff = isset($_SESSION['role']) && in_array($_SESSION['role'], STAFF_ROLES, true);
$refresh = $isStaff && !empty($_GET['refresh']);

if (($lat === null || $lon === null) && isset($_GET['q']) && trim((string) $_GET['q']) !== '') {
    $matches = nu_wx_geocode((string) $_GET['q'], 1);
    if (!empty($matches[0])) {
        $lat  = (float) $matches[0]['lat'];
        $lon  = (float) $matches[0]['lon'];
        $city = (string) $matches[0]['city'];
    }
}

$hasExplicitLoc = ($lat !== null && $lon !== null) || (isset($_GET['q']) && trim((string) $_GET['q']) !== '');
$data = nu_wx_fetch($lat, $lon, $city, $refresh);
if ($hasExplicitLoc && empty($_GET['nosave'])) {
    nu_wx_save_location((float) $data['lat'], (float) $data['lon'], (string) $data['city']);
}
$seasonMeta = nu_wx_detect_season($data);
echo json_encode(['ok' => true, 'weather' => $data, 'season' => $seasonMeta], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
