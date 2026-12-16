<?php
// public/index.php - Landing page for Nuahn Seasonal Hub (client design v2).
// Services, weather, next booking and plans are SAMPLE DATA from /fixtures (see docs/UI-DATA-HOOKUP.md).
require_once("../config/init.php");
require_once("../includes/weather.php");
$addr = trim((string) ($_GET['address'] ?? ''));
$addrQs = $addr !== '' ? '?address=' . rawurlencode($addr) : '';
$homeWxLat = null;
$homeWxLon = null;
$homeWxCity = '';
if ($addr !== '') {
    $addrHits = nu_wx_geocode($addr, 1);
    if (!empty($addrHits[0])) {
        $homeWxLat = (float) $addrHits[0]['lat'];
        $homeWxLon = (float) $addrHits[0]['lon'];
        $homeWxCity = (string) $addrHits[0]['city'];
        nu_wx_save_location($homeWxLat, $homeWxLon, $homeWxCity);
    }
}
include_once("../includes/header.php");

$services = nu_fixture('services');
$weather  = nu_wx_fetch($homeWxLat, $homeWxLon, $homeWxCity);
$isClient = isRole('client');
$postUrl = $isClient ? nu_url('public/post_task.php') : nu_url('public/register.php?next=' . rawurlencode('public/post_task.php'));
?>

<?php
$seasonMeta = [
    'winter' => ['label' => 'WINTER', 'title2' => 'Winter Care',    'feat' => 'Driveway Snow Clearing'],
    'spring' => ['label' => 'SPRING', 'title2' => 'Spring Cleanup', 'feat' => 'Yard & Gutter Refresh'],
    'summer' => ['label' => 'SUMMER', 'title2' => 'Summer Care',    'feat' => 'Lawn & Mobile Detailing'],
    'fall'   => ['label' => 'FALL',   'title2' => 'Fall Prep',      'feat' => 'Leaf Removal & Winterizing'],
];
$sm = $seasonMeta[$nuSeason ?? 'winter'] ?? $seasonMeta['winter'];
?>
<div class="wrap nu-v4-wrap">
  <div class="nu-v4-frame">
    <section class="nu-v4-hero">
      <div class="nu-v4-hero__grid">
        <div>
          <div class="nu-v4-eyebrow">EVERY SEASON &middot; ONE TRUSTED HUB &middot; <?= nu_e($sm['label']) ?></div>
          <h1 class="nu-v4-title">Effortless Home<br><span><?= nu_e($sm['title2']) ?></span> On Demand</h1>
          <p class="nu-v4-lead">Connect with vetted local pros for snow clearing, mobile mechanics, and year-round seasonal care &mdash; with escrow protection and photo proof.</p>
          <div class="lhero__actions">
            <a class="nu-cta-pill" href="#services">
              <span>Explore Services</span>
              <span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span>
            </a>
            <a class="nu-glass-pill" href="<?= nu_e(nu_url('public/calendar.php')) ?>">
              <span class="nu-glass-pill__dot"></span>
              <span>Live Weather Sync</span>
            </a>
          </div>
        </div>

        <div>
          <a class="nu-spot-card" href="<?= nu_e(nu_book_url('snow-removal')) ?>">
            <div class="nu-spot-card__top">
              <div>
                <span class="nu-pill">Next Available</span>
                <div class="nu-spot-card__title"><?= nu_e($sm['feat']) ?></div>
                <div class="nu-spot-card__sub"><?= nu_lucide('map-pin', 14) ?> <?= nu_e($weather['city'] ?? 'Edmonton, AB') ?> &middot; Today</div>
              </div>
              <span class="nu-spot-card__go" aria-hidden="true"><?= nu_lucide('arrow-right', 15) ?></span>
            </div>
            <div class="nu-spot-card__foot">
              <span class="nu-tabnums">Est. $75 &ndash; $110 CAD</span>
              <span class="nu-spot-card__rate nu-tabnums"><?= nu_lucide('star', 13) ?> 4.9 (124)</span>
            </div>
          </a>
        </div>
      </div>
    </section>

<?php
$isProviderUser = isRole('provider');
$searchAction = $isProviderUser
    ? nu_url('public/open_jobs.php')
    : ($isClient ? nu_url('public/provider_directory.php') : nu_url('public/service.php'));
$activeCity = $addr !== '' ? $addr : ($weather['city'] ?? 'Edmonton, AB');
$activeLat  = $weather['lat'] ?? '';
$activeLng  = $weather['lon'] ?? '';
?>
    <form class="nu-v4-search" id="nuHeroSearch" action="<?= nu_e($searchAction) ?>" method="get" role="search">
      <label class="nu-v4-search__seg">
        <?= nu_lucide('briefcase', 16) ?>
        <div style="flex:1;min-width:0">
          <div class="nu-v4-search__lbl">Service</div>
          <select name="<?= $isProviderUser ? 'f' : ($isClient ? 'profession' : 's') ?>" aria-label="Select service">
            <option value="<?= $isClient ? 'Snow' : 'snow-removal' ?>"<?= ($nuSeason ?? '') === 'winter' ? ' selected' : '' ?>>Driveway Snow Clearing</option>
            <option value="<?= $isClient ? 'Mechanic' : 'mobile-mechanics' ?>">Mobile Mechanics &amp; Roadside</option>
            <option value="<?= $isClient ? 'Lawn' : 'lawn-mowing' ?>"<?= ($nuSeason ?? '') === 'summer' ? ' selected' : '' ?>>Lawn &amp; Yard Care</option>
            <option value="<?= $isClient ? 'Cleanup' : 'fall-cleanup' ?>"<?= ($nuSeason ?? '') === 'fall' ? ' selected' : '' ?>>Fall Cleanup &amp; Winterizing</option>
            <option value="<?= $isClient ? 'Cleaning' : 'garbage-bin-cleaning' ?>"<?= ($nuSeason ?? '') === 'spring' ? ' selected' : '' ?>>Garbage Bin Cleaning</option>
            <option value="<?= $isClient ? 'Detailing' : 'car-wash' ?>">Car Wash &amp; Detailing</option>
          </select>
        </div>
      </label>
      <div class="nu-v4-search__div"></div>
      <div class="nu-v4-search__seg">
        <?= nu_lucide('map-pin', 16) ?>
        <div style="flex:1;min-width:0">
          <div class="nu-v4-search__lbl">Location</div>
<?php
$caProvinces = [
    'Alberta',
    'British Columbia',
    'Manitoba',
    'New Brunswick',
    'Newfoundland and Labrador',
    'Northwest Territories',
    'Nova Scotia',
    'Nunavut',
    'Ontario',
    'Prince Edward Island',
    'Quebec',
    'Saskatchewan',
    'Yukon',
];
$isExactProv = in_array($activeCity, $caProvinces, true);
?>
          <select id="nuLocInput" name="<?= $isProviderUser ? 'city' : ($isClient ? 'location' : 'address') ?>" aria-label="Select Canadian province or city">
<?php if ($activeCity !== '' && !$isExactProv): ?>
            <option value="<?= nu_e($activeCity) ?>" data-auto-loc="1" selected><?= nu_e($activeCity) ?></option>
<?php endif; ?>
<?php foreach ($caProvinces as $prov): ?>
            <option value="<?= nu_e($prov) ?>"<?= ($isExactProv && $activeCity === $prov) ? ' selected' : '' ?>><?= nu_e($prov) ?></option>
<?php endforeach; ?>
          </select>
          <input type="hidden" id="nuLocLat" name="lat" value="<?= nu_e((string) $activeLat) ?>">
          <input type="hidden" id="nuLocLng" name="lng" value="<?= nu_e((string) $activeLng) ?>">
        </div>
        <button type="button" id="nuGeoBtn" class="nu-geo-btn" title="Auto-detect my current location" aria-label="Use my current location"><?= nu_lucide('refresh-cw', 13) ?></button>
      </div>
      <div class="nu-v4-search__div"></div>
      <label class="nu-v4-search__seg">
        <?= nu_lucide('calendar', 16) ?>
        <div style="flex:1;min-width:0">
          <div class="nu-v4-search__lbl">When</div>
          <select name="when" aria-label="Select time window">
            <option value="asap">As soon as possible</option>
            <option value="today_pm" selected>Today, 2&ndash;4 PM</option>
            <option value="tomorrow_am">Tomorrow morning</option>
            <option value="weekend">This weekend</option>
            <option value="seasonal">Seasonal plan</option>
          </select>
        </div>
      </label>
      <button class="btn btn-primary" type="submit" style="padding:11px 22px;display:inline-flex;align-items:center;gap:8px;flex-shrink:0">
        <?= nu_lucide('search', 15) ?> <span><?= $isProviderUser ? 'Find Jobs' : 'Find a Pro' ?></span>
      </button>
    </form>
    <script>
    (function () {
      var sel = document.getElementById('nuLocInput');
      var latEl = document.getElementById('nuLocLat');
      var lngEl = document.getElementById('nuLocLng');
      var geoBtn = document.getElementById('nuGeoBtn');
      if (!sel) return;

      var PROV_MAP = {
        AB: 'Alberta', BC: 'British Columbia', MB: 'Manitoba', NB: 'New Brunswick',
        NL: 'Newfoundland and Labrador', NT: 'Northwest Territories', NS: 'Nova Scotia',
        NU: 'Nunavut', ON: 'Ontario', PE: 'Prince Edward Island', QC: 'Quebec',
        SK: 'Saskatchewan', YT: 'Yukon'
      };

      function saveLocCookie(lat, lon, city) {
        try {
          var v = encodeURIComponent(JSON.stringify({ lat: lat, lon: lon, city: city }));
          document.cookie = 'nuahn_wx_loc_v2=' + v + '; path=/; max-age=2592000; SameSite=Lax';
        } catch (_) {}
      }

      function setAutoCityOption(cityStr) {
        var label = cityStr;
        var m = cityStr.match(/,\s*([A-Z]{2})\b/);
        if (m && PROV_MAP[m[1]]) {
          label = cityStr.replace(/,\s*[A-Z]{2}\b/, ', ' + PROV_MAP[m[1]]);
        }
        var opt = sel.querySelector('option[data-auto-loc]');
        if (!opt) {
          opt = document.createElement('option');
          opt.setAttribute('data-auto-loc', '1');
          sel.insertBefore(opt, sel.firstChild);
        }
        opt.value = cityStr;
        opt.textContent = label;
        sel.value = cityStr;
        if (typeof sel._nuSync === 'function') sel._nuSync();
      }

      sel.addEventListener('change', function () {
        var chosen = sel.options[sel.selectedIndex];
        if (!chosen || !chosen.hasAttribute('data-auto-loc')) {
          try { localStorage.setItem('nuahn_loc_manual', '1'); } catch (_) {}
          if (latEl) latEl.value = '';
          if (lngEl) lngEl.value = '';
          saveLocCookie(null, null, sel.value);
        }
      });

      function detectLocation(force) {
        if (!navigator.geolocation) return;
        try {
          if (!force && localStorage.getItem('nuahn_loc_manual') === '1') return;
        } catch (_) {}
        navigator.geolocation.getCurrentPosition(function (pos) {
          var lat = pos.coords.latitude.toFixed(4);
          var lon = pos.coords.longitude.toFixed(4);
          if (latEl) latEl.value = lat;
          if (lngEl) lngEl.value = lon;
          fetch('<?= nu_e(nu_url('public/weather_api.php')) ?>?lat=' + lat + '&lon=' + lon)
            .then(function (r) { return r.json(); })
            .then(function (d) {
              if (d && d.city) {
                setAutoCityOption(d.city);
                saveLocCookie(parseFloat(lat), parseFloat(lon), d.city);
                if (force) { try { localStorage.removeItem('nuahn_loc_manual'); } catch (_) {} }
              }
            }).catch(function () {});
        }, function () {}, { timeout: 6000 });
      }

      if (geoBtn) geoBtn.addEventListener('click', function () { detectLocation(true); });
      detectLocation(false);
    })();
    </script>

<?php if (!empty($_SESSION['user_id'])): ?>
<?php
$homeProviders = [];
try {
    if (isset($pdo)) {
        $pStmt = $pdo->query("
            SELECT
                u.id,
                COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))), ''), u.name, 'Provider') AS display_name,
                u.photo,
                COALESCE(NULLIF(u.location, ''), u.address, '') AS location_label,
                u.latitude,
                u.longitude,
                u.profession,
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
            GROUP BY u.id
            LIMIT 60
        ");
        $homeProviders = $pStmt ? $pStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $uLat = is_numeric($activeLat) ? (float) $activeLat : null;
        $uLng = is_numeric($activeLng) ? (float) $activeLng : null;
        $locParts = array_values(array_filter(array_map('trim', explode(',', mb_strtolower((string) $activeCity)))));
        $provAbbr = [
            'alberta' => 'ab', 'british columbia' => 'bc', 'manitoba' => 'mb', 'new brunswick' => 'nb',
            'newfoundland and labrador' => 'nl', 'northwest territories' => 'nt', 'nova scotia' => 'ns',
            'nunavut' => 'nu', 'ontario' => 'on', 'prince edward island' => 'pe', 'quebec' => 'qc',
            'saskatchewan' => 'sk', 'yukon' => 'yt',
        ];
        foreach ($homeProviders as &$hpRow) {
            $hpRow['_dist_km'] = null;
            if ($uLat !== null && $uLng !== null && !empty($hpRow['latitude']) && !empty($hpRow['longitude'])) {
                $dLat = deg2rad((float) $hpRow['latitude'] - $uLat);
                $dLon = deg2rad((float) $hpRow['longitude'] - $uLng);
                $a = sin($dLat / 2) ** 2 + cos(deg2rad($uLat)) * cos(deg2rad((float) $hpRow['latitude'])) * sin($dLon / 2) ** 2;
                $hpRow['_dist_km'] = round(6371 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
            }
            $pLocLow = mb_strtolower((string) $hpRow['location_label']);
            $matchScore = 0;
            foreach ($locParts as $idx => $part) {
                if ($part !== '' && str_contains($pLocLow, $part)) {
                    $matchScore += ($idx === 0 ? 2 : 1);
                } elseif (isset($provAbbr[$part]) && preg_match('/\b' . $provAbbr[$part] . '\b/', $pLocLow)) {
                    $matchScore += 1;
                }
            }
            $hpRow['_city_match'] = $matchScore;
        }
        unset($hpRow);
        usort($homeProviders, function ($a, $b) {
            if ($a['_city_match'] !== $b['_city_match']) return $b['_city_match'] <=> $a['_city_match'];
            $da = $a['_dist_km'] ?? 999999;
            $db = $b['_dist_km'] ?? 999999;
            if ($da !== $db) return $da <=> $db;
            return ($b['avg_rating'] <=> $a['avg_rating']);
        });
        $homeProviders = array_slice($homeProviders, 0, 6);
    }
} catch (Throwable $e) {
    $homeProviders = [];
}
$avPalette = ['#0F5E8C', '#157A54', '#B44B1E', '#C47A0A', '#3B4256', '#2B5B84'];
?>
    <div class="nu-v4-pro-head">
      <div class="nu-v4-pro-head__l">
        <span class="nu-pill nu-pill--muted">AVAILABLE PROVIDERS</span>
      </div>
      <a class="nu-v4-pro-all" href="<?= nu_e(nu_url('public/provider_directory.php')) ?>">
        <span>View all providers</span> <?= nu_lucide('arrow-right', 14) ?>
      </a>
    </div>
<?php if ($homeProviders): ?>
    <div class="nu-v4-pro-grid">
<?php foreach ($homeProviders as $pi => $hpRow):
    $pName = trim((string) ($hpRow['display_name'] ?? 'Provider'));
    $pProf = trim((string) ($hpRow['profession'] ?? '')) ?: 'Seasonal Service Pro';
    $pLoc  = trim((string) ($hpRow['location_label'] ?? '')) ?: 'Canada';
    $pVer  = function_exists('ob_provider_identity_verified')
        ? ob_provider_identity_verified($hpRow, $hpRow)
        : (!empty($hpRow['identity_verified']) || ($hpRow['face_verified'] ?? '') === 'verified');
    $pRate = (float) ($hpRow['avg_rating'] ?? 0);
    $pRev  = (int) ($hpRow['review_count'] ?? 0);
    $pHref = nu_url('public/provider_profile.php?id=' . (int) $hpRow['id']);
    $pBg   = $avPalette[$pi % count($avPalette)];
?>
      <a class="nu-v4-pcard" href="<?= nu_e($pHref) ?>">
        <div class="nu-v4-pcard__top">
<?php if (nu_upload_exists($hpRow['photo'] ?? '')): ?>
          <img class="nu-v4-pcard__av nu-v4-pcard__av--img" src="<?= nu_e(nu_upload_url($hpRow['photo'])) ?>" alt="<?= nu_e($pName) ?>" loading="lazy">
<?php else: ?>
          <span class="nu-v4-pcard__av" style="background:<?= nu_e($pBg) ?>"><?= nu_e(nu_initials($pName)) ?></span>
<?php endif; ?>
          <div class="nu-v4-pcard__meta">
            <div class="nu-v4-pcard__name">
              <span><?= nu_e($pName) ?></span>
<?php if ($pVer): ?>
              <span class="nu-v4-pcard__ver" title="ID Verified provider"><?= nu_lucide('badge-check', 15) ?></span>
<?php endif; ?>
            </div>
            <div class="nu-v4-pcard__prof"><?= nu_e($pProf) ?></div>
          </div>
          <span class="icon-btn nu-v4-pcard__go" aria-hidden="true"><?= nu_lucide('arrow-right', 14) ?></span>
        </div>
        <div class="nu-v4-pcard__foot">
          <span class="nu-v4-pcard__loc">
            <?= nu_lucide('map-pin', 12) ?>
            <span><?= nu_e($hpRow['_dist_km'] !== null ? ($pLoc . ' · ' . $hpRow['_dist_km'] . ' km') : $pLoc) ?></span>
          </span>
          <span class="nu-v4-pcard__rate nu-tabnums">
            <span style="color:var(--accent)"><?= nu_lucide('star', 13) ?></span>
            <?= $pRev > 0 ? number_format($pRate, 1) . ' <small>(' . $pRev . ')</small>' : 'New' ?>
          </span>
        </div>
      </a>
<?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="nu-v4-pro-empty">
      <span>No providers listed yet in this area.</span>
      <a class="nu-v4-pro-all" href="<?= nu_e(nu_url('public/provider_onboarding.php')) ?>">Become a provider <?= nu_lucide('arrow-right', 14) ?></a>
    </div>
<?php endif; ?>
<?php endif; ?>
  </div>
</div>

<?php
$live = nu_services_by_status('live');
$soon = nu_services_by_status('coming_soon');
uksort($live, function ($x, $y) { $o = ['snow-removal' => 0, 'mobile-mechanics' => 1]; return ($o[$x] ?? 9) <=> ($o[$y] ?? 9); });
$svcSlides = [
    'snow-removal' => [
        ['file' => 'snow-residential-driveway.jpg', 'tag' => 'Residential · Driveway clearing',   'alt' => 'Snow removal pro clearing a Canadian residential driveway with a snowblower'],
        ['file' => 'snow-residential-walkway.jpg',  'tag' => 'Residential · Walkway & steps',     'alt' => 'Snow removal pro clearing and salting a residential front walkway and steps'],
        ['file' => 'snow-residential-blower.jpg',   'tag' => 'Residential · Property clearing',   'alt' => 'Worker using a backpack blower to clear snow at a residential home'],
    ],
    'mobile-mechanics' => [
        ['file' => 'mechanic-onsite.jpg',        'tag' => 'Mobile mechanic · On-site',       'alt' => 'Mobile mechanic working under the hood of a customer car'],
        ['file' => 'mechanic-roadside-tire.jpg', 'tag' => 'Roadside assistance · Tire change', 'alt' => 'Roadside technician changing a tire on the shoulder of a road'],
    ],
];
?>
<section class="wrap nu-v4-services" id="services" aria-labelledby="svc-h">
  <div class="nu-v4-sec-head">
      <div>
        <div class="nu-v4-eyebrow">AVAILABLE &amp; UPCOMING</div>
        <h2 id="svc-h">Our Services</h2>
      </div>
      <div class="nu-v4-sec-aside">
        <?= nu_lucide('map-pin', 14) ?>
        <span><?= $addr !== '' ? 'Available near <strong>' . nu_e($addr) . '</strong>' : 'Vetted local independent pros across Canada' ?></span>
      </div>
    </div>

    <div class="nu-v4-svc-sub">
      <span class="nu-pill nu-pill--accent">Launching first, end of November 2026</span>
    </div>
    <div class="nu-v4-svc-grid nu-v4-svc-grid--live">
<?php foreach ($live as $slug => $sv):
    $svcHref = nu_book_url($slug);
    if ($addrQs !== '' && $slug === 'snow-removal') {
        $svcHref .= (strpos($svcHref, '?') === false ? '?' : '&') . 'address=' . rawurlencode($addr);
    }
    $slides = $svcSlides[$slug] ?? null;
?>
      <article class="nu-v4-scard nu-v4-scard--live">
        <a class="svc__media nu-v4-scard__media<?= $slides ? ' svc-slide' : '' ?>" href="<?= nu_e($svcHref) ?>"<?= $slides ? ' data-svc-slide' : '' ?> aria-label="<?= nu_e($sv['name']) ?>">
<?php if ($slides): ?>
<?php foreach ($slides as $si => $sl):
          $slBase = preg_replace('/\.jpg$/i', '', $sl['file']);
?>
          <figure class="svc-slide__item<?= $si === 0 ? ' is-active' : '' ?>">
            <picture>
              <source type="image/webp" srcset="<?= nu_e(nu_asset('public/assets/img/photos/' . $slBase . '-960.webp')) ?>">
              <img src="<?= nu_e(nu_asset('public/assets/img/photos/' . $slBase . '-960.jpg')) ?>" alt="<?= nu_e($sl['alt']) ?>" width="960" height="536" loading="<?= $si === 0 ? 'eager' : 'lazy' ?>" decoding="async">
            </picture>
            <figcaption class="svc-slide__cap"><?= nu_e($sl['tag']) ?></figcaption>
          </figure>
<?php endforeach; ?>
          <span class="svc-slide__dots" aria-hidden="true"><?php foreach ($slides as $di => $_): ?><i<?= $di === 0 ? ' class="is-active"' : '' ?>></i><?php endforeach; ?></span>
<?php else: ?>
          <?= nu_photo($sv['photo'], $sv['alt'], ['sizes' => '(max-width: 640px) 92vw, (max-width: 1100px) 46vw, 560px']) ?>
<?php endif; ?>
        </a>
        <div class="nu-v4-scard__body">
          <h3><?= nu_e($slug === 'mobile-mechanics' ? 'Mobile Mechanics & Roadside Assistance' : $sv['name']) ?></h3>
          <p><?= nu_e($slug === 'snow-removal' ? 'Residential driveways, walkways, and steps cleared by vetted local pros — plus Premium seasonal & business contracts.' : $sv['blurb']) ?></p>
          <a class="nu-cta-pill nu-v4-scard__cta" href="<?= nu_e($svcHref) ?>" aria-label="<?= nu_e($sv['name'] . ': ' . nu_get_started_label($slug)) ?>">
            <span><?= nu_e(nu_get_started_label($slug)) ?></span>
            <span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 13) ?></span>
          </a>
        </div>
      </article>
<?php endforeach; ?>
      <aside class="nu-v4-scard nu-v4-scard--stats" aria-label="Platform highlights">
        <div class="nu-v4-stats">
          <div>
            <div style="color:var(--muted)"><?= nu_lucide('badge-check', 18) ?></div>
            <div class="nu-v4-stats__n">100%</div>
            <div class="nu-v4-stats__l">Escrow Safe</div>
          </div>
          <div>
            <div style="color:var(--muted)"><?= nu_lucide('users', 18) ?></div>
            <div class="nu-v4-stats__n">250+</div>
            <div class="nu-v4-stats__l">Vetted Pros</div>
          </div>
          <div>
            <div style="color:var(--muted)"><?= nu_lucide('clock', 18) ?></div>
            <div class="nu-v4-stats__n">45 min</div>
            <div class="nu-v4-stats__l">Avg Arrival</div>
          </div>
        </div>
        <div class="nu-v4-avatars">
          <div class="nu-v4-avstack">
            <span style="background:#0F5E8C">JM</span>
            <span style="background:#157A54">PN</span>
            <span style="background:var(--obsidian);color:var(--obsidian-ink)">+</span>
          </div>
          <p style="font-size:12.5px;color:var(--muted);margin:0;line-height:1.45">&ldquo;Cleared my driveway before 7 AM with before &amp; after photos. Seamless.&rdquo;</p>
        </div>
      </aside>
    </div>

    <div class="nu-v4-svc-sub nu-v4-svc-sub--soon">
      <span class="nu-pill nu-pill--muted">Coming soon</span>
      <span class="nu-v4-svc-note">More seasonal services are on the way. Tap one to get notified.</span>
    </div>
    <div class="nu-v4-svc-grid nu-v4-svc-grid--soon">
<?php foreach ($soon as $slug => $sv): ?>
      <article class="nu-v4-scard nu-v4-scard--soon">
        <a class="svc__media nu-v4-scard__media nu-v4-scard__media--sm" href="<?= nu_e(nu_book_url($slug)) ?>" tabindex="-1" aria-hidden="true">
          <?= nu_photo($sv['photo'], $sv['alt'], ['sizes' => '(max-width: 640px) 46vw, (max-width: 1100px) 30vw, 260px']) ?>
          <span class="nu-v4-scard__badge">Coming soon</span>
        </a>
        <div class="nu-v4-scard__body">
          <h3><?= nu_e($sv['name']) ?></h3>
          <a class="btn btn-outline btn-sm nu-v4-scard__notify" href="<?= nu_e(nu_book_url($slug)) ?>" aria-label="<?= nu_e($sv['name']) ?>: coming soon, get notified">
            <span>Get notified</span> <?= nu_lucide('bell', 14) ?>
          </a>
        </div>
      </article>
<?php endforeach; ?>
    </div>
</section>

<script>
(function () {
  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  document.querySelectorAll('[data-svc-slide]').forEach(function (box, idx) {
    var items = box.querySelectorAll('.svc-slide__item');
    var dots = box.querySelectorAll('.svc-slide__dots i');
    if (items.length < 2) return;
    var cur = 0, paused = false;
    function show(n) {
      cur = n % items.length;
      items.forEach(function (el, k) { el.classList.toggle('is-active', k === cur); });
      dots.forEach(function (el, k) { el.classList.toggle('is-active', k === cur); });
    }
    box.addEventListener('mouseenter', function () { paused = true; });
    box.addEventListener('mouseleave', function () { paused = false; });
    if (!reduced) {
      setTimeout(function () {
        setInterval(function () { if (!paused) show(cur + 1); }, 4500);
      }, idx * 1200);
    }
  });
})();
</script>

<?php include_once("../includes/footer.php"); ?>
