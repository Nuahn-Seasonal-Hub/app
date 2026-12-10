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
$hp = function ($f) { return nu_url('public/assets/img/photos/' . $f); };
$heroPreload = '<link rel="preload" as="image" type="image/avif" media="(min-width: 641px)" imagesrcset="'
    . $hp('hero-winter-house-768.avif') . ' 768w, ' . $hp('hero-winter-house-1280.avif') . ' 1280w, ' . $hp('hero-winter-house-1920.avif') . ' 1920w" imagesizes="100vw" fetchpriority="high">'
    . "\n  " . '<link rel="preload" as="image" type="image/avif" media="(max-width: 640px)" imagesrcset="'
    . $hp('hero-winter-house-m-480.avif') . ' 480w, ' . $hp('hero-winter-house-m-800.avif') . ' 800w" imagesizes="100vw" fetchpriority="high">';
$GLOBALS['nuPreload'] = $heroPreload;
include_once("../includes/header.php");

$services = nu_fixture('services');
$weather  = nu_wx_fetch($homeWxLat, $homeWxLon, $homeWxCity);
$plans    = nu_fixture('plans');
$next = null;
foreach (nu_fixture('bookings') as $b) { if ($b['id'] === 'NSH-1042') { $next = $b; break; } }
$nextSvc = $next ? ($services[$next['service']] ?? null) : null;
$isClient = isRole('client');
$postUrl = $isClient ? nu_url('public/jobs.php#post') : nu_url('public/register.php?next=' . rawurlencode('public/jobs.php#post'));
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
            <option value="<?= $isClient ? 'Detailing' : 'car-wash-detailing' ?>">Car Wash &amp; Detailing</option>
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

    <div class="nu-v4-bento">
      <div class="nu-v4-bcard">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
          <span class="nu-pill nu-pill--muted">FEATURED SERVICE</span>
          <a class="icon-btn" href="<?= nu_e(nu_book_url('snow-removal')) ?>" style="width:32px;height:32px" aria-label="Open featured service"><?= nu_lucide('arrow-right', 14) ?></a>
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
          <button type="button" class="season-btn" popovertarget="season-menu" aria-label="Switch seasonal theme" title="Seasonal theme">
            <span class="season-dot" data-season-dot style="background:<?= nu_e($nuSeasons[$nuSeason][1]) ?>"></span>
            <span class="season-btn__lbl" data-season-label><?= nu_e($nuSeasons[$nuSeason][0]) ?></span>
          </button>
          <a class="icon-btn" href="<?= nu_e(nu_url('public/calendar.php')) ?>" aria-label="Weather &amp; Service Calendar" title="Weather &amp; Service Calendar" style="width:36px;height:36px"><?= nu_lucide('calendar', 16) ?></a>
        </div>
        <a href="<?= nu_e(nu_book_url('snow-removal')) ?>" style="text-decoration:none;color:inherit">
          <div style="font-size:1.05rem;font-weight:700"><?= nu_e($sm['feat']) ?></div>
          <div style="font-size:12px;color:var(--muted);margin-top:4px;display:flex;align-items:center;gap:5px" class="nu-tabnums">
            <span style="color:var(--accent)"><?= nu_lucide('star', 13) ?></span> 4.9 &middot; Photo-verified completion
          </div>
        </a>
      </div>

      <div class="nu-v4-bcard nu-v4-bcard--soft">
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
          <p style="font-size:11px;color:var(--muted);margin:0;line-height:1.4">&ldquo;Cleared my driveway before 7 AM with before &amp; after photos. Seamless.&rdquo;</p>
        </div>
      </div>

      <a class="nu-v4-bcard nu-v4-bcard--grad" href="<?= nu_e(nu_url('public/plans.php')) ?>">
        <span style="width:36px;height:36px;border-radius:999px;background:rgba(255,255,255,.18);display:inline-flex;align-items:center;justify-content:center"><?= nu_lucide('calendar', 16) ?></span>
        <div>
          <div style="font-size:1.05rem;font-weight:700">Seasonal Plans</div>
          <div style="font-size:12px;opacity:.82;margin-top:4px">Auto-dispatch on snowfall &gt; 5 cm.</div>
        </div>
      </a>
    </div>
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
  <div class="nu-v4-frame nu-v4-services__frame">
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
<?php foreach ($slides as $si => $sl): ?>
          <figure class="svc-slide__item<?= $si === 0 ? ' is-active' : '' ?>">
            <img src="<?= nu_e(nu_asset('public/assets/img/photos/' . $sl['file'])) ?>" alt="<?= nu_e($sl['alt']) ?>" loading="<?= $si === 0 ? 'eager' : 'lazy' ?>" decoding="async">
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
  </div>
</section>

<?php if (false): // Remaining legacy lower landing sections hidden pending placement instructions ?>
<main class="wrap lmain" id="services">
  <section aria-labelledby="svc-h">
    <div class="lsec-head">
      <h2 id="svc-h" class="serif">Our services</h2>
      <p class="lsec-head__aside"><?= $addr !== '' ? nu_icon('geo-alt') . ' Available near <strong>' . nu_e($addr) . '</strong>' : 'Vetted local independent pros. Ready for every season.' ?></p>
    </div>
<?php $live = nu_services_by_status('live'); $soon = nu_services_by_status('coming_soon');
// Live services: snow removal first, then mobile mechanics (launch order)
uksort($live, function ($x, $y) { $o = ['snow-removal' => 0, 'mobile-mechanics' => 1]; return ($o[$x] ?? 9) <=> ($o[$y] ?? 9); }); ?>
    <p class="svc-label"><span class="chip chip--blue">Launching first, end of November 2026</span></p>
    <div class="svc-grid svc-grid--live">
<?php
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
$i = 0; foreach ($live as $slug => $sv):
    $svcHref = nu_book_url($slug);
    if ($addrQs !== '' && $slug === 'snow-removal') {
        $svcHref .= (strpos($svcHref, '?') === false ? '?' : '&') . 'address=' . rawurlencode($addr);
    }
    $slides = $svcSlides[$slug] ?? null;
?>
      <article class="svc svc--live" data-reveal style="--i:<?= $i++ ?>">
        <a class="svc__media<?= $slides ? ' svc-slide' : '' ?>" href="<?= nu_e($svcHref) ?>"<?= $slides ? ' data-svc-slide' : '' ?> aria-label="<?= nu_e($sv['name']) ?>">
<?php if ($slides): ?>
<?php foreach ($slides as $si => $sl): ?>
          <figure class="svc-slide__item<?= $si === 0 ? ' is-active' : '' ?>">
            <img src="<?= nu_e(nu_asset('public/assets/img/photos/' . $sl['file'])) ?>" alt="<?= nu_e($sl['alt']) ?>" loading="<?= $si === 0 ? 'eager' : 'lazy' ?>" decoding="async">
            <figcaption class="svc-slide__cap"><?= nu_e($sl['tag']) ?></figcaption>
          </figure>
<?php endforeach; ?>
          <span class="svc-slide__dots" aria-hidden="true"><?php foreach ($slides as $di => $_): ?><i<?= $di === 0 ? ' class="is-active"' : '' ?>></i><?php endforeach; ?></span>
<?php else: ?>
          <?= nu_photo($sv['photo'], $sv['alt'], ['sizes' => '(max-width: 640px) 92vw, (max-width: 1100px) 46vw, 560px']) ?>
<?php endif; ?>
        </a>
        <div class="svc__body">
          <h3><?= nu_e($slug === 'mobile-mechanics' ? 'Mobile Mechanics & Roadside Assistance' : $sv['name']) ?></h3>
          <p><?= nu_e($slug === 'snow-removal' ? 'Residential driveways, walkways, and steps cleared by vetted local pros — plus Premium seasonal & business contracts.' : $sv['blurb']) ?></p>
          <a class="btn btn-primary btn-sm btn-block" href="<?= nu_e($svcHref) ?>" aria-label="<?= nu_e($sv['name'] . ': ' . nu_get_started_label($slug)) ?>"><?= nu_e(nu_get_started_label($slug)) ?> <?= nu_icon('arrow-right') ?></a>
        </div>
      </article>
<?php endforeach; ?>
    </div>

    <p class="svc-label svc-label--soon"><?= nu_soon_chip() ?> <span>More seasonal services are on the way. Tap one to get notified.</span></p>
    <div class="svc-grid svc-grid--soon">
<?php $i = 0; foreach ($soon as $slug => $sv): ?>
      <article class="svc svc--locked" data-reveal style="--i:<?= $i++ ?>">
        <a class="svc__media" href="<?= nu_e(nu_book_url($slug)) ?>" tabindex="-1" aria-hidden="true"><?= nu_photo($sv['photo'], $sv['alt'], ['sizes' => '(max-width: 640px) 46vw, (max-width: 1100px) 30vw, 230px']) ?><span class="svc__lock"><?= nu_soon_chip() ?></span></a>
        <div class="svc__body">
          <h3><?= nu_e($sv['name']) ?></h3>
          <a class="btn btn-outline btn-sm btn-block" href="<?= nu_e(nu_book_url($slug)) ?>" aria-label="<?= nu_e($sv['name']) ?>: coming soon, get notified">Get notified <?= nu_icon('bell') ?></a>
        </div>
      </article>
<?php endforeach; ?>
    </div>
    <div class="svc-more">
      <a class="svc-wide svc-wide--post" href="<?= nu_e($postUrl) ?>" data-reveal>
        <span class="svc-wide__img"><?= nu_photo('other-jobs', '', ['sizes' => '140px', 'widths' => [400]]) ?></span>
        <span class="svc-wide__main"><span class="svc-wide__t">Other jobs</span><span class="svc-wide__s">Need something else? Post any job and get offers from local providers.</span><span class="svc-wide__cta"><?= nu_icon('plus-lg') ?> <?= nu_e(nu_get_started_label()) ?></span></span>
      </a>
      <a class="svc-wide svc-wide--pro" href="<?= nu_e(nu_url('public/provider_onboarding.php')) ?>" data-reveal>
        <span class="svc-wide__main"><span class="svc-wide__t">Offer your seasonal services</span><span class="svc-wide__s">Join vetted local pros across Canada. Set your rates, pick nearby jobs and get paid fast.</span><span class="svc-wide__cta"><?= nu_icon('arrow-right') ?> <?= nu_e(nu_get_started_label(null, 'provider')) ?></span></span>
      </a>
    </div>
  </section>

  <div class="linfo">
    <section class="card wx" aria-labelledby="wx-h" data-home-wx data-wx-city-cur="<?= nu_e($weather['city']) ?>" data-wx-api="<?= nu_e(nu_url('public/weather_api.php')) ?>" data-icon-sprite="<?= nu_e(nu_asset('public/assets/icons.svg')) ?>">
      <div class="wx__body">
        <div class="wx__top">
          <h2 id="wx-h" class="lside__h">Local weather</h2>
          <span class="wxcal-live-pill<?= !empty($weather['live']) ? ' is-live' : '' ?>" data-home-wx-pill><span class="wxcal-live-dot"></span><span data-home-wx-live><?= !empty($weather['live']) ? 'Live' : 'Forecast' ?></span></span>
        </div>
        <div class="wx__now">
          <span class="wx__icon" data-home-wx-icon><?= nu_icon($weather['now']['icon']) ?></span>
          <div>
            <div class="wx__temp"><span data-home-wx-temp><?= (int) $weather['now']['temp'] ?>°C</span> <span class="wx__text" data-home-wx-text><?= nu_e($weather['now']['text']) ?></span></div>
            <div class="wx__city"><?= nu_icon('geo-alt') ?> <span data-home-wx-city><?= nu_e($weather['city']) ?></span> · <span data-home-wx-detail><?= nu_e('Feels like ' . (int) $weather['now']['feels'] . '°C') ?></span></div>
          </div>
        </div>
      </div>
      <a class="wx__link" href="<?= nu_e(nu_url('public/calendar.php')) ?>">Open weather calendar <?= nu_icon('arrow-right') ?></a>
      <svg class="wx__art" viewBox="0 0 220 110" aria-hidden="true"><g fill="currentColor"><path d="M40 20 22 52h8L16 76h10L8 104h64L54 76h10L50 52h8Z"/><path d="M96 34 82 60h6L76 80h8L70 104h52l-14-24h8L94 60h6Z" opacity=".7"/><path d="M160 8 138 48h10l-18 30h12l-22 30h80l-22-30h12l-18-30h10Z"/><path d="M196 40 184 62h5l-10 17h7l-12 25h44l-12-25h7l-10-17h5Z" opacity=".6"/></g></svg>
    </section>

<?php if ($next && $nextSvc): ?>
    <section class="card nb" aria-labelledby="nb-h">
      <div class="nb__main">
        <div class="wx__top">
          <h2 id="nb-h" class="lside__h">Your next booking</h2>
          <?= $isClient ? nu_booking_chip($next['status']) : nu_sample_tag('Preview') ?>
        </div>
        <div class="nb__row">
          <span class="nb__icon"><?= nu_icon('calendar3') ?></span>
          <div>
            <div class="nb__title"><?= nu_e($next['service'] === 'snow-removal' ? nu_snow_schedule_label($next['date'] ?? $next['when']) : $nextSvc['name']) ?> · <?= nu_e($next['window']) ?></div>
            <div class="nb__when"><?= nu_e($next['address']) ?></div>
            <div class="nb__team"><?= nu_e($next['team']) ?></div>
          </div>
        </div>
      </div>
      <div class="nb__actions">
        <a class="btn btn-primary btn-sm" href="<?= nu_e(nu_url('public/track.php') . '?id=' . rawurlencode($next['id'])) ?>">View booking</a>
        <a class="btn btn-outline btn-sm" href="<?= nu_e(nu_url('public/chat.php') . '?thread=t1') ?>">Message contractor</a>
      </div>
    </section>
<?php endif; ?>
  </div>

  <section class="steps4" id="how" aria-label="How it works">
<?php foreach ([['pin-map', 'Post a task', 'Pin your property, choose the scope and set a target budget. Guests can see a price range first.'], ['people', 'Compare offers', 'Independent, verified contractors send price, arrival time and a note. Boost your bid to be picked up faster.'], ['shield-lock-fill', 'Funds held securely', 'Pay when you accept. Your payment is held until you approve the work.'], ['image', 'Approve with photos', 'Review before and after photos and the checklist, then release payment.']] as $n => $st): ?>
    <div class="step4" data-reveal style="--i:<?= $n ?>">
      <span class="step4__ic"><?= nu_icon($st[0]) ?></span>
      <div><div class="step4__t"><?= nu_e($st[1]) ?></div><p><?= nu_e($st[2]) ?></p></div>
    </div>
<?php endforeach; ?>
  </section>

  <section class="plans" id="plans" aria-labelledby="plans-h">
    <div class="lsec-head lsec-head--center">
      <h2 id="plans-h" class="serif">Simple access. Upgrade to Premium anytime.</h2>
      <p class="muted">Everyone who signs up automatically gets General (Basic) marketplace access. Premium adds scheduled contracts for snow, mechanics, car wash, and business properties.</p>
    </div>
    <div class="plans__grid">
<?php foreach ($plans as $key => $pl): ?>
      <article class="card plan plan--<?= nu_e($key) ?>" data-reveal>
        <div class="plan__head">
          <span class="plan__tag"><?= nu_e($pl['tag']) ?></span>
          <h3 class="serif"><?= nu_e($pl['name']) ?></h3>
          <div class="plan__price"><?= nu_e($pl['price']) ?></div>
        </div>
        <ul class="plan__list">
<?php foreach ($pl['points'] as $pt): ?>
          <li><?= nu_icon('check-lg') ?> <?= nu_e($pt) ?></li>
<?php endforeach; ?>
        </ul>
        <a class="btn <?= $key === 'premium' ? 'btn-primary' : 'btn-outline' ?> btn-block" href="<?= nu_e($key === 'premium' ? nu_url('public/plans.php') : nu_book_url('snow-removal')) ?>"><?= $key === 'premium' ? 'Explore Premium contracts' : 'Post a job · Included free' ?></a>
      </article>
<?php endforeach; ?>
    </div>
    <p class="text-center mt-4"><a class="btn btn-ghost btn-sm" href="<?= nu_e(nu_url('public/plans.php')) ?>">See Premium contracts, business options &amp; bidding windows <?= nu_icon('arrow-right') ?></a></p>
  </section>
</main>
<?php endif; ?>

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
