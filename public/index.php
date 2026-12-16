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

// Prepare 3-day Weather HUD forecast (Today + next 2 days) from live weather data
$wxDaysRaw = array_slice((array) ($weather['days'] ?? []), 0, 3);
$wxCurrent = (array) ($weather['current'] ?? []);
$hudDays = [];
for ($di = 0; $di < 3; $di++) {
    $dRow = $wxDaysRaw[$di] ?? [];
    $ts = !empty($dRow['date']) ? strtotime((string) $dRow['date']) : strtotime('+' . $di . ' day');
    $shortDate = $ts ? date('M j', $ts) : ('Day ' . ($di + 1));
    $dayTag = ($di === 0) ? 'Today' : (($di === 1) ? 'Tomorrow' : ($ts ? date('D', $ts) : 'Day 3'));
    $hi = isset($dRow['hi']) ? (int) $dRow['hi'] : (-4 + $di * 2);
    $lo = isset($dRow['lo']) ? (int) $dRow['lo'] : ($hi - 7);
    $temp = ($di === 0 && isset($wxCurrent['temp'])) ? (int) round((float) $wxCurrent['temp']) : $hi;
    $cat = ($di === 0 && !empty($wxCurrent['cat'])) ? (string) $wxCurrent['cat'] : (string) ($dRow['cat'] ?? 'partly');
    $label = ($di === 0 && !empty($wxCurrent['label'])) ? (string) $wxCurrent['label'] : (string) ($dRow['label'] ?? 'Partly Cloudy');
    $hudDays[] = [
        'dayTag'    => $dayTag,
        'shortDate' => $shortDate,
        'fullDate'  => $dayTag . ' · ' . $shortDate,
        'temp'      => $temp,
        'hi'        => $hi,
        'lo'        => $lo,
        'cat'       => $cat,
        'label'     => $label,
        'prob'      => isset($dRow['prob']) ? (int) $dRow['prob'] : 0,
        'wind'      => isset($dRow['wind']) ? (int) $dRow['wind'] : (isset($wxCurrent['wind']) ? (int) round((float) $wxCurrent['wind']) : 0),
    ];
}
$hud0 = $hudDays[0];
$hudSvgMap = [
    'sun'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4.2" fill="currentColor" fill-opacity="0.18"/><path d="M12 2.5v2.2M12 19.3v2.2M4.93 4.93l1.56 1.56M17.51 17.51l1.56 1.56M2.5 12h2.2M19.3 12h2.2M4.93 19.07l1.56-1.56M17.51 6.49l1.56-1.56"/></svg>',
    'partly' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v1.6M5.6 5.6l1.1 1.1M3 12h1.6M16.9 6.7l1.1-1.1"/><path d="M8.5 12.2a3.5 3.5 0 0 1 6.6-1.5"/><path d="M7.5 19h9.2a3.3 3.3 0 0 0 .4-6.58A4.6 4.6 0 0 0 8.3 11a3.5 3.5 0 0 0-.8 8Z" fill="currentColor" fill-opacity="0.14"/></svg>',
    'cloud'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6.8 18.5h10.4a3.8 3.8 0 0 0 .5-7.56A5.2 5.2 0 0 0 7.6 9.6a4 4 0 0 0-.8 8.9Z" fill="currentColor" fill-opacity="0.15"/></svg>',
    'rain'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6.5 15.2h10.8a3.4 3.4 0 0 0 .4-6.76A4.8 4.8 0 0 0 8.3 7.3a3.6 3.6 0 0 0-1.8 7.9Z" fill="currentColor" fill-opacity="0.14"/><path d="M8.5 18.2l-1 2.6M12.5 18.2l-1 2.6M16.5 18.2l-1 2.6"/></svg>',
    'snow'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6.5 14.8h10.8a3.4 3.4 0 0 0 .4-6.76A4.8 4.8 0 0 0 8.3 6.9a3.6 3.6 0 0 0-1.8 7.9Z" fill="currentColor" fill-opacity="0.14"/><circle cx="8.5" cy="18.4" r="1" fill="currentColor"/><circle cx="12.2" cy="19.8" r="1" fill="currentColor"/><circle cx="15.8" cy="18.4" r="1" fill="currentColor"/></svg>',
];
$hud0MetaParts = ['H ' . $hud0['hi'] . '°', 'L ' . $hud0['lo'] . '°'];
if ($hud0['prob'] > 0) $hud0MetaParts[] = $hud0['prob'] . '% precip';
elseif ($hud0['wind'] > 0) $hud0MetaParts[] = $hud0['wind'] . ' km/h';
?>
<div class="wrap nu-v4-wrap">
  <div class="nu-v4-frame">
    <section class="nu-v4-hero nu-v4-hero--scene">
      <div class="nu-hero-sky" aria-hidden="true"></div>
      <div class="nu-hero-sun" aria-hidden="true"></div>

      <!-- Distant abstract city skyline connected to the receding landscape -->
      <div class="nu-hero-skyline" aria-hidden="true">
        <picture>
          <source srcset="<?= nu_e(nu_url('public/assets/img/hero/city-skyline.webp')) ?>" type="image/webp">
          <img src="<?= nu_e(nu_url('public/assets/img/hero/city-skyline.png')) ?>" alt="" decoding="async">
        </picture>
      </div>

      <!-- Receding landscape, close-up semi-abstract right-side tree & seasonal ground -->
      <div class="nu-hero-landscape" aria-hidden="true">
        <svg class="nu-hero-landscape__svg" viewBox="0 0 1440 460" preserveAspectRatio="xMidYMax slice" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <linearGradient id="nuTreeUpFade" x1="0" y1="1" x2="0" y2="0">
              <stop offset="0%" stop-color="#ffffff" stop-opacity="0.96"/>
              <stop offset="46%" stop-color="#ffffff" stop-opacity="0.58"/>
              <stop offset="78%" stop-color="#ffffff" stop-opacity="0.24"/>
              <stop offset="100%" stop-color="#ffffff" stop-opacity="0.06"/>
            </linearGradient>
            <mask id="nuTreeFadeMask">
              <rect x="0" y="0" width="1440" height="460" fill="url(#nuTreeUpFade)"/>
            </mask>
            <linearGradient id="nuSnowGroundGrad" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#ffffff" stop-opacity="0.94"/>
              <stop offset="100%" stop-color="#E7F2FA" stop-opacity="0.98"/>
            </linearGradient>
            <g id="nuMapleLeaf">
              <path d="M0,-9 L1.6,-5.2 L3.4,-6 L2.9,-2.2 L6.1,-3.8 L5.6,-1.4 L8.5,-0.5 L5.8,1.3 L6.5,3.1 L3.1,2.5 L3.2,4.7 L0.5,3.8 L0.4,8.3 L-0.4,8.3 L-0.5,3.8 L-3.2,4.7 L-3.1,2.5 L-6.5,3.1 L-5.8,1.3 L-8.5,-0.5 L-5.6,-1.4 L-6.1,-3.8 L-2.9,-2.2 L-3.4,-6 L-1.6,-5.2 Z"/>
            </g>
          </defs>

          <!-- Distant rolling horizon connecting the city skyline to the foreground -->
          <path class="nu-hill-far" d="M0,388 Q240,362 520,378 T1060,368 Q1280,356 1440,370 L1440,460 L0,460 Z"/>
          <path class="nu-hill-mid" d="M0,412 Q340,388 680,404 T1220,384 Q1350,376 1440,386 L1440,460 L0,460 Z"/>

          <!-- Close-up semi-abstract realistic tree on the right, fading smoothly upwards -->
          <g class="nu-hero-tree" mask="url(#nuTreeFadeMask)">
            <!-- Seasonal foliage clusters behind/around branches -->
            <g class="nu-tree-canopy nu-tree-canopy--summer">
              <ellipse cx="1220" cy="148" rx="135" ry="66"/>
              <ellipse cx="1115" cy="188" rx="108" ry="54"/>
              <ellipse cx="1320" cy="186" rx="115" ry="58"/>
              <ellipse cx="1175" cy="112" rx="92" ry="46"/>
              <ellipse cx="1285" cy="122" rx="98" ry="48"/>
              <ellipse cx="1045" cy="222" rx="76" ry="38"/>
            </g>
            <g class="nu-tree-canopy nu-tree-canopy--spring">
              <ellipse cx="1222" cy="150" rx="128" ry="62" class="nu-spring-leaf"/>
              <ellipse cx="1118" cy="190" rx="102" ry="50" class="nu-spring-leaf"/>
              <ellipse cx="1318" cy="184" rx="108" ry="54" class="nu-spring-leaf"/>
              <ellipse cx="1178" cy="116" rx="86" ry="42" class="nu-spring-blossom"/>
              <ellipse cx="1282" cy="134" rx="84" ry="40" class="nu-spring-blossom"/>
              <ellipse cx="1062" cy="218" rx="68" ry="34" class="nu-spring-blossom"/>
            </g>
            <g class="nu-tree-canopy nu-tree-canopy--fall">
              <ellipse cx="1220" cy="148" rx="132" ry="64" class="nu-fall-amber"/>
              <ellipse cx="1115" cy="188" rx="104" ry="52" class="nu-fall-crimson"/>
              <ellipse cx="1322" cy="184" rx="110" ry="54" class="nu-fall-copper"/>
              <ellipse cx="1175" cy="114" rx="88" ry="44" class="nu-fall-crimson"/>
              <ellipse cx="1286" cy="124" rx="92" ry="46" class="nu-fall-amber"/>
              <ellipse cx="1050" cy="220" rx="72" ry="36" class="nu-fall-copper"/>
            </g>

            <!-- Shared organic trunk & branching structure -->
            <path class="nu-tree-trunk" d="M1238,442 C1244,412 1252,364 1254,316 C1256,280 1249,254 1236,226 C1216,196 1184,174 1140,154 L1146,147 C1188,165 1218,184 1241,210 C1246,184 1244,158 1232,126 L1241,122 C1254,154 1258,182 1256,214 C1274,192 1300,170 1338,148 L1344,156 C1308,179 1285,200 1269,226 C1267,258 1272,294 1276,330 C1280,368 1290,410 1306,442 C1282,445 1258,445 1238,442 Z"/>
            <!-- Secondary fine limbs -->
            <path class="nu-tree-branch" d="M1245,256 C1202,240 1152,232 1084,228 M1196,242 C1168,220 1144,196 1114,176 M1250,218 C1228,178 1206,140 1182,104 M1264,234 C1306,214 1344,202 1388,194 M1302,216 C1324,192 1348,172 1372,150 M1256,178 C1272,146 1286,120 1304,96" fill="none" stroke-linecap="round"/>
            <!-- Winter frost dusting on upper branch edges -->
            <path class="nu-tree-frost" d="M1245,253 C1202,237 1152,229 1084,225 M1264,231 C1306,211 1344,199 1388,191 M1250,215 C1228,175 1206,137 1182,101 M1302,213 C1324,189 1348,169 1372,147" fill="none" stroke-linecap="round"/>
          </g>

          <!-- Foreground ground plane around the tree base -->
          <path class="nu-ground-base" d="M0,432 Q360,418 760,428 T1240,410 Q1355,402 1440,410 L1440,460 L0,460 Z"/>

          <!-- WINTER: Soft white fallen snow blanket & drifts around tree base -->
          <g class="nu-ground-detail nu-ground--winter">
            <path d="M0,430 Q360,415 760,426 T1240,408 Q1355,399 1440,408 L1440,460 L0,460 Z" fill="url(#nuSnowGroundGrad)"/>
            <path d="M880,444 Q1080,416 1272,418 T1440,428 L1440,460 L880,460 Z" fill="#ffffff" fill-opacity="0.88"/>
            <ellipse cx="1268" cy="436" rx="115" ry="18" fill="#ffffff" fill-opacity="0.95"/>
            <ellipse cx="960" cy="446" rx="140" ry="14" fill="#ffffff" fill-opacity="0.72"/>
          </g>

          <!-- SUMMER: Subtle grass tufts & meadow blades along foreground ground -->
          <g class="nu-ground-detail nu-ground--summer">
            <g class="nu-grass-tufts" fill="none" stroke-linecap="round">
              <path d="M980,444 Q976,430 970,422 M984,444 Q985,428 990,419 M988,444 Q994,432 1000,425"/>
              <path d="M1070,438 Q1066,423 1060,415 M1075,438 Q1076,421 1081,412 M1079,438 Q1085,426 1091,419"/>
              <path d="M1168,432 Q1163,416 1156,408 M1173,432 Q1174,414 1180,404 M1178,432 Q1185,419 1192,412"/>
              <path d="M1222,434 Q1218,419 1212,411 M1228,434 Q1230,417 1236,409"/>
              <path d="M1324,428 Q1319,412 1313,404 M1330,428 Q1332,410 1338,401 M1335,428 Q1342,416 1348,409"/>
              <path d="M1386,434 Q1382,420 1376,413 M1392,434 Q1394,418 1400,411"/>
              <path d="M840,446 Q836,433 831,426 M845,446 Q847,432 852,424"/>
            </g>
          </g>

          <!-- SPRING: Subtle wildflowers & meadow buds close to the tree -->
          <g class="nu-ground-detail nu-ground--spring">
            <g class="nu-spring-stems" fill="none" stroke-linecap="round">
              <path d="M1040,442 Q1038,430 1035,422 M1098,436 Q1100,424 1104,417 M1164,432 Q1161,420 1157,412 M1212,436 Q1214,425 1217,418 M1318,430 Q1315,418 1311,410 M1364,432 Q1367,421 1371,414 M946,445 Q944,434 941,427"/>
            </g>
            <g class="nu-spring-flowers">
              <circle cx="1035" cy="421" r="4.2" fill="#F7B8C8"/>
              <circle cx="1035" cy="421" r="1.5" fill="#FFF7D6"/>
              <circle cx="1104" cy="416" r="3.6" fill="#FFFFFF"/>
              <circle cx="1104" cy="416" r="1.4" fill="#F6D56B"/>
              <circle cx="1157" cy="411" r="4.5" fill="#FAD2DC"/>
              <circle cx="1157" cy="411" r="1.6" fill="#FFF4C2"/>
              <circle cx="1186" cy="428" r="3.2" fill="#FDE68A"/>
              <circle cx="1217" cy="417" r="4.0" fill="#F29BB3"/>
              <circle cx="1217" cy="417" r="1.4" fill="#FFF8E1"/>
              <circle cx="1311" cy="409" r="4.4" fill="#FFFFFF"/>
              <circle cx="1311" cy="409" r="1.6" fill="#F59E8B"/>
              <circle cx="1342" cy="424" r="3.5" fill="#F7B8C8"/>
              <circle cx="1371" cy="413" r="3.8" fill="#FCE6EC"/>
              <circle cx="1371" cy="413" r="1.4" fill="#F6D56B"/>
              <circle cx="941" cy="426" r="3.4" fill="#FAD2DC"/>
              <circle cx="941" cy="426" r="1.3" fill="#FFF7D6"/>
            </g>
          </g>

          <!-- FALL: Scattered Canadian maple leaves on the ground around the tree -->
          <g class="nu-ground-detail nu-ground--fall">
            <use href="#nuMapleLeaf" transform="translate(1038,438) rotate(-28) scale(1.05)" fill="#C22E1A" fill-opacity="0.72"/>
            <use href="#nuMapleLeaf" transform="translate(1112,434) rotate(22) scale(1.2)" fill="#D96B27" fill-opacity="0.78"/>
            <use href="#nuMapleLeaf" transform="translate(1178,429) rotate(-14) scale(1.1)" fill="#B92519" fill-opacity="0.75"/>
            <use href="#nuMapleLeaf" transform="translate(1228,438) rotate(36) scale(1.25)" fill="#E38B24" fill-opacity="0.76"/>
            <use href="#nuMapleLeaf" transform="translate(1288,434) rotate(-40) scale(1.15)" fill="#C22E1A" fill-opacity="0.74"/>
            <use href="#nuMapleLeaf" transform="translate(1344,428) rotate(18) scale(1.08)" fill="#D64522" fill-opacity="0.75"/>
            <use href="#nuMapleLeaf" transform="translate(1392,436) rotate(-18) scale(0.95)" fill="#E3922B" fill-opacity="0.72"/>
            <use href="#nuMapleLeaf" transform="translate(952,443) rotate(14) scale(0.92)" fill="#C84B1D" fill-opacity="0.64"/>
          </g>
        </svg>
      </div>

      <!-- Seasonal atmospheric canvas (Snow / Petals / Birds / Canadian Maple Leaves) -->
      <canvas class="nu-hero-fx" id="nuHeroFx" aria-hidden="true"></canvas>

      <div class="nu-v4-hero__grid">
        <div>
          <div class="nu-v4-eyebrow">EVERY SEASON &middot; ONE TRUSTED HUB &middot; <span data-hero-season-label><?= nu_e($sm['label']) ?></span></div>
          <h1 class="nu-v4-title">Effortless Home<br><span data-hero-season-title><?= nu_e($sm['title2']) ?></span> On Demand</h1>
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

        <!-- Subtle Weather HUD overlay on the right (3-day forecast switcher) -->
        <aside class="nu-wx-hud" id="nuWxHud" aria-label="3-day local weather forecast" data-days="<?= nu_e(json_encode($hudDays)) ?>">
          <div class="nu-wx-hud__top">
            <span class="nu-wx-hud__loc"><?= nu_lucide('map-pin', 13) ?> <?= nu_e($weather['city'] ?? 'Edmonton, AB') ?></span>
            <span class="nu-wx-hud__date" data-wx-date><?= nu_e($hud0['fullDate']) ?></span>
          </div>
          <div class="nu-wx-hud__main">
            <div class="nu-wx-hud__icon" data-wx-icon aria-hidden="true"><?= $hudSvgMap[$hud0['cat']] ?? $hudSvgMap['partly'] ?></div>
            <div class="nu-wx-hud__temp nu-tabnums" data-wx-temp><?= (int) $hud0['temp'] ?>&deg;</div>
            <div class="nu-wx-hud__info">
              <div class="nu-wx-hud__cond" data-wx-cond><?= nu_e($hud0['label']) ?></div>
              <div class="nu-wx-hud__meta nu-tabnums" data-wx-meta><?= nu_e(implode(' · ', $hud0MetaParts)) ?></div>
            </div>
          </div>
          <div class="nu-wx-hud__slider" role="tablist" aria-label="Select forecast day">
            <span class="nu-wx-hud__thumb" data-wx-thumb aria-hidden="true"></span>
<?php foreach ($hudDays as $di => $hd): ?>
            <button type="button" class="nu-wx-hud__day<?= $di === 0 ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $di === 0 ? 'true' : 'false' ?>" data-wx-day="<?= $di ?>">
              <span class="nu-wx-hud__day-name"><?= nu_e($hd['dayTag']) ?></span>
              <span class="nu-wx-hud__day-date"><?= nu_e($hd['shortDate']) ?></span>
            </button>
<?php endforeach; ?>
          </div>
        </aside>
      </div>
    </section>
    <script src="<?= nu_e(nu_asset('public/assets/hero-seasons.js')) ?>" defer></script>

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
