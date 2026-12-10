<?php
// public/provider_directory.php — Searchable & filterable directory of vetted service providers.
require_once("../config/init.php");
require_once("../includes/weather.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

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
            COALESCE(AVG(pr.rating), 0) AS avg_rating,
            COUNT(pr.id) AS review_count
        FROM users u
        LEFT JOIN provider_reviews pr ON pr.provider_id = u.id
        WHERE u.role = 'provider'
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
<main class="screen">
  <div class="screen__head">
    <div>
      <h1>Provider Directory</h1>
      <p>Browse local seasonal service pros, view ratings, and message providers directly.</p>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="<?= nu_e(nu_url('public/inbox.php')) ?>">Inbox</a>
  </div>

  <form method="get" class="card shadow-sm mb-4">
    <div class="card-body">
      <div class="row g-2">
        <div class="col-md-4">
          <input type="search" name="search" class="form-control" value="<?= nu_e($search) ?>" placeholder="Search name, skill, or bio…">
        </div>
        <div class="col-md-3">
          <input type="text" name="location" class="form-control" value="<?= nu_e($location) ?>" placeholder="City or area…">
        </div>
        <div class="col-md-3">
          <input type="text" name="profession" class="form-control" value="<?= nu_e($profession) ?>" placeholder="Trade / profession…">
        </div>
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-primary">Filter</button>
        </div>
      </div>
    </div>
  </form>

  <?php if (!$providers): ?>
    <div class="card">
      <div class="nu-empty-box">
        <div class="nu-empty-box__ic"><?= nu_lucide('users', 24) ?></div>
        <div class="fw-semibold mb-1">No providers matched your filters</div>
        <p class="small text-muted mb-3">Try broadening your location or trade search.</p>
        <a class="btn btn-outline-secondary btn-sm" href="provider_directory.php">Reset filters</a>
      </div>
    </div>
  <?php else: ?>
    <div class="row g-3">
      <?php foreach ($providers as $p):
        $initials = strtoupper(mb_substr(trim((string) $p['display_name']), 0, 2));
        $rating   = number_format((float) $p['avg_rating'], 1);
      ?>
        <div class="col-md-6 col-lg-4">
          <div class="card nu-card-lift h-100">
            <div class="card-body d-flex flex-column">
              <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
                <div class="d-flex align-items-center gap-3 min-w-0">
                  <span class="avatar"><?= nu_e($initials) ?></span>
                  <div class="min-w-0">
                    <div class="fw-semibold text-truncate d-flex align-items-center gap-1">
                      <span class="text-truncate"><?= nu_e($p['display_name']) ?></span>
                      <?php if (!empty($p['identity_verified']) || ($p['verification_status'] ?? '') === 'approved'): ?>
                        <span class="nu-pill nu-pill--ok"><?= nu_lucide('badge-check', 13) ?> Verified</span>
                      <?php endif; ?>
                    </div>
                    <div class="small text-muted text-truncate">
                      <?= nu_e($p['profession'] ?: 'Seasonal Service Provider') ?>
                    </div>
                  </div>
                </div>
                <div class="text-end nu-tabnums shrink-0">
                  <div class="small fw-bold" style="color:var(--primary)"><?= nu_lucide('star', 13) ?> <?= nu_e($rating) ?></div>
                  <div class="small text-muted" style="font-size:11px"><?= (int) $p['review_count'] ?> reviews</div>
                </div>
              </div>
              <div class="d-flex flex-wrap gap-2 mb-3">
                <?php if ($p['_dist_km'] !== null): ?>
                  <span class="nu-pill"><?= nu_lucide('map-pin', 13) ?> <?= nu_e($p['_dist_km']) ?> km away</span>
                <?php elseif ($p['location_label'] !== ''): ?>
                  <span class="nu-pill nu-pill--muted"><?= nu_lucide('map-pin', 13) ?> <?= nu_e($p['location_label']) ?></span>
                <?php endif; ?>
                <?php if (!empty($p['years_experience'])): ?>
                  <span class="nu-pill nu-pill--muted"><?= nu_lucide('clock', 13) ?> <?= (int) $p['years_experience'] ?> yrs</span>
                <?php endif; ?>
              </div>
              <?php if (!empty($p['professional_bio'])): ?>
                <p class="small text-muted flex-grow-1 mb-3"><?= nu_e(mb_substr((string) $p['professional_bio'], 0, 140)) ?></p>
              <?php else: ?>
                <p class="small text-muted flex-grow-1 mb-3">Available for local seasonal bookings.</p>
              <?php endif; ?>
              <div class="d-flex gap-2 mt-auto">
                <a class="btn btn-sm btn-outline-primary flex-grow-1" href="provider_profile.php?id=<?= (int) $p['id'] ?>">View Profile</a>
                <a class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" href="chat.php?user_id=<?= (int) $p['id'] ?>"><?= nu_lucide('message-circle', 14) ?> Message</a>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<?php include_once("../includes/footer.php"); ?>
