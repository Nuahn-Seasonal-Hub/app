<?php
// Run: php tests/live_tracking_test.php
// Standalone CLI unit tests for LiveTrackingService (no database or network required).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../services/LiveTrackingService.php';
require_once __DIR__ . '/../services/SmsService.php';
require_once __DIR__ . '/../services/TrackingNotificationService.php';

$pass = 0;
$fail = 0;
function lt_check(string $name, bool $cond, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  PASS $name\n";
    } else {
        $fail++;
        echo "  FAIL $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

echo "== LiveTrackingService Geometry & Formatting\n";
// Edmonton downtown -> south (~4.5 km)
$d = LiveTrackingService::haversineMeters(53.5461, -113.4938, 53.5055, -113.4938);
lt_check('haversineMeters ~4.5 km north-south', $d > 4400 && $d < 4600, "got $d");

$bNorth = LiveTrackingService::bearingDegrees(53.50, -113.50, 53.55, -113.50);
lt_check('bearingDegrees due north is 0', $bNorth === 0, "got $bNorth");
$bEast = LiveTrackingService::bearingDegrees(53.50, -113.50, 53.50, -113.40);
lt_check('bearingDegrees due east is ~90', $bEast >= 88 && $bEast <= 92, "got $bEast");

lt_check('parseGoogleDurationSeconds parses "482s"', LiveTrackingService::parseGoogleDurationSeconds('482s') === 482);
lt_check('parseGoogleDurationSeconds parses "125.6s"', LiveTrackingService::parseGoogleDurationSeconds('125.6s') === 126);
lt_check('parseGoogleDurationSeconds rejects invalid', LiveTrackingService::parseGoogleDurationSeconds('bad') === null);

lt_check('formatEtaLabel < 1 min', LiveTrackingService::formatEtaLabel(40) === '< 1 min');
lt_check('formatEtaLabel 8 min', LiveTrackingService::formatEtaLabel(480) === '8 min');
lt_check('formatEtaLabel 1 hr 12 min', LiveTrackingService::formatEtaLabel(4320) === '1 hr 12 min');

lt_check('formatDistanceLabel meters', LiveTrackingService::formatDistanceLabel(346) === '350 m');
lt_check('formatDistanceLabel km', LiveTrackingService::formatDistanceLabel(3420) === '3.4 km');

echo "== LiveTrackingService Fallback ETA & Throttling\n";
$fb = LiveTrackingService::estimateFallbackEta(3000.0, 12.0);
lt_check('estimateFallbackEta applies 1.32 road factor', $fb['distance_meters'] === 3960, json_encode($fb));
lt_check('estimateFallbackEta yields realistic ETA', $fb['eta_seconds'] > 250 && $fb['eta_seconds'] < 450, json_encode($fb));

$now = 1765700000;
lt_check('shouldRecomputeRoute true when no existing row', LiveTrackingService::shouldRecomputeRoute(null, 53.54, -113.50, $now));
lt_check('shouldRecomputeRoute false within min interval', !LiveTrackingService::shouldRecomputeRoute([
    'route_computed_at' => gmdate('Y-m-d H:i:s', $now - 10),
    'route_origin_lat' => 53.54,
    'route_origin_lng' => -113.50,
    'route_error_until' => null,
], 53.545, -113.50, $now));
lt_check('shouldRecomputeRoute true after min interval + >= 120m move', LiveTrackingService::shouldRecomputeRoute([
    'route_computed_at' => gmdate('Y-m-d H:i:s', $now - 35),
    'route_origin_lat' => 53.5400,
    'route_origin_lng' => -113.5000,
    'route_error_until' => null,
], 53.5420, -113.5000, $now));
lt_check('shouldRecomputeRoute false during error cooldown', !LiveTrackingService::shouldRecomputeRoute([
    'route_computed_at' => gmdate('Y-m-d H:i:s', $now - 120),
    'route_origin_lat' => 53.5400,
    'route_origin_lng' => -113.5000,
    'route_error_until' => gmdate('Y-m-d H:i:s', $now + 60),
], 53.5450, -113.5000, $now));

echo "== LiveTrackingService Google Routes API v2 Contract\n";
$captured = [];
$mockOk = function (string $url, array $headers, string $body) use (&$captured) {
    $captured = ['url' => $url, 'headers' => $headers, 'body' => json_decode($body, true)];
    return [200, json_encode([
        'routes' => [[
            'duration' => '540s',
            'distanceMeters' => 4120,
            'polyline' => ['encodedPolyline' => '_p~iF~ps|U_ulLnnqC_mqNvxq`@'],
        ]],
    ])];
};
$res = LiveTrackingService::computeGoogleRoute(53.5320, -113.5240, 53.5461, -113.4938, 45, $mockOk, 'test_key_123');
lt_check('computeGoogleRoute parses 200 response', !empty($res['ok']) && $res['eta_seconds'] === 540 && $res['distance_meters'] === 4120 && $res['polyline'] === '_p~iF~ps|U_ulLnnqC_mqNvxq`@');
lt_check('computeGoogleRoute targets Routes API v2 endpoint', $captured['url'] === 'https://routes.googleapis.com/directions/v2:computeRoutes');
lt_check('computeGoogleRoute sends TRAFFIC_AWARE DRIVE payload', ($captured['body']['travelMode'] ?? '') === 'DRIVE' && ($captured['body']['routingPreference'] ?? '') === 'TRAFFIC_AWARE');
lt_check('computeGoogleRoute sends Solution ID header', in_array('X-Goog-Maps-Solution-ID: gmp_git_agentskills_v1', $captured['headers'], true));
lt_check('computeGoogleRoute sends explicit FieldMask header', in_array('X-Goog-FieldMask: routes.duration,routes.distanceMeters,routes.polyline.encodedPolyline', $captured['headers'], true));

$mock429 = function () { return [429, '{"error":{"status":"RESOURCE_EXHAUSTED"}}']; };
$res429 = LiveTrackingService::computeGoogleRoute(53.5320, -113.5240, 53.5461, -113.4938, null, $mock429, 'test_key_123');
lt_check('computeGoogleRoute halts on 429', empty($res429['ok']) && !empty($res429['halted']) && $res429['http_code'] === 429);

$mock403 = function () { return [403, '{"error":{"status":"PERMISSION_DENIED"}}']; };
$res403 = LiveTrackingService::computeGoogleRoute(53.5320, -113.5240, 53.5461, -113.4938, null, $mock403, 'test_key_123');
lt_check('computeGoogleRoute halts on 403', empty($res403['ok']) && !empty($res403['halted']) && $res403['http_code'] === 403);

echo "== TrackingNotificationService Phone, Templates, Email & Twilio SMS\n";
lt_check('normalizePhone formats 10-digit CA number to +1', TrackingNotificationService::normalizePhone('(780) 555-0199') === '+17805550199');
lt_check('normalizePhone preserves international E.164', TrackingNotificationService::normalizePhone('+256 783 335 335') === '+256783335335');
lt_check('normalizePhone rejects empty/short', TrackingNotificationService::normalizePhone('123') === null);

$sampleTask = ['id' => 42, 'service' => 'snow-removal', 'mode' => 'on_demand', 'contractor_name' => 'Alex Snow Pro'];
$mOtw = TrackingNotificationService::composeMessage('on_the_way', $sampleTask, ['eta_label' => '12 min', 'track_url' => 'https://nuahnseasonalhub.com/public/track.php?id=42']);
lt_check('composeMessage on_the_way includes ETA & link', strpos($mOtw['sms'], '12 min') !== false && strpos($mOtw['sms'], 'track.php?id=42') !== false && strpos($mOtw['email_html'], 'Track live on map') !== false);

$mArrSoon = TrackingNotificationService::composeMessage('arriving_soon', $sampleTask, ['eta_label' => '4 min', 'distance_label' => '450 m', 'track_url' => 'https://nuahnseasonalhub.com/public/track.php?id=42']);
lt_check('composeMessage arriving_soon includes distance & ETA', strpos($mArrSoon['body'], '4 min') !== false && strpos($mArrSoon['body'], '450 m') !== false);

$mArrived = TrackingNotificationService::composeMessage('arrived', $sampleTask, ['track_url' => 'https://nuahnseasonalhub.com/public/track.php?id=42']);
lt_check('composeMessage arrived has arrival copy', stripos($mArrived['title'], 'arrived') !== false);

$mDelayed = TrackingNotificationService::composeMessage('eta_delayed', $sampleTask, ['eta_label' => '25 min', 'track_url' => 'https://nuahnseasonalhub.com/public/track.php?id=42']);
lt_check('composeMessage eta_delayed includes updated ETA', strpos($mDelayed['body'], '25 min') !== false);

$mPaused = TrackingNotificationService::composeMessage('sharing_paused', $sampleTask, ['track_url' => 'https://nuahnseasonalhub.com/public/track.php?id=42']);
lt_check('composeMessage sharing_paused mentions GPS paused', stripos($mPaused['title'], 'paused') !== false);

$smsReq = [];
$mockTwilio = function (string $url, string $sid, string $tok, string $postFields) use (&$smsReq) {
    $smsReq = ['url' => $url, 'sid' => $sid, 'tok' => $tok, 'body' => $postFields];
    return [201, '{"sid":"SM123"}'];
};
$smsRes = TrackingNotificationService::sendSms('780-555-0199', 'Test ETA', $mockTwilio, ['sid' => 'AC_TEST', 'token' => 'TOK_TEST', 'from' => '+17805550000']);
lt_check('sendSms posts E.164 payload to Twilio', !empty($smsRes['ok']) && strpos($smsReq['url'], '/Accounts/AC_TEST/Messages.json') !== false && strpos($smsReq['body'], 'To=%2B17805550199') !== false);

$smsSkipped = TrackingNotificationService::sendSms('780-555-0199', 'Test ETA', $mockTwilio, ['sid' => '', 'token' => '', 'from' => '']);
lt_check('sendSms skips gracefully when unconfigured', empty($smsSkipped['ok']) && !empty($smsSkipped['skipped']));

$emailSent = null;
$emailRes = TrackingNotificationService::sendEmail('client@example.com', 'Subject', '<p>Hi</p>', 'Hi', function ($to, $sub) use (&$emailSent) {
    $emailSent = [$to, $sub];
    return true;
});
lt_check('sendEmail delivers via transport', !empty($emailRes['ok']) && $emailSent === ['client@example.com', 'Subject']);

echo "== SmsService API Key Auth & MessagingServiceSid\n";
$apiKeyReq = [];
$mockApiKey = function (string $url, string $user, string $pass, string $postFields) use (&$apiKeyReq) {
    $apiKeyReq = ['url' => $url, 'user' => $user, 'pass' => $pass, 'body' => $postFields];
    return [201, '{"sid":"SM_APIKEY_1"}'];
};
$resApiKey = SmsService::send('780-555-0199', 'Arriving in 4 min', $mockApiKey, [
    'account_sid' => 'AC_ACC_1',
    'api_key_sid' => 'SK_KEY_1',
    'api_key_secret' => 'SEC_1',
    'auth_token' => 'TOK_FALLBACK',
    'from' => '+15875550100',
]);
lt_check('SmsService prefers API Key SID + Secret over Auth Token', !empty($resApiKey['ok']) && $resApiKey['sid'] === 'SM_APIKEY_1' && $apiKeyReq['user'] === 'SK_KEY_1' && $apiKeyReq['pass'] === 'SEC_1' && strpos($apiKeyReq['url'], '/Accounts/AC_ACC_1/Messages.json') !== false);

$resMsgSvc = SmsService::send('+17805550199', 'Hello', $mockApiKey, [
    'account_sid' => 'AC_ACC_1',
    'api_key_sid' => 'SK_KEY_1',
    'api_key_secret' => 'SEC_1',
    'messaging_service_sid' => 'MG_SVC_99',
]);
lt_check('SmsService supports MessagingServiceSid without From', !empty($resMsgSvc['ok']) && strpos($apiKeyReq['body'], 'MessagingServiceSid=MG_SVC_99') !== false);

$resNoFrom = SmsService::send('+17805550199', 'Hello', $mockApiKey, [
    'account_sid' => 'AC_ACC_1',
    'api_key_sid' => 'SK_KEY_1',
    'api_key_secret' => 'SEC_1',
]);
lt_check('SmsService skips cleanly when From & MessagingServiceSid are both empty', empty($resNoFrom['ok']) && !empty($resNoFrom['skipped']));

echo "\nResults: $pass passed, $fail failed.\n";
exit($fail > 0 ? 1 : 0);
