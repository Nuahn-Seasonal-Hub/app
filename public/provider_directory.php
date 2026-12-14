<?php
// public/provider_directory.php — Searchable & filterable directory of vetted service providers.
require_once("../config/init.php");
require_once("../includes/weather.php");
require_once("../includes/onboarding.php");
ob_ensure_users_schema();

$search     = trim((string) ($_GET['search'] ?? ''));
$location   = trim((string) ($_GET['location'] ?? $_GET['city'] ?? ''));
$profession = trim((string) ($_GET['profession'] ?? ''));
$userLat    = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
$userLng    = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : null;

// Auto-location fallback from saved weather/location cookie if no manual override
if ($userLat === null && $userLng === null && !empty($_COOKIE['nuahn_wx_loc_v2'])) {
    $locCookie = json_decode((string) $_COOKIE['nuahn_wx_loc_v2'], true);
    if (is_array($locCookie) && isset($locCookie['lat'], $locCookie['lon'])) {
        $userLat = (float) $locCookie['lat'];
        $userLng = (float) $locCookie['lon'];
        if ($location === '' && !empty($locCookie['city']) && !isset($_GET['location']) && !isset($_GET['city'])) {
            $location = (string) $locCookie['city'];
        }
    }
}
// If user manually typed a different city without lat/lng, geocode it for proximity sorting
if ($location !== '' && ($userLat === null || $userLng === null)) {
    $geo = nu_wx_geocode($location, 1);
    if (!empty($geo[0])) {
        $userLat = (float) $geo[0]['lat'];
        $userLng = (float) $geo[0]['lon'];
    }
}

$providers = [];
try {
    $sql = "
        SELECT
            u.id,
            COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))), ''), u.name, 'Provider') AS display_name,
            u.photo,
            COALESCE(NULLIF(u.location, ''), u.address, '') AS location_label,
            u.latitude,
            u.longitude,
            u.profession,
            u.professional_bio,
            u.years_experience,
            u.verification_status,
            u.identity_verified,
            u.face_verified,
            u.stripe_identity_status,
            cp.chk_identity,
            COALESCE(NULLIF(cp.rating_avg, 0), AVG(pr.rating), 0) AS avg_rating,
            GREATEST(COALESCE(cp.rating_count, 0), COUNT(pr.id)) AS review_count
        FROM users u
        JOIN contractor_profiles cp ON cp.user_id = u.id AND cp.vetting_status = 'approved'
        LEFT JOIN provider_reviews pr ON pr.provider_id = u.id
        WHERE u.role = 'provider' AND COALESCE(u.status, 'active') != 'suspended'
    ";
    $params = [];

    if ($search !== '') {
        $sql .= " AND (u.firstname LIKE ? OR u.lastname LIKE ? OR u.name LIKE ? OR u.profession LIKE ? OR u.professional_bio LIKE ?)";
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($profession !== '') {
        $sql .= " AND u.profession LIKE ?";
        $params[] = '%' . $profession . '%';
    }

    $sql .= " GROUP BY u.id LIMIT 100";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $providers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Sort nearest providers first (by Haversine distance + city name match)
    $cityNeedle = mb_strtolower(trim(explode(',', $location)[0] ?? ''));
    foreach ($providers as &$p) {
        $p['_dist_km'] = null;
        if ($userLat !== null && $userLng !== null && !empty($p['latitude']) && !empty($p['longitude'])) {
            $dLat = deg2rad((float) $p['latitude'] - $userLat);
            $dLon = deg2rad((float) $p['longitude'] - $userLng);
            $a = sin($dLat / 2) ** 2 + cos(deg2rad($userLat)) * cos(deg2rad((float) $p['latitude'])) * sin($dLon / 2) ** 2;
            $p['_dist_km'] = round(6371 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
        }
        $p['_city_match'] = ($cityNeedle !== '' && str_contains(mb_strtolower((string) $p['location_label']), $cityNeedle)) ? 1 : 0;
    }
    unset($p);

    usort($providers, function ($a, $b) {
        if ($a['_city_match'] !== $b['_city_match']) return $b['_city_match'] <=> $a['_city_match'];
        $da = $a['_dist_km'] ?? 999999;
        $db = $b['_dist_km'] ?? 999999;
        if ($da !== $db) return $da <=> $db;
        return ($b['avg_rating'] <=> $a['avg_rating']);
    });
} catch (Throwable $e) {
    $providers = [];
}

include_once("../includes/header.php");
?>
<?php $inWs = isset($_SESSION['user_id']); ?>
<?php if ($inWs): nu_workspace_open(nu_workspace_role(), 'providers'); ?>
  <header class="pd-head">
    <div><h1>Provider Directory</h1><p>Browse vetted local seasonal service pros, compare ratings, and message providers directly.</p></div>
    <span class="nu-pill"><?= nu_lucide('shield-check', 13) ?> <?= count($providers) ?> Vetted</span>
  </header>
<?php else: ?>
<div class="nu-wrap">
  <?php
    $heroActs = '<a class="btn btn-primary btn-sm" href="' . nu_e(nu_url('public/post_task.php')) . '">' . nu_lucide('plus', 14) . ' Post a Task</a>'
              . '<a class="btn btn-soft btn-sm" href="' . nu_e(nu_url('public/inbox.php')) . '">' . nu_lucide('message-circle', 14) . ' Inbox</a>';
    $asideHtml = '<div class="nu-glass-card">'
               . '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px"><span class="nu-pill">' . nu_lucide('shield-check', 13) . ' Vetted Network</span><strong class="nu-tabnums" style="font-size:1.1rem">' . count($providers) . '</strong></div>'
               . '<div style="font-size:12.5px;color:var(--muted)">Sorted nearest first with live ratings and direct messaging.</div>'
               . '</div>';
    nu_page_hero('Local Network', 'Provider <span>Directory</span>', 'Browse vetted local seasonal service pros, compare ratings, and message providers directly.', $heroActs, $asideHtml);
  ?>
<?php endif; ?>

  <form method="get" class="nu-filter-pillbar<?= $inWs ? '' : ' nu-filter-pillbar--overlap' ?>">
    <div class="nu-filter-pillbar__seg">
      <?= nu_lucide('search', 15) ?>
      <input type="search" name="search" value="<?= nu_e($search) ?>" placeholder="Search name, skill, or bio…">
    </div>
    <div class="nu-filter-pillbar__div"></div>
    <div class="nu-filter-pillbar__seg">
      <?= nu_lucide('map-pin', 15) ?>
      <input type="text" name="location" value="<?= nu_e($location) ?>" placeholder="City or area…">
    </div>
    <div class="nu-filter-pillbar__div"></div>
    <div class="nu-filter-pillbar__seg">
      <?= nu_lucide('wrench', 15) ?>
      <input type="text" name="profession" value="<?= nu_e($profession) ?>" placeholder="Trade / profession…">
    </div>
    <button type="submit" class="btn btn-primary btn-sm" style="padding:10px 20px;flex-shrink:0"><?= nu_lucide('search', 14) ?> Filter</button>
  </form>

  <?php if (!$providers): ?>
    <div class="nu-empty-card">
      <div class="nu-empty-box__ic"><?= nu_lucide('users', 24) ?></div>
      <div style="font-weight:700">No providers matched your filters</div>
      <p style="font-size:13px;color:var(--muted);margin:0">Try broadening your location or trade search.</p>
      <a class="btn btn-soft btn-sm" href="provider_directory.php">Reset filters</a>
    </div>
  <?php else: ?>
    <div class="nu-dir-grid">
      <?php foreach ($providers as $p):
        $initials = strtoupper(mb_substr(trim((string) $p['display_name']), 0, 2));
        $rating   = number_format((float) $p['avg_rating'], 1);
      ?>
        <article class="nu-dir-card">
          <div class="nu-dir-card__top">
            <div class="nu-dir-card__id">
              <?php if (nu_upload_exists($p['photo'] ?? '')): ?>
                <img src="<?= nu_e(nu_upload_url($p['photo'])) ?>" alt="<?= nu_e($p['display_name']) ?>" class="nu-dir-card__av" loading="lazy">
              <?php else: ?>
                <span class="nu-dir-card__av"><?= nu_e($initials) ?></span>
              <?php endif; ?>
              <div style="min-width:0">
                <?php $pIdVerified = ob_provider_identity_verified($p); ?>
                <div class="nu-dir-card__name">
                  <span style="overflow:hidden;text-overflow:ellipsis"><?= nu_e($p['display_name']) ?></span>
                  <?php if ($pIdVerified): ?>
                    <span style="color:var(--accent);display:inline-flex" title="<?= ($p['stripe_identity_status'] ?? '') === 'verified' ? 'Identity Verified (Stripe Identity biometric check)' : 'Identity Verified' ?>"><?= nu_lucide('badge-check', 15) ?></span>
                  <?php endif; ?>
                </div>
                <div class="nu-dir-card__role"><?= nu_e($p['profession'] ?: 'Seasonal Service Provider') ?></div>
              </div>
            </div>
            <div style="text-align:right;flex-shrink:0" class="nu-tabnums">
              <div style="font-size:12.5px;font-weight:700;color:var(--accent);display:inline-flex;align-items:center;gap:3px"><?= nu_lucide('star', 13) ?> <?= nu_e($rating) ?></div>
              <div style="font-size:11px;color:var(--muted)"><?= (int) $p['review_count'] ?> reviews</div>
            </div>
          </div>

          <div style="display:flex;flex-wrap:wrap;gap:6px">
            <?php if ($pIdVerified): ?>
              <span class="nu-pill nu-pill--ok" title="<?= ($p['stripe_identity_status'] ?? '') === 'verified' ? 'Biometric government ID and live selfie verified' : 'Government ID verified' ?>"><?= nu_lucide('badge-check', 12) ?> ID Verified</span>
            <?php endif; ?>
            <?php if ($p['_dist_km'] !== null): ?>
              <span class="nu-pill"><?= nu_lucide('map-pin', 12) ?> <?= nu_e($p['_dist_km']) ?> km away</span>
            <?php elseif ($p['location_label'] !== ''): ?>
              <span class="nu-pill nu-pill--muted"><?= nu_lucide('map-pin', 12) ?> <?= nu_e($p['location_label']) ?></span>
            <?php endif; ?>
            <?php if (!empty($p['years_experience'])): ?>
              <span class="nu-pill nu-pill--muted"><?= nu_lucide('clock', 12) ?> <?= (int) $p['years_experience'] ?> yrs</span>
            <?php endif; ?>
          </div>

          <p class="nu-dir-card__bio"><?= !empty($p['professional_bio']) ? nu_e(mb_substr((string) $p['professional_bio'], 0, 140)) : 'Available for local seasonal bookings.' ?></p>

          <div class="nu-dir-card__acts">
            <a class="btn btn-soft btn-sm" style="flex:1;justify-content:center" href="provider_profile.php?id=<?= (int) $p['id'] ?>">View Profile</a>
            <?php if ($inWs): ?>
              <a class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:6px" href="chat.php?user_id=<?= (int) $p['id'] ?>"><?= nu_lucide('message-circle', 14) ?> Message</a>
            <?php else: ?>
              <a class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:6px" href="<?= nu_e(nu_url('public/post_task.php')) ?>"><?= nu_lucide('plus', 14) ?> Book</a>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php if ($inWs) { nu_workspace_close(); } else { echo '</div>'; } ?>
<?php include_once("../includes/footer.php"); ?>
