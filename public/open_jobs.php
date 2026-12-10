<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// public/open_jobs.php: contractor-side "Open jobs near you" board on live data (includes/marketplace/jobs.php mk_board).
// Only contractors approved in the vetting queue see jobs. Snow jobs: accept at the posted price or counter-bid.
// Roadside requests are broadcast by distance; the first technician to accept wins. Scheduled repairs open the quote builder.
require_once("../config/init.php");
requireLogin('provider');
require_once("../includes/marketplace/view.php");
require_once("../includes/weather.php");
$uid = mk_uid();
$prof = mk_profile($uid);
$approved = $prof && $prof['vetting_status'] === 'approved';
$f = in_array($_GET['f'] ?? 'all', ['all', 'snow-removal', 'mobile-mechanics', 'roadside'], true) ? ($_GET['f'] ?? 'all') : 'all';
$filters = ['all' => 'All', 'snow-removal' => 'Snow removal', 'mobile-mechanics' => 'Mechanics', 'roadside' => 'Roadside now'];

// Auto-location from saved cookie or manual city override (e.g. checking hometown while travelling)
$manualCity = trim((string) ($_GET['city'] ?? ''));
$ovLat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
$ovLng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : null;
if ($manualCity !== '' && ($ovLat === null || $ovLng === null)) {
    $geo = nu_wx_geocode($manualCity, 1);
    if (!empty($geo[0])) {
        $ovLat = (float) $geo[0]['lat'];
        $ovLng = (float) $geo[0]['lon'];
    }
} elseif ($manualCity === '' && $ovLat === null && !empty($_COOKIE['nuahn_wx_loc_v2'])) {
    $lc = json_decode((string) $_COOKIE['nuahn_wx_loc_v2'], true);
    if (is_array($lc) && isset($lc['lat'], $lc['lon'])) {
        $ovLat = (float) $lc['lat'];
        $ovLng = (float) $lc['lon'];
        $manualCity = (string) ($lc['city'] ?? '');
    }
}

$jobs = $approved ? mk_board($uid) : [];
$show = array_values(array_filter($jobs, function ($j) use ($f) { return $f === 'all' || ($f === 'roadside' ? $j['mode'] === 'roadside' : $j['service'] === $f); }));

// Re-sort nearest jobs first relative to active/manual city
if ($show && ($ovLat !== null && $ovLng !== null || $manualCity !== '')) {
    $cityNeedle = mb_strtolower(trim(explode(',', $manualCity)[0] ?? ''));
    foreach ($show as &$jb) {
        if ($ovLat !== null && $ovLng !== null && !empty($jb['lat']) && !empty($jb['lng'])) {
            $dLat = deg2rad((float) $jb['lat'] - $ovLat);
            $dLon = deg2rad((float) $jb['lng'] - $ovLng);
            $a = sin($dLat / 2) ** 2 + cos(deg2rad($ovLat)) * cos(deg2rad((float) $jb['lat'])) * sin($dLon / 2) ** 2;
            $jb['distance_km'] = round(6371 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
        }
        $jb['_city_match'] = ($cityNeedle !== '' && str_contains(mb_strtolower((string) ($jb['address'] ?? '')), $cityNeedle)) ? 1 : 0;
    }
    unset($jb);
    usort($show, function ($a, $b) {
        if (($a['_city_match'] ?? 0) !== ($b['_city_match'] ?? 0)) return ($b['_city_match'] ?? 0) <=> ($a['_city_match'] ?? 0);
        return ($a['distance_km'] ?? 999999) <=> ($b['distance_km'] ?? 999999);
    });
}
$trades = $prof ? mk_trades($prof) : [];
$tradeNames = array_map(function ($t) { return $t === 'snow-removal' ? 'snow removal' : 'mobile mechanics'; }, $trades);
include_once("../includes/header.php");
?>
<div class="console">
  <?= nu_console_nav(nu_provider_nav(), 'open', 'Contractor workspace', 'Choose the jobs<br>that suit<br>your day.') ?>
  <main class="console__main oj-page" id="open-jobs">
    <header class="pd-head">
      <div><h1>Open jobs near you</h1><p>Accept at the client’s price or send your own. Verified clients, funds held before you start.</p></div>
      <?= mk_test_note() ?>
    </header>

<?php if (!$approved): ?>
    <div class="mk-note mk-note--warn" role="status">
      <?= nu_icon('shield-exclamation') ?>
      <div><b><?= $prof && $prof['vetting_status'] === 'pending' || $prof && $prof['vetting_status'] === 'in_review' ? 'Your application is being reviewed.' : 'Finish your contractor profile to see jobs.' ?></b>
        <p>Only contractors approved by Nuahn can see open jobs, send offers and quotes. <?= $prof ? 'Status: <b>' . nu_e(str_replace('_', ' ', $prof['vetting_status'])) . '</b>.' : '' ?></p>
        <a class="btn btn-primary btn-sm" href="<?= nu_e(nu_url('public/contractor_setup.php')) ?>">Open my application</a></div>
    </div>
<?php else: ?>
    <div class="oj-bar">
      <nav class="oj-filters" aria-label="Filter jobs"><?php foreach ($filters as $k => $l): ?><a href="?f=<?= nu_e($k) ?><?= $manualCity !== '' ? '&city=' . rawurlencode($manualCity) : '' ?>"<?= $k === $f ? ' aria-current="true"' : '' ?>><?= nu_e($l) ?></a><?php endforeach; ?></nav>
      <form method="get" style="display:inline-flex;align-items:center;gap:6px;padding:4px 6px 4px 12px;border-radius:999px;background:var(--surface);border:1px solid var(--line)">
        <input type="hidden" name="f" value="<?= nu_e($f) ?>">
        <?= nu_lucide('map-pin', 14) ?>
        <input type="text" name="city" value="<?= nu_e($manualCity) ?>" placeholder="Switch city (e.g. Edmonton)" style="border:0;background:transparent;color:var(--ink);font-size:12px;outline:none;width:155px">
        <button type="submit" class="btn btn-primary btn-sm" style="padding:4px 12px;font-size:12px">Go</button>
      </form>
      <?= mk_form('online_toggle', ['online' => $prof['is_online'] ? '0' : '1'], 'class="oj-on"', 'provider_home.php') ?>
        <button type="submit" class="btn btn-ghost btn-sm"><?= $prof['is_online'] ? nu_icon('check-circle-fill') . ' Online · go offline' : nu_icon('pause-circle') . ' Offline · go online' ?></button></form>
    </div>

    <p class="oj-info"><?= nu_icon('shield-check') ?><span>You are approved for <b><?= nu_e(implode(' and ', $tradeNames)) ?></b> within <b><?= (int) $prof['radius_km'] ?> km</b> of your base. Payments are held by a secure processor and paid out after the client approves your photos; Nuahn keeps a <b><?= (int) MK_COMMISSION_PCT ?>%</b> commission.</span></p>

    <div class="oj-list" id="oj-list">
<?php foreach ($show as $j) echo nu_open_job_card($j); ?>
    </div>
    <div class="oj-empty" id="oj-empty" <?= $show ? 'hidden' : '' ?>>
      <?php nu_empty('megaphone', 'No jobs match this filter', 'New tasks appear here as clients post them. Try another filter or widen your service radius in your profile.', '<a class="btn btn-primary" href="?f=all">Show all jobs</a>'); ?>
    </div>
<?php endif; ?>
    <p class="oj-foot"><a href="<?= nu_e(nu_url('public/provider_dashboard.php')) ?>#earnings"><?= nu_icon('wallet2') ?> See what you have earned</a></p>
  </main>
</div>
<script src="<?= nu_e(nu_asset('public/assets/jobs.js')) ?>" defer></script>
<script>
document.addEventListener('oj:skip', function () { var l = document.getElementById('oj-list'); if (l && !l.querySelector('[data-oj]:not([hidden])')) document.getElementById('oj-empty').hidden = false; });
</script>
<?php include_once("../includes/footer.php"); ?>
