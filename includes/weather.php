<?php
// includes/weather.php — Live Open-Meteo weather forecast, geocoding, and statistical report engine.
// Free, no API key required, 15-minute file cache with graceful offline fallback.

if (!function_exists('nu_wx_http_get')) {

function nu_wx_http_get(string $url, int $timeout = 6): ?array {
    if (strpos($url, 'https://') !== 0) {
        return null;
    }
    $raw = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => 'NuahnSeasonalHub/1.0 (+https://nuahnseasonalhub.com)',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ];
        if (defined('CURLPROTO_HTTPS')) {
            $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        if (defined('CURL_IPRESOLVE_V4')) {
            $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (is_string($resp) && $code >= 200 && $code < 300) {
            $raw = $resp;
        }
    }
    if ($raw === null) {
        $ctx = stream_context_create([
            'http' => [
                'method'          => 'GET',
                'timeout'         => $timeout,
                'follow_location' => 0,
                'header'          => "Accept: application/json\r\nUser-Agent: NuahnSeasonalHub/1.0\r\n",
            ],
        ]);
        $resp = @file_get_contents($url, false, $ctx);
        if (is_string($resp) && $resp !== '') {
            $raw = $resp;
        }
    }
    if ($raw === null) return null;
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

/** Sanitize user/API city labels to safe printable characters (prevents XSS/cookie injection). */
function nu_wx_clean_city(string $city): string {
    $c = trim(preg_replace('/[^\p{L}\p{N}\s,.\'°\-]/u', '', $city) ?? '');
    return function_exists('mb_substr') ? mb_substr($c, 0, 80, 'UTF-8') : substr($c, 0, 80);
}

/** Opportunistic pruning of old /tmp weather/IP cache files to prevent disk exhaustion. */
function nu_wx_prune_tmp_cache(string $prefix, int $maxAge = 86400): void {
    if (mt_rand(1, 50) !== 1) return;
    $dir = rtrim(sys_get_temp_dir(), '/\\');
    $files = @glob($dir . DIRECTORY_SEPARATOR . $prefix . '*.json') ?: [];
    $now = time();
    foreach ($files as $f) {
        if (($now - (int) @filemtime($f)) > $maxAge) {
            @unlink($f);
        }
    }
}

/**
 * Map WMO weather interpretation code to Nuahn icon, category, and human label.
 * Categories: sun | partly | cloud | rain | snow
 */
function nu_wx_describe(int $code): array {
    if ($code === 0) {
        return ['cat' => 'sun', 'icon' => 'sun-fill', 'label' => 'Sunshine', 'short' => 'Sunny'];
    }
    if ($code === 1) {
        return ['cat' => 'sun', 'icon' => 'sun-fill', 'label' => 'Mostly Sunny', 'short' => 'Sunny'];
    }
    if ($code === 2) {
        return ['cat' => 'partly', 'icon' => 'cloud-sun', 'label' => 'Partly Cloudy', 'short' => 'Partly'];
    }
    if ($code === 3) {
        return ['cat' => 'cloud', 'icon' => 'cloud', 'label' => 'Cloudy', 'short' => 'Cloudy'];
    }
    if (in_array($code, [45, 48], true)) {
        return ['cat' => 'cloud', 'icon' => 'cloud', 'label' => 'Foggy', 'short' => 'Fog'];
    }
    if (in_array($code, [51, 53, 55, 56, 57], true)) {
        return ['cat' => 'rain', 'icon' => 'cloud-drizzle', 'label' => 'Drizzle', 'short' => 'Drizzle'];
    }
    if (in_array($code, [61, 63, 80, 81], true)) {
        return ['cat' => 'rain', 'icon' => 'cloud-rain', 'label' => 'Rain', 'short' => 'Rain'];
    }
    if (in_array($code, [65, 66, 67, 82, 95, 96, 99], true)) {
        return ['cat' => 'rain', 'icon' => 'cloud-rain', 'label' => 'Heavy Rain', 'short' => 'Storm'];
    }
    if (in_array($code, [71, 77, 85], true)) {
        return ['cat' => 'snow', 'icon' => 'cloud-snow', 'label' => 'Light Snow', 'short' => 'Snow'];
    }
    if (in_array($code, [73, 75, 86], true)) {
        return ['cat' => 'snow', 'icon' => 'snow', 'label' => 'Snowfall', 'short' => 'Snow'];
    }
    return ['cat' => 'cloud', 'icon' => 'cloud', 'label' => 'Cloudy', 'short' => 'Cloudy'];
}

/** Built-in Canadian city presets for instant switching and offline geocoding fallback. */
function nu_wx_presets(): array {
    return [
        ['city' => 'Edmonton, AB',   'lat' => 53.5461, 'lon' => -113.4938, 'tz' => 'America/Edmonton'],
        ['city' => 'Calgary, AB',    'lat' => 51.0447, 'lon' => -114.0719, 'tz' => 'America/Edmonton'],
        ['city' => 'Toronto, ON',    'lat' => 43.6532, 'lon' => -79.3832,  'tz' => 'America/Toronto'],
        ['city' => 'Ottawa, ON',     'lat' => 45.4215, 'lon' => -75.6972,  'tz' => 'America/Toronto'],
        ['city' => 'Montreal, QC',   'lat' => 45.5017, 'lon' => -73.5673,  'tz' => 'America/Toronto'],
        ['city' => 'Vancouver, BC',  'lat' => 49.2827, 'lon' => -123.1207, 'tz' => 'America/Vancouver'],
        ['city' => 'Winnipeg, MB',   'lat' => 49.8951, 'lon' => -97.1384,  'tz' => 'America/Winnipeg'],
        ['city' => 'Saskatoon, SK',  'lat' => 52.1579, 'lon' => -106.6702, 'tz' => 'America/Regina'],
        ['city' => 'Halifax, NS',    'lat' => 44.6488, 'lon' => -63.5752,  'tz' => 'America/Halifax'],
    ];
}

/** Search cities via Open-Meteo Geocoding API (restricted to Canada & US, Canada prioritized). */
function nu_wx_geocode(string $query, int $limit = 6): array {
    $q = trim($query);
    if ($q === '') return [];

    // Check presets first for exact/prefix instant match
    $ql = strtolower($q);
    $presetMatches = [];
    foreach (nu_wx_presets() as $p) {
        if (strpos(strtolower($p['city']), $ql) !== false) {
            $presetMatches[] = $p;
        }
    }

    $url = 'https://geocoding-api.open-meteo.com/v1/search?name=' . rawurlencode($q)
         . '&count=15&language=en&format=json';
    $data = nu_wx_http_get($url, 5);
    if (!$data || empty($data['results']) || !is_array($data['results'])) {
        return array_slice($presetMatches, 0, $limit);
    }

    // Keep only Canada (CA) and United States (US) cities
    $results = array_values(array_filter($data['results'], function ($r) {
        $cc = strtoupper(trim((string) ($r['country_code'] ?? '')));
        return $cc === 'CA' || $cc === 'US';
    }));
    if (!$results) {
        return array_slice($presetMatches, 0, $limit);
    }

    $out = [];
    $seen = [];
    // Sort Canada results first, then by population
    usort($results, function ($a, $b) {
        $ca = (strtoupper((string) ($a['country_code'] ?? '')) === 'CA') ? 0 : 1;
        $cb = (strtoupper((string) ($b['country_code'] ?? '')) === 'CA') ? 0 : 1;
        if ($ca !== $cb) return $ca - $cb;
        return (int) ($b['population'] ?? 0) - (int) ($a['population'] ?? 0);
    });

    foreach ($results as $r) {
        if (!isset($r['latitude'], $r['longitude'])) continue;
        $name = trim((string) ($r['name'] ?? ''));
        $admin = trim((string) ($r['admin1'] ?? ''));
        $cc = trim((string) ($r['country_code'] ?? ''));
        $label = $name;
        if ($admin !== '' && strcasecmp($admin, $name) !== 0) {
            $label .= ', ' . $admin;
        } elseif ($cc !== '') {
            $label .= ', ' . $cc;
        }
        $key = strtolower($label);
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $out[] = [
            'city' => $label,
            'lat'  => round((float) $r['latitude'], 4),
            'lon'  => round((float) $r['longitude'], 4),
            'tz'   => (string) ($r['timezone'] ?? 'auto'),
            'country' => $cc,
        ];
        if (count($out) >= $limit) break;
    }
    return $out ?: array_slice($presetMatches, 0, $limit);
}

/** Default fallback location for visitors outside Canada & the US: Edmonton, AB. */
function nu_wx_default_edmonton(): array {
    return ['lat' => 53.5461, 'lon' => -113.4938, 'city' => 'Edmonton, AB', 'country' => 'CA', 'locked' => true];
}

/** Rough North America (CA + US incl. AK/HI) coordinate check. */
function nu_wx_is_ca_us_coords(float $lat, float $lon): bool {
    return ($lat >= 18.5 && $lat <= 83.5 && $lon >= -179.5 && $lon <= -52.0);
}

/** Extract visitor's real public IP using trusted-proxy validation. */
function nu_wx_client_ip(): ?string {
    $cand = function_exists('nu_trusted_client_ip')
        ? nu_trusted_client_ip()
        : trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if (filter_var($cand, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return $cand;
    }
    return null;
}

/**
 * Auto-detect visitor's city from IP on first visit (HTTPS only, cached 24h).
 */
function nu_wx_detect_ip_location(): array {
    $edmonton = nu_wx_default_edmonton();
    $ip = nu_wx_client_ip();
    if ($ip === null) {
        return $edmonton;
    }

    $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'nuahn_ip_v1_' . md5($ip) . '.json';
    if (is_file($cacheFile) && (time() - (int) @filemtime($cacheFile)) < 86400) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached) && isset($cached['lat'], $cached['lon'], $cached['city'])) {
            $cached['city'] = nu_wx_clean_city((string) $cached['city']) ?: $edmonton['city'];
            return $cached;
        }
    }

    $cc = '';
    $city = '';
    $region = '';
    $lat = null;
    $lon = null;

    // HTTPS-only IP geolocation (removed cleartext http://ip-api.com fallback)
    $d1 = nu_wx_http_get('https://ipwho.is/' . rawurlencode($ip), 3);
    if (is_array($d1) && !empty($d1['success']) && isset($d1['latitude'], $d1['longitude'])) {
        $cc     = strtoupper(trim((string) ($d1['country_code'] ?? '')));
        $city   = nu_wx_clean_city((string) ($d1['city'] ?? ''));
        $region = nu_wx_clean_city((string) ($d1['region_code'] ?? ($d1['region'] ?? '')));
        $lat    = (float) $d1['latitude'];
        $lon    = (float) $d1['longitude'];
    }

    if (($cc === 'CA' || $cc === 'US') && $lat !== null && $lon !== null && $city !== '' && nu_wx_is_ca_us_coords($lat, $lon)) {
        $label = $city . ($region !== '' ? ', ' . $region : ', ' . $cc);
        $resolved = [
            'lat'     => round($lat, 4),
            'lon'     => round($lon, 4),
            'city'    => nu_wx_clean_city($label),
            'country' => $cc,
            'locked'  => false,
        ];
    } else {
        $resolved = $edmonton;
    }

    nu_wx_prune_tmp_cache('nuahn_ip_v1_', 86400);
    @file_put_contents($cacheFile, json_encode($resolved, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $resolved;
}

/** Read saved weather location from cookie (validating CA/US bounds and sanitizing city). */
function nu_wx_saved_location(): ?array {
    $raw = $_COOKIE['nuahn_wx_loc_v2'] ?? '';
    if (!is_string($raw) || $raw === '') return null;
    $dec = json_decode($raw, true);
    if (!is_array($dec)) {
        $dec = json_decode(rawurldecode($raw), true);
    }
    if (!is_array($dec) || !isset($dec['lat'], $dec['lon']) || !is_numeric($dec['lat']) || !is_numeric($dec['lon'])) {
        return null;
    }
    $lat = round(max(-90.0, min(90.0, (float) $dec['lat'])), 4);
    $lon = round(max(-180.0, min(180.0, (float) $dec['lon'])), 4);
    if (!nu_wx_is_ca_us_coords($lat, $lon)) {
        return null;
    }
    $city = nu_wx_clean_city((string) ($dec['city'] ?? ''));
    return [
        'lat'  => $lat,
        'lon'  => $lon,
        'city' => $city !== '' ? $city : sprintf('%.2f°, %.2f°', $lat, $lon),
    ];
}

/** Persist chosen/detected weather location in a 30-day cookie with Secure/SameSite flags. */
function nu_wx_save_location(float $lat, float $lon, string $city): void {
    if (headers_sent()) return;
    if (!nu_wx_is_ca_us_coords($lat, $lon)) {
        $edm = nu_wx_default_edmonton();
        $lat = $edm['lat'];
        $lon = $edm['lon'];
        $city = $edm['city'];
    }
    $cleanCity = nu_wx_clean_city($city);
    $payload = (string) json_encode([
        'lat'  => round($lat, 4),
        'lon'  => round($lon, 4),
        'city' => $cleanCity !== '' ? $cleanCity : sprintf('%.2f°, %.2f°', $lat, $lon),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $isHttps = function_exists('nu_is_https')
        ? nu_is_https()
        : ((!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    setcookie('nuahn_wx_loc_v2', $payload, [
        'expires'  => time() + 86400 * 30,
        'path'     => '/',
        'secure'   => $isHttps,
        'samesite' => 'Lax',
    ]);
    $_COOKIE['nuahn_wx_loc_v2'] = $payload;
}

/**
 * Fetch live 16-day + hourly weather forecast and compute statistical report.
 */
function nu_wx_fetch(?float $lat = null, ?float $lon = null, string $city = '', bool $forceRefresh = false): array {
    $city = nu_wx_clean_city($city);
    if ($lat === null || $lon === null) {
        $saved = nu_wx_saved_location();
        if ($saved !== null) {
            $lat = $saved['lat'];
            $lon = $saved['lon'];
            if ($city === '') $city = $saved['city'];
        } else {
            $auto = nu_wx_detect_ip_location();
            $lat = $auto['lat'];
            $lon = $auto['lon'];
            if ($city === '') $city = $auto['city'];
            nu_wx_save_location($lat, $lon, $city);
        }
    } elseif (!nu_wx_is_ca_us_coords($lat, $lon)) {
        $edm = nu_wx_default_edmonton();
        $lat = $edm['lat'];
        $lon = $edm['lon'];
        $city = $edm['city'];
    } else {
        $lat = round(max(-90.0, min(90.0, $lat)), 4);
        $lon = round(max(-180.0, min(180.0, $lon)), 4);
        if ($city === '') {
            $city = sprintf('%.2f°, %.2f°', $lat, $lon);
        }
    }

    // Round to 2 decimal places (~1.1 km) for cache keys to bound /tmp file proliferation
    $cacheKey = 'nuahn_wx_v2_' . md5(sprintf('%.2f,%.2f', $lat, $lon));
    $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . $cacheKey . '.json';
    nu_wx_prune_tmp_cache('nuahn_wx_v2_', 3600);
    $ttl = 900; // 15 minutes

    $raw = null;
    $fromCache = false;
    if (!$forceRefresh && is_file($cacheFile) && (time() - (int) @filemtime($cacheFile)) < $ttl) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached['daily']['time'])) {
            $raw = $cached;
            $fromCache = true;
        }
    }

    if ($raw === null) {
        $url = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
            'latitude'      => $lat,
            'longitude'     => $lon,
            'current'       => 'temperature_2m,relative_humidity_2m,apparent_temperature,precipitation,rain,snowfall,weather_code,cloud_cover,wind_speed_10m,wind_gusts_10m',
            'hourly'        => 'temperature_2m,precipitation_probability,precipitation,rain,snowfall,weather_code,wind_speed_10m,cloud_cover',
            'daily'         => 'weather_code,temperature_2m_max,temperature_2m_min,apparent_temperature_max,apparent_temperature_min,sunrise,sunset,uv_index_max,precipitation_sum,rain_sum,snowfall_sum,precipitation_probability_max,wind_speed_10m_max,wind_gusts_10m_max',
            'timezone'      => 'auto',
            'forecast_days' => 16,
        ]);
        $fetched = nu_wx_http_get($url, 8);
        if (is_array($fetched) && !empty($fetched['daily']['time'])) {
            $raw = $fetched;
            @file_put_contents($cacheFile, json_encode($raw));
        } elseif (is_file($cacheFile)) {
            // Stale cache fallback if upstream blips briefly
            $stale = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($stale) && !empty($stale['daily']['time'])) {
                $raw = $stale;
                $fromCache = true;
            }
        }
    }

    if ($raw === null) {
        return nu_wx_fallback($city, $lat, $lon);
    }

    return nu_wx_normalize($raw, $city, $lat, $lon, true, $fromCache);
}

function nu_wx_normalize(array $raw, string $city, float $lat, float $lon, bool $live, bool $cached): array {
    $tz = (string) ($raw['timezone'] ?? 'America/Edmonton');
    $cur = $raw['current'] ?? [];
    $curCode = (int) ($cur['weather_code'] ?? 3);
    $curDesc = nu_wx_describe($curCode);

    // Group hourly slots by YYYY-MM-DD
    $hourlyByDate = [];
    $hTimes = $raw['hourly']['time'] ?? [];
    $hTemp  = $raw['hourly']['temperature_2m'] ?? [];
    $hProb  = $raw['hourly']['precipitation_probability'] ?? [];
    $hPrec  = $raw['hourly']['precipitation'] ?? [];
    $hRain  = $raw['hourly']['rain'] ?? [];
    $hSnow  = $raw['hourly']['snowfall'] ?? [];
    $hCode  = $raw['hourly']['weather_code'] ?? [];
    $hWind  = $raw['hourly']['wind_speed_10m'] ?? [];

    foreach ($hTimes as $idx => $iso) {
        $dKey = substr((string) $iso, 0, 10);
        $hourStr = substr((string) $iso, 11, 5);
        $c = (int) ($hCode[$idx] ?? 3);
        $desc = nu_wx_describe($c);
        $hourlyByDate[$dKey][] = [
            'time'  => $hourStr,
            'temp'  => isset($hTemp[$idx]) ? round((float) $hTemp[$idx]) : 0,
            'prob'  => isset($hProb[$idx]) ? (int) round((float) $hProb[$idx]) : 0,
            'prec'  => isset($hPrec[$idx]) ? round((float) $hPrec[$idx], 1) : 0.0,
            'rain'  => isset($hRain[$idx]) ? round((float) $hRain[$idx], 1) : 0.0,
            'snow'  => isset($hSnow[$idx]) ? round((float) $hSnow[$idx], 1) : 0.0,
            'wind'  => isset($hWind[$idx]) ? (int) round((float) $hWind[$idx]) : 0,
            'code'  => $c,
            'cat'   => $desc['cat'],
            'icon'  => $desc['icon'],
            'label' => $desc['label'],
        ];
    }

    $dTimes = $raw['daily']['time'] ?? [];
    $dCode  = $raw['daily']['weather_code'] ?? [];
    $dHi    = $raw['daily']['temperature_2m_max'] ?? [];
    $dLo    = $raw['daily']['temperature_2m_min'] ?? [];
    $dAppHi = $raw['daily']['apparent_temperature_max'] ?? [];
    $dAppLo = $raw['daily']['apparent_temperature_min'] ?? [];
    $dPrec  = $raw['daily']['precipitation_sum'] ?? [];
    $dRain  = $raw['daily']['rain_sum'] ?? [];
    $dSnow  = $raw['daily']['snowfall_sum'] ?? [];
    $dProb  = $raw['daily']['precipitation_probability_max'] ?? [];
    $dWind  = $raw['daily']['wind_speed_10m_max'] ?? [];
    $dGust  = $raw['daily']['wind_gusts_10m_max'] ?? [];
    $dRise  = $raw['daily']['sunrise'] ?? [];
    $dSet   = $raw['daily']['sunset'] ?? [];
    $dUv    = $raw['daily']['uv_index_max'] ?? [];

    $days = [];
    $counts = ['sun' => 0, 'partly' => 0, 'cloud' => 0, 'rain' => 0, 'snow' => 0];
    $totalSnow = 0.0;
    $totalRain = 0.0;
    $totalPrec = 0.0;
    $sumHi = 0.0;
    $sumLo = 0.0;
    $sumProb = 0;
    $warmest = null;
    $coldest = null;
    $peakWind = ['kmh' => 0, 'date' => null];
    $snowAlerts = [];
    $rainAlerts = [];

    foreach ($dTimes as $i => $dateStr) {
        $code = (int) ($dCode[$i] ?? 3);
        $desc = nu_wx_describe($code);
        $hi = isset($dHi[$i]) ? (int) round((float) $dHi[$i]) : 0;
        $lo = isset($dLo[$i]) ? (int) round((float) $dLo[$i]) : 0;
        $snowCm = isset($dSnow[$i]) ? round((float) $dSnow[$i], 1) : 0.0;
        $rainMm = isset($dRain[$i]) ? round((float) $dRain[$i], 1) : 0.0;
        $precMm = isset($dPrec[$i]) ? round((float) $dPrec[$i], 1) : 0.0;
        $prob = isset($dProb[$i]) ? (int) round((float) $dProb[$i]) : 0;
        $wind = isset($dWind[$i]) ? (int) round((float) $dWind[$i]) : 0;
        $gust = isset($dGust[$i]) ? (int) round((float) $dGust[$i]) : 0;

        // Refine category if significant snow or rain occurred even when WMO code is mixed
        $cat = $desc['cat'];
        $icon = $desc['icon'];
        $label = $desc['label'];
        $short = $desc['short'];
        if ($snowCm >= 0.5 && $cat !== 'snow') {
            $cat = 'snow';
            $icon = $snowCm >= 3.0 ? 'snow' : 'cloud-snow';
            $label = $snowCm >= 3.0 ? 'Snowfall' : 'Light Snow';
            $short = 'Snow';
        } elseif ($rainMm >= 1.0 && $cat !== 'snow' && $cat !== 'rain') {
            $cat = 'rain';
            $icon = 'cloud-rain';
            $label = 'Rain';
            $short = 'Rain';
        }

        $isSnow = ($cat === 'snow' || $snowCm >= 0.5);
        $isRain = ($cat === 'rain' || ($rainMm >= 1.0 && !$isSnow));

        $ts = strtotime($dateStr);
        $dayLabel = ($i === 0) ? 'Today' : ($ts ? date('D', $ts) : $dateStr);

        $entry = [
            'date'    => $dateStr,
            'd'       => $dayLabel,
            'code'    => $code,
            'cat'     => $cat,
            'icon'    => $icon,
            'label'   => $label,
            'short'   => $short,
            'hi'      => $hi,
            'lo'      => $lo,
            'app_hi'  => isset($dAppHi[$i]) ? (int) round((float) $dAppHi[$i]) : $hi,
            'app_lo'  => isset($dAppLo[$i]) ? (int) round((float) $dAppLo[$i]) : $lo,
            'snow_cm' => $snowCm,
            'rain_mm' => $rainMm,
            'prec_mm' => $precMm,
            'prob'    => $prob,
            'wind'    => $wind,
            'gust'    => $gust,
            'uv'      => isset($dUv[$i]) ? round((float) $dUv[$i], 1) : 0.0,
            'sunrise' => isset($dRise[$i]) ? substr((string) $dRise[$i], 11, 5) : '',
            'sunset'  => isset($dSet[$i]) ? substr((string) $dSet[$i], 11, 5) : '',
            'snow'    => $isSnow,
            'rain'    => $isRain,
            'hourly'  => $hourlyByDate[$dateStr] ?? [],
        ];
        $days[] = $entry;

        $counts[$cat] = ($counts[$cat] ?? 0) + 1;
        $totalSnow += $snowCm;
        $totalRain += $rainMm;
        $totalPrec += $precMm;
        $sumHi += $hi;
        $sumLo += $lo;
        $sumProb += $prob;

        if ($warmest === null || $hi > $warmest['temp']) {
            $warmest = ['temp' => $hi, 'date' => $dateStr];
        }
        if ($coldest === null || $lo < $coldest['temp']) {
            $coldest = ['temp' => $lo, 'date' => $dateStr];
        }
        if ($wind >= $peakWind['kmh']) {
            $peakWind = ['kmh' => $wind, 'date' => $dateStr];
        }
        if ($snowCm >= 1.5 || ($cat === 'snow' && $prob >= 50)) {
            $snowAlerts[] = ['date' => $dateStr, 'snow_cm' => $snowCm, 'prob' => $prob, 'label' => $label];
        }
        if ($rainMm >= 3.0 || ($cat === 'rain' && $prob >= 60)) {
            $rainAlerts[] = ['date' => $dateStr, 'rain_mm' => $rainMm, 'prob' => $prob, 'label' => $label];
        }
    }

    $n = max(1, count($days));
    $curTemp = isset($cur['temperature_2m']) ? (int) round((float) $cur['temperature_2m']) : ($days[0]['hi'] ?? 0);
    $curFeels = isset($cur['apparent_temperature']) ? (int) round((float) $cur['apparent_temperature']) : $curTemp;
    $curWind = isset($cur['wind_speed_10m']) ? (int) round((float) $cur['wind_speed_10m']) : ($days[0]['wind'] ?? 0);
    $curHum = isset($cur['relative_humidity_2m']) ? (int) round((float) $cur['relative_humidity_2m']) : 0;

    $detailParts = [];
    if (!empty($days[0]['snow_cm']) && $days[0]['snow_cm'] > 0) {
        $detailParts[] = $days[0]['snow_cm'] . ' cm snow today';
    } elseif (!empty($days[0]['rain_mm']) && $days[0]['rain_mm'] > 0) {
        $detailParts[] = $days[0]['rain_mm'] . ' mm rain today';
    } else {
        $detailParts[] = 'Feels like ' . $curFeels . '°C';
    }
    $detailParts[] = 'Wind ' . $curWind . ' km/h';
    if ($curHum > 0) $detailParts[] = 'Humidity ' . $curHum . '%';

    return [
        'live'       => $live,
        'cached'     => $cached,
        'source'     => 'Open-Meteo',
        'updated_at' => gmdate('c'),
        'city'       => $city,
        'lat'        => $lat,
        'lon'        => $lon,
        'timezone'   => $tz,
        'now'        => [
            'temp'     => $curTemp,
            'feels'    => $curFeels,
            'humidity' => $curHum,
            'wind'     => $curWind,
            'gust'     => isset($cur['wind_gusts_10m']) ? (int) round((float) $cur['wind_gusts_10m']) : $curWind,
            'cloud'    => isset($cur['cloud_cover']) ? (int) round((float) $cur['cloud_cover']) : 0,
            'code'     => $curCode,
            'cat'      => $curDesc['cat'],
            'icon'     => $curDesc['icon'],
            'text'     => $curDesc['label'],
            'detail'   => implode(' · ', $detailParts),
        ],
        'days'       => $days,
        'stats'      => [
            'window_days'     => count($days),
            'counts'          => $counts,
            'total_snow_cm'   => round($totalSnow, 1),
            'total_rain_mm'   => round($totalRain, 1),
            'total_precip_mm' => round($totalPrec, 1),
            'avg_high'        => round($sumHi / $n, 1),
            'avg_low'         => round($sumLo / $n, 1),
            'avg_precip_prob' => (int) round($sumProb / $n),
            'warmest'         => $warmest,
            'coldest'         => $coldest,
            'peak_wind'       => $peakWind,
            'snow_alert_days' => $snowAlerts,
            'rain_alert_days' => $rainAlerts,
        ],
    ];
}

function nu_wx_fallback(string $city, float $lat, float $lon): array {
    $today = strtotime('today');
    $pattern = [
        ['code' => 73, 'hi' => -3, 'lo' => -9,  'snow' => 6.4, 'rain' => 0.0, 'prob' => 80, 'wind' => 18],
        ['code' => 75, 'hi' => -5, 'lo' => -12, 'snow' => 8.2, 'rain' => 0.0, 'prob' => 85, 'wind' => 24],
        ['code' => 2,  'hi' => -2, 'lo' => -10, 'snow' => 0.0, 'rain' => 0.0, 'prob' => 15, 'wind' => 12],
        ['code' => 0,  'hi' => 1,  'lo' => -7,  'snow' => 0.0, 'rain' => 0.0, 'prob' => 5,  'wind' => 10],
        ['code' => 3,  'hi' => 0,  'lo' => -6,  'snow' => 0.0, 'rain' => 0.0, 'prob' => 25, 'wind' => 14],
        ['code' => 61, 'hi' => 3,  'lo' => -2,  'snow' => 0.0, 'rain' => 4.5, 'prob' => 70, 'wind' => 19],
        ['code' => 71, 'hi' => -4, 'lo' => -11, 'snow' => 3.5, 'rain' => 0.0, 'prob' => 65, 'wind' => 16],
    ];
    $daily = [
        'time' => [], 'weather_code' => [], 'temperature_2m_max' => [], 'temperature_2m_min' => [],
        'snowfall_sum' => [], 'rain_sum' => [], 'precipitation_sum' => [],
        'precipitation_probability_max' => [], 'wind_speed_10m_max' => [], 'wind_gusts_10m_max' => [],
    ];
    for ($i = 0; $i < 14; $i++) {
        $p = $pattern[$i % count($pattern)];
        $daily['time'][] = date('Y-m-d', strtotime("+$i days", $today));
        $daily['weather_code'][] = $p['code'];
        $daily['temperature_2m_max'][] = $p['hi'];
        $daily['temperature_2m_min'][] = $p['lo'];
        $daily['snowfall_sum'][] = $p['snow'];
        $daily['rain_sum'][] = $p['rain'];
        $daily['precipitation_sum'][] = $p['rain'] + $p['snow'];
        $daily['precipitation_probability_max'][] = $p['prob'];
        $daily['wind_speed_10m_max'][] = $p['wind'];
        $daily['wind_gusts_10m_max'][] = $p['wind'] + 8;
    }
    $raw = [
        'timezone' => 'America/Edmonton',
        'current'  => [
            'temperature_2m' => -4, 'apparent_temperature' => -8, 'relative_humidity_2m' => 76,
            'wind_speed_10m' => 16, 'wind_gusts_10m' => 24, 'cloud_cover' => 85, 'weather_code' => 73,
        ],
        'daily'    => $daily,
        'hourly'   => ['time' => []],
    ];
    return nu_wx_normalize($raw, $city, $lat, $lon, false, false);
}

/**
 * Auto-detect the active Nuahn season ('winter' | 'spring' | 'summer' | 'fall')
 * from live Open-Meteo weather conditions (temperature, snowfall, 3-day outlook) + calendar context.
 * Returns ['season' => ..., 'temp' => ..., 'label' => ..., 'cat' => ..., 'city' => ..., 'live' => bool].
 */
function nu_wx_detect_season(?array $wx = null): array {
    if ($wx === null) {
        try {
            $wx = nu_wx_fetch();
        } catch (Throwable $e) {
            $wx = null;
        }
    }
    $month = (int) date('n');
    $calSeason = in_array($month, [12, 1, 2], true)
        ? 'winter'
        : (in_array($month, [3, 4, 5], true) ? 'spring' : (in_array($month, [6, 7, 8], true) ? 'summer' : 'fall'));

    if (!is_array($wx) || empty($wx['now'])) {
        return ['season' => $calSeason, 'temp' => null, 'label' => ucfirst($calSeason), 'cat' => '', 'city' => 'Edmonton, AB', 'live' => false];
    }

    $now = $wx['now'];
    $days = $wx['days'] ?? [];
    $temp = (int) ($now['temp'] ?? 0);
    $feels = (int) ($now['feels'] ?? $temp);
    $cat = (string) ($now['cat'] ?? '');
    $todaySnow = (float) ($days[0]['snow_cm'] ?? 0);

    // Compute 3-day average high and snow total to avoid erratic flips from brief morning dips
    $slice = array_slice($days, 0, 3);
    $avg3Hi = $temp;
    $snow3 = $todaySnow;
    if ($slice) {
        $sumH = 0; $snow3 = 0.0;
        foreach ($slice as $dy) {
            $sumH += (int) ($dy['hi'] ?? $temp);
            $snow3 += (float) ($dy['snow_cm'] ?? 0);
        }
        $avg3Hi = $sumH / count($slice);
    }

    if ($cat === 'snow' || $todaySnow >= 0.5 || $snow3 >= 2.0 || $temp <= 2 || $feels <= -1 || $avg3Hi <= 3) {
        $season = 'winter';
    } elseif ($temp >= 20 || $avg3Hi >= 21 || ($temp >= 17 && in_array($month, [5, 6, 7, 8, 9], true))) {
        $season = 'summer';
    } elseif (in_array($month, [2, 3, 4, 5, 6], true)) {
        $season = 'spring';
    } elseif (in_array($month, [8, 9, 10, 11], true)) {
        $season = 'fall';
    } else {
        $season = $calSeason;
    }

    return [
        'season' => $season,
        'temp'   => $temp,
        'label'  => (string) ($now['text'] ?? ucfirst($season)),
        'cat'    => $cat,
        'city'   => (string) ($wx['city'] ?? 'Edmonton, AB'),
        'live'   => !empty($wx['live']),
    ];
}

}
