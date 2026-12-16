<?php
// Launch gate: public domain shows only the Coming Soon page until launch (includes/gate.php).
require_once __DIR__ . '/gate.php';
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// includes/header.php — Nuahn Seasonal Hub app shell (opening half).
// Presentation only: renders <head>, the desktop top nav / mobile app bar and flash toasts.
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}
require_once __DIR__ . '/ui.php';

$nuPage   = nu_page_config();
$nuRole   = nu_role();
$nuUser   = $_SESSION['user_name'] ?? null;
$nuLogged = isset($_SESSION['user_id']);
if ($nuLogged) { nu_mark_returning_visitor(5); }
$nuNav    = nu_nav_items();
$nuCookieTheme = $_COOKIE['nuahn_theme'] ?? null;
$nuThemeRaw = $_SESSION['theme'] ?? $nuCookieTheme;
$nuTheme  = ($nuThemeRaw === 'dark') ? 'dark' : 'light';
require_once __DIR__ . '/weather.php';
$nuWxSeason = nu_wx_detect_season();
$nuAutoSeason = $nuWxSeason['season'];
$nuSeasons = [
    'winter' => ['Winter', '#0F5E8C', 'Snow clearing & winter care'],
    'spring' => ['Spring', '#157A54', 'Fresh spring yard & vehicle care'],
    'summer' => ['Summer', '#C47A0A', 'Lawn mowing, car wash & summer care'],
    'fall'   => ['Fall',   '#B44B1E', 'Leaf cleanup & winter prep'],
];
$nuCookieMode = $_COOKIE['nuahn_season_mode'] ?? '';
$nuCookieSeason = $_COOKIE['nuahn_season'] ?? '';
$nuSeason = ($nuCookieMode === 'manual' && isset($nuSeasons[$nuCookieSeason]))
    ? $nuCookieSeason
    : $nuAutoSeason;
$nuUnread = nu_unread_count();
$nuIsTab  = false;
foreach ($nuNav as $item) { if ($item[0] === $nuPage['tab']) { $nuIsTab = true; } }

$nuAuthRels = [
    'admin/index.php',
    'public/login.php', 'public/register.php', 'public/provider_onboarding.php',
    'public/forgot_password.php', 'public/reset_password.php', 'public/verify_email.php',
    'public/auth.php',
    'public/register_client.php', 'public/register_provider.php',
    'public/register_admin.php', 'public/register_manager.php', 'public/register_superadmin.php',
    'public/login_client.php', 'public/login_provider.php',
    'public/login_admin.php', 'public/login_manager.php', 'public/login_superadmin.php',
];
$bodyClass = [
    'page-' . $nuPage['slug'],
    'role-' . ($nuRole ?: 'guest'),
    $nuPage['lean'] ? 'ui-lean' : 'ui-legacy',
    'has-tabbar',
    $nuLogged ? 'is-app' : 'is-guest',
    $nuIsTab ? 'is-tabpage' : '',
    ($nuPage['sub'] || !$nuIsTab) ? 'is-subpage' : '',
    $nuPage['landing'] ? 'page-landing' : '',
    (!empty($GLOBALS['nuFramedHero']) || $nuPage['slug'] === 'service') ? 'has-framed-hero' : '',
    in_array($nuPage['rel'], $nuAuthRels, true) ? 'is-auth-screen' : '',
    $nuPage['console'] ? 'is-console' : '',
];
?><!DOCTYPE html>
<html lang="en" data-theme="<?= $nuTheme ?>" data-bs-theme="<?= $nuTheme ?>" data-season="<?= $nuSeason ?>" data-weather-season="<?= $nuAutoSeason ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php
  $nuMetaDesc = (string) ($nuPage['description'] ?? 'Every season. One trusted hub. Connect with vetted local independent pros for snow removal, mobile mechanics, and year-round Canadian home care.');
  $nuCanonical = function_exists('nu_app_url') ? nu_app_url((string) ($nuPage['rel'] ?? 'public/index.php')) : '';
  $nuPublicIndexable = in_array($nuPage['rel'] ?? '', ['public/index.php', 'public/service.php', 'public/plans.php', 'public/mechanics.php', 'public/calendar.php', 'public/provider_directory.php', 'public/status.php'], true);
?>
  <title><?= nu_e($nuPage['title']) ?> · Nuahn Seasonal Hub</title>
  <meta name="description" content="<?= nu_e($nuMetaDesc) ?>">
<?php if (!$nuPublicIndexable): ?>
  <meta name="robots" content="noindex, nofollow">
<?php elseif ($nuCanonical !== ''): ?>
  <link rel="canonical" href="<?= nu_e($nuCanonical) ?>">
<?php endif; ?>
  <meta property="og:site_name" content="Nuahn Seasonal Hub">
  <meta property="og:type" content="website">
  <meta property="og:title" content="<?= nu_e($nuPage['title']) ?> · Nuahn Seasonal Hub">
  <meta property="og:description" content="<?= nu_e($nuMetaDesc) ?>">
<?php if ($nuCanonical !== ''): ?>
  <meta property="og:url" content="<?= nu_e($nuCanonical) ?>">
<?php endif; ?>
  <meta name="twitter:card" content="summary_large_image">
  <meta name="theme-color" content="#0F5E8C">
  <meta name="color-scheme" content="light dark">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="Nuahn">
  <link rel="manifest" href="<?= nu_asset('public/assets/manifest.webmanifest') ?>">
  <link rel="icon" href="<?= nu_asset('public/assets/img/favicon.ico') ?>" sizes="any">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= nu_asset('public/assets/img/favicon-48.png') ?>">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= nu_asset('public/assets/img/favicon-32.png') ?>">
  <link rel="icon" type="image/png" sizes="16x16" href="<?= nu_asset('public/assets/img/favicon-16.png') ?>">
  <link rel="apple-touch-icon" href="<?= nu_asset('public/assets/img/icon-180.png') ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700;800&display=swap">
<?php if (!empty($GLOBALS['nuPreload'])): echo '  ' . $GLOBALS['nuPreload'] . "\n"; endif; ?>
  <script>
    (function (d) {
      var e = d.documentElement; e.classList.add('js');
      try {
        var t = localStorage.getItem('nuahn-theme');
        if (t === 'dark' || t === 'light') { e.setAttribute('data-theme', t); e.setAttribute('data-bs-theme', t); }
        var sm = localStorage.getItem('nuahn-season-mode');
        var s = localStorage.getItem('nuahn-season');
        if ((sm === 'manual' || (!sm && s)) && (s === 'winter' || s === 'spring' || s === 'summer' || s === 'fall')) { e.setAttribute('data-season', s); }
        if (localStorage.getItem('nuahn-ws-collapsed') === '1') { e.setAttribute('data-ws-collapsed', '1'); }
      } catch (_) {}
    })(document);
    window.NUAHN_MAP_CFG = <?= json_encode(nu_map_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>;
  </script>
  <link rel="stylesheet" href="<?= nu_asset('public/assets/app.css') ?>">
<?php if ($nuPage['map'] && $nuPage['map'] !== 'lazy'): ?>
  <link rel="stylesheet" href="<?= nu_asset('public/assets/vendor/leaflet/leaflet.css') ?>">
<?php if ($nuPage['cluster']): ?>
  <link rel="stylesheet" href="<?= nu_asset('public/assets/vendor/leaflet/MarkerCluster.css') ?>">
  <link rel="stylesheet" href="<?= nu_asset('public/assets/vendor/leaflet/MarkerCluster.Default.css') ?>">
<?php endif; ?>
<?php $nuDefer = $nuPage['map'] === 'defer' ? ' defer' : ''; ?>
  <script src="<?= nu_asset('public/assets/vendor/leaflet/leaflet.js') ?>"<?= $nuDefer ?>></script>
<?php if ($nuPage['cluster']): ?>
  <script src="<?= nu_asset('public/assets/vendor/leaflet/leaflet.markercluster.js') ?>"<?= $nuDefer ?>></script>
<?php endif; ?>
  <script src="<?= nu_asset('assets/js/map.js') ?>"<?= $nuDefer ?>></script>
<?php endif; ?>
<?php if ($nuPage['chart']): ?>
  <script src="<?= nu_asset('public/assets/vendor/chart.umd.js') ?>" defer></script>
<?php endif; ?>
  <script src="<?= nu_asset('public/assets/app.js') ?>" defer></script>
  <script src="<?= nu_asset('public/assets/hero-seasons.js') ?>" defer></script>
<?php if (function_exists('nu_recaptcha_enabled') && nu_recaptcha_enabled()): ?>
  <meta name="recaptcha-site-key" content="<?= nu_e(nu_recaptcha_site_key()) ?>">
  <script src="https://www.google.com/recaptcha/api.js?render=<?= rawurlencode(nu_recaptcha_site_key()) ?>" async defer></script>
<?php endif; ?>
  <script type="speculationrules">
  {"prefetch":[{"where":{"and":[{"href_matches":"<?= nu_base() ?>/*"},{"not":{"href_matches":"*logout*"}},{"not":{"href_matches":"<?= nu_base() ?>/actions/*"}},{"not":{"selector_matches":"[data-no-prefetch]"}}]},"eagerness":"moderate"}]}
  </script>
</head>
<body class="<?= nu_e(trim(implode(' ', array_filter($bodyClass)))) ?>"<?= $nuLogged ? ' data-theme-endpoint="' . nu_e(nu_url('actions/update_theme.php')) . '" data-csrf="' . nu_e(nu_csrf_token()) . '"' : '' ?><?php if ($nuPage['map'] === 'lazy'): ?> data-map-assets="<?= nu_e(json_encode(['css' => nu_asset('public/assets/vendor/leaflet/leaflet.css'), 'js' => nu_asset('public/assets/vendor/leaflet/leaflet.js'), 'helper' => nu_asset('assets/js/map.js')], JSON_UNESCAPED_SLASHES)) ?>"<?php endif; ?>>
<a class="skip-link" href="#main">Skip to content</a>

<header class="topnav" id="topnav">
  <div class="wrap topnav__inner">
    <a class="icon-btn appbar-back" href="<?= nu_e(nu_home_url()) ?>" data-back aria-label="Back"><?= nu_icon('chevron-left') ?></a>
    <a class="brand" href="<?= nu_e($nuLogged ? nu_home_url() : nu_url('public/index.php')) ?>"><?= nu_logo(36) ?></a>
    <span class="appbar-title"><?= nu_e($nuPage['title']) ?></span>

    <nav class="navlinks" aria-label="Main">
<?php if ($nuRole === 'client' || !$nuLogged): ?>
      <a class="navlink" href="<?= nu_e($nuLogged ? nu_home_url() : nu_url('public/index.php')) ?>"<?= ($nuPage['rel'] === 'public/index.php' || $nuPage['rel'] === 'public/client_home.php') ? ' aria-current="page"' : '' ?>>Home</a>
      <button type="button" class="navlink navlink--menu" popovertarget="services-menu"<?= ($nuPage['tab'] === 'book' && $nuPage['rel'] !== 'public/index.php') ? ' aria-current="page"' : '' ?>>Services <?= nu_icon('chevron-down') ?></button>
      <a class="navlink" href="<?= nu_e(nu_url('public/calendar.php')) ?>"<?= $nuPage['tab'] === 'calendar' ? ' aria-current="page"' : '' ?>>Calendar</a>
      <a class="navlink" href="<?= nu_e(nu_url('public/provider_directory.php')) ?>"<?= $nuPage['rel'] === 'public/provider_directory.php' ? ' aria-current="page"' : '' ?>>Providers</a>
<?php if ($nuLogged): ?>
      <a class="navlink" href="<?= nu_e(nu_url('public/bookings.php')) ?>"<?= $nuPage['tab'] === 'bookings' ? ' aria-current="page"' : '' ?>>Bookings</a>
<?php else: ?>
      <a class="navlink" href="<?= nu_e(nu_url('public/plans.php')) ?>"<?= $nuPage['rel'] === 'public/plans.php' ? ' aria-current="page"' : '' ?>>Plans</a>
<?php endif; ?>
<?php else: foreach ($nuNav as $item):
        if ($item[0] === 'profile') continue; ?>
      <a class="navlink" href="<?= nu_e($item[2]) ?>"<?= $item[0] === $nuPage['tab'] ? ' aria-current="page"' : '' ?>><?= nu_e($item[1]) ?><?= ($item[0] === 'messages' && $nuUnread) ? '<span class="dot" aria-label="' . (int) $nuUnread . ' unread"></span>' : '' ?></a>
<?php endforeach; ?>
<?php if ($nuRole === 'provider'): ?>
      <a class="navlink" href="<?= nu_e(nu_url('public/discover_Jobs.php')) ?>"<?= $nuPage['rel'] === 'public/discover_Jobs.php' ? ' aria-current="page"' : '' ?>>Map</a>
<?php endif; endif; ?>
    </nav>

    <div class="topnav__actions">
<?php if ($nuLogged): ?>
      <a class="icon-btn" href="<?= nu_e(nu_url('public/inbox.php')) ?>" aria-label="Inbox" title="Inbox"><?= nu_lucide('message-circle', 17) ?></a>
      <?php include __DIR__ . '/notifications_dropdown.php'; ?>
<?php endif; ?>
      <button type="button" class="icon-btn" data-theme-toggle aria-label="Toggle dark mode">
        <span class="theme-ic-light"><?= nu_lucide('moon', 17) ?></span><span class="theme-ic-dark"><?= nu_lucide('sun', 17) ?></span>
      </button>
<?php if ($nuLogged): ?>
      <button type="button" class="account-btn" popovertarget="user-menu" aria-haspopup="menu"><span class="avatar"><?= nu_e(nu_initials($nuUser ?: 'U')) ?></span><span class="account-btn__label">Account</span></button>
<?php else: $nuReturning = nu_is_returning_visitor(); ?>
<?php if (!$nuReturning): ?>
      <a class="navlink nav-cta-desktop" href="<?= nu_e(nu_url('public/login.php')) ?>">Sign in</a>
<?php endif; ?>
      <a class="nu-cta-pill nav-cta-desktop" href="<?= nu_e(nu_url($nuReturning ? 'public/login.php' : 'public/register.php')) ?>">
        <span><?= $nuReturning ? 'Sign in' : 'Book a Pro' ?></span>
        <span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 13) ?></span>
      </a>
<?php endif; ?>
    </div>
  </div>
</header>
<div id="season-menu" class="sheet sheet--season" popover>
  <button type="button" class="menu-item" data-season-pick="auto" data-auto-season="<?= nu_e($nuAutoSeason) ?>">
    <span class="season-dot season-dot--lg" data-auto-season-dot style="background:<?= nu_e($nuSeasons[$nuAutoSeason][1]) ?>"></span>
    <span>Auto</span>
  </button>
  <div class="menu-sep"></div>
<?php foreach ($nuSeasons as $nuSk => $nuSvSeason): ?>
  <button type="button" class="menu-item" data-season-pick="<?= nu_e($nuSk) ?>" data-season-color="<?= nu_e($nuSvSeason[1]) ?>" data-season-name="<?= nu_e($nuSvSeason[0]) ?>">
    <span class="season-dot season-dot--lg" style="background:<?= nu_e($nuSvSeason[1]) ?>"></span>
    <span><?= nu_e($nuSvSeason[0]) ?></span>
  </button>
<?php endforeach; ?>
</div>
<?php if ($nuRole === 'client' || !$nuLogged): ?>
<div id="services-menu" class="sheet sheet--services" popover>
  <div class="sheet__label">Launching first, end of November</div>
<?php foreach (nu_services_by_status('live') as $nuSvSlug => $nuSv): ?>
  <a class="menu-item" href="<?= nu_e(nu_book_url($nuSvSlug)) ?>"><?= nu_icon($nuSv['icon']) ?> <span><?= nu_e($nuSv['name']) ?><small><?= nu_e($nuSv['blurb']) ?></small></span></a>
<?php endforeach; ?>
  <div class="sheet__label">Coming soon</div>
<?php foreach (nu_services_by_status('coming_soon') as $nuSvSlug => $nuSv): ?>
  <a class="menu-item is-soon" href="<?= nu_e(nu_book_url($nuSvSlug)) ?>"><?= nu_icon($nuSv['icon']) ?> <span><?= nu_e($nuSv['name']) ?><small>Not bookable yet. Get notified when it launches.</small></span><?= nu_soon_chip() ?></a>
<?php endforeach; ?>
  <div class="menu-sep"></div>
  <a class="menu-item" href="<?= nu_e(nu_url('public/mechanics.php')) ?>"><?= nu_icon('tools') ?> <span>Roadside help &amp; repairs<small>Mobile mechanic service menu</small></span></a>
  <a class="menu-item" href="<?= nu_e(nu_url('public/plans.php')) ?>"><?= nu_icon('arrow-repeat') ?> <span>Premium plans &amp; contracts<small>Scheduled snow, business properties, monthly mechanic &amp; car wash</small></span></a>
  <a class="menu-item" href="<?= nu_e($nuLogged ? nu_url('public/jobs.php#post') : nu_url('public/register_client.php')) ?>"><?= nu_icon('plus-circle-fill') ?> <span>Other jobs<small>Post any job and get offers from local providers</small></span></a>
</div>
<?php endif; ?>

<?php
// Session flash messages (set via addFlash()/flashSuccess()/flashError()) shown as toasts.
$nuFlashes = [];
foreach (['flash_alert', 'flash_toast'] as $nuK) {
    if (!empty($_SESSION[$nuK]) && is_array($_SESSION[$nuK])) {
        foreach ($_SESSION[$nuK] as $nuTy => $nuMs) {
            foreach ((array) $nuMs as $nuM) { $nuFlashes[] = [$nuTy, $nuM]; }
        }
        unset($_SESSION[$nuK]);
    }
}
if ($nuFlashes): ?>
<div class="toasts" role="status" aria-live="polite">
<?php foreach ($nuFlashes as $nuF):
    $nuFt = in_array($nuF[0], ['success', 'danger', 'warning', 'info'], true) ? $nuF[0] : 'info';
    $nuFi = ['success' => 'check-circle-fill', 'danger' => 'x-circle', 'warning' => 'bell', 'info' => 'bell'][$nuFt]; ?>
  <div class="toast toast--<?= $nuFt ?>"><?= nu_icon($nuFi) ?><span><?= nu_e($nuF[1]) ?></span></div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<main class="app-main" id="main">
