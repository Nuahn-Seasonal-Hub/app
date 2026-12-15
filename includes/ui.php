<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// includes/ui.php — view helpers for the Nuahn UI shell (presentation only).
// Safe to include more than once.

if (!function_exists('nu_base')) {

/** URL prefix of the app root relative to the web document root ('' on Fly). */
function nu_base() {
    static $base = null;
    if ($base !== null) return $base;
    $app = realpath(__DIR__ . '/..');
    $doc = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $base = '';
    if ($app && $doc && strpos($app, $doc) === 0) {
        $base = str_replace('\\', '/', substr($app, strlen($doc)));
    }
    return $base = rtrim($base, '/');
}

/** Absolute URL for a path relative to the app root, e.g. nu_url('public/jobs.php'). */
function nu_url($path = '') {
    return nu_base() . '/' . ltrim($path, '/');
}

/** Cache-busted asset URL (content hash), safe to cache for a year. */
function nu_asset($path) {
    static $cache = [];
    if (!isset($cache[$path])) {
        $file = __DIR__ . '/../' . ltrim($path, '/');
        $v = is_file($file) ? substr(md5_file($file), 0, 8) : '0';
        $cache[$path] = nu_url($path) . '?v=' . $v;
    }
    return $cache[$path];
}

function nu_e($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Inline SVG icon from the shared sprite (Bootstrap Icons, MIT). */
function nu_icon($name, $class = '') {
    $safeName = preg_replace('/[^a-z0-9\-]/i', '', (string) $name);
    $safeClass = htmlspecialchars(trim((string) $class), ENT_QUOTES, 'UTF-8');
    return '<svg class="ic' . ($safeClass !== '' ? ' ' . $safeClass : '') . '" aria-hidden="true" focusable="false"><use href="' . nu_asset('public/assets/icons.svg') . '#' . $safeName . '"></use></svg>';
}

/** Crisp self-contained Lucide stroke SVG icon (zero CDN dependency, inherits currentColor). */
function nu_lucide($name, $size = 16, $class = '') {
    static $paths = [
        'calendar'           => '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/>',
        'message-circle'     => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
        'bell'               => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'map-pin'            => '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
        'star'               => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
        'badge-check'        => '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="m9 12 2 2 4-4"/>',
        'clock'              => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'search'             => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'sliders'            => '<line x1="21" x2="14" y1="4" y2="4"/><line x1="10" x2="3" y1="4" y2="4"/><line x1="21" x2="12" y1="12" y2="12"/><line x1="8" x2="3" y1="12" y2="12"/><line x1="21" x2="16" y1="20" y2="20"/><line x1="12" x2="3" y1="20" y2="20"/><line x1="14" x2="14" y1="2" y2="6"/><line x1="8" x2="8" y1="10" y2="14"/><line x1="16" x2="16" y1="18" y2="22"/>',
        'trending-up'        => '<polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>',
        'bar-chart-3'        => '<path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
        'cloud-sun'          => '<path d="M12 2v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="M20 12h2"/><path d="m19.07 4.93-1.41 1.41"/><path d="M15.947 12.65a4 4 0 0 0-5.925-4.128"/><path d="M13 22H7a5 5 0 1 1 4.9-6H13a3 3 0 0 1 0 6Z"/>',
        'cloud-rain'         => '<path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"/><path d="M16 14v6"/><path d="M8 14v6"/><path d="M12 16v6"/>',
        'users'              => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'arrow-right'        => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'send'               => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'trash-2'            => '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/>',
        'download'           => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/>',
        'sun'                => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'moon'               => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'inbox'              => '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'check'              => '<path d="M20 6 9 17l-5-5"/>',
        'briefcase'          => '<path d="M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/><rect width="20" height="14" x="2" y="6" rx="2"/>',
        'alert-triangle'     => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'refresh-cw'         => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        'chevron-down'       => '<path d="m6 9 6 6 6-6"/>',
        'chevron-left'       => '<path d="m15 18-6-6 6-6"/>',
        'lock'               => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'mail'               => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'smartphone'         => '<rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/>',
        'eye'                => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'shield-check'       => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'user'               => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'user-check'         => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><polyline points="16 11 18 13 22 9"/>',
        'plus'               => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'arrow-up-right'     => '<path d="M7 17 17 7"/><path d="M7 7h10v10"/>',
        'home'               => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'wrench'             => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'credit-card'        => '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>',
        'map'                => '<polygon points="3 6 9 3 15 6 21 3 21 18 15 21 9 18 3 21"/><line x1="9" x2="9" y1="3" y2="18"/><line x1="15" x2="15" y1="6" y2="21"/>',
        'snowflake'          => '<line x1="2" x2="22" y1="12" y2="12"/><line x1="12" x2="12" y1="2" y2="22"/><path d="m20 16-4-4 4-4"/><path d="m4 8 4 4-4 4"/><path d="m16 4-4 4-4-4"/><path d="m8 20 4-4 4 4"/>',
        'activity'           => '<path d="M22 12h-2.48a2 2 0 0 0-1.93 1.46l-2.35 8.36a.25.25 0 0 1-.48 0L9.24 2.18a.25.25 0 0 0-.48 0l-2.35 8.36A2 2 0 0 1 4.49 12H2"/>',
        'file-text'          => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'award'              => '<path d="m15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526"/><circle cx="12" cy="8" r="6"/>',
        'sparkles'           => '<path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/>',
        'layers'             => '<path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/>',
        'settings'           => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'check-circle'       => '<path d="M21.801 10A10 10 0 1 1 17 3.335"/><path d="m9 11 3 3L22 4"/>',
        'wallet'             => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'navigation'         => '<polygon points="3 11 22 2 13 21 11 13 3 11"/>',
    ];
    $d = $paths[$name] ?? $paths['check'];
    $s = (int) $size;
    $cls = trim('nu-lucide ' . $class);
    return '<svg class="' . nu_e($cls) . '" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $d . '</svg>';
}

function nu_role() {
    return $_SESSION['role'] ?? null;
}

function nu_is_staff() {
    return in_array(nu_role(), ['manager', 'admin', 'superadmin'], true);
}

function nu_initials($name) {
    $parts = preg_split('/\s+/', trim((string) $name));
    $i = '';
    $mb = function_exists('mb_substr');
    foreach ($parts as $p) {
        if ($p !== '') $i .= $mb ? mb_strtoupper(mb_substr($p, 0, 1)) : strtoupper(substr($p, 0, 1));
        if (strlen($i) >= 2) break;
    }
    return $i !== '' ? $i : 'N';
}

function nu_money($amount) {
    return '$' . number_format((float) $amount, 2);
}

function nu_date($d, $fmt = 'M j, Y') {
    $t = $d ? strtotime($d) : false;
    return $t ? date($fmt, $t) : '';
}

function nu_ago($d) {
    $t = $d ? strtotime($d) : false;
    if (!$t) return '';
    $s = time() - $t;
    if ($s < 60) return 'just now';
    if ($s < 3600) return floor($s / 60) . 'm ago';
    if ($s < 86400) return floor($s / 3600) . 'h ago';
    if ($s < 86400 * 30) return floor($s / 86400) . 'd ago';
    return date('M j, Y', $t);
}

/** Status chip for jobs/applications. Empty status is shown as "pending". */
function nu_status_chip($status) {
    $s = strtolower(trim((string) $status));
    if ($s === '') $s = 'pending';
    $map = [
        'posted' => 'success', 'open' => 'success', 'approved' => 'success', 'accepted' => 'success', 'active' => 'success',
        'pending' => 'warning', 'filled' => 'blue',
        'closed' => '', 'rejected' => 'danger', 'suspended' => 'danger', 'cancelled' => 'danger',
    ];
    $tone = $map[$s] ?? 'blue';
    return '<span class="chip' . ($tone ? ' chip--' . $tone : '') . '">' . nu_e($s) . '</span>';
}

/** Home URL for the current role. */
function nu_home_url() {
    switch (nu_role()) {
        case 'client':   return nu_url('public/client_home.php');
        case 'provider': return nu_url('public/provider_home.php');
        case 'manager': case 'admin': case 'superadmin': return nu_url('public/dashboard.php');
        default: return nu_url('public/index.php');
    }
}

/** Short address line for a job row. */
function nu_place($job) {
    if (!empty($job['location_address'])) {
        $parts = array_map('trim', explode(',', $job['location_address']));
        return implode(', ', array_slice($parts, 0, 2));
    }
    if (isset($job['location_lat'], $job['location_lng']) && $job['location_lat'] !== null && $job['location_lat'] !== '') {
        return number_format((float) $job['location_lat'], 3) . ', ' . number_format((float) $job['location_lng'], 3);
    }
    return 'Location on map';
}

/**
 * Per-page shell config. Keys: title, tab, lean (no Bootstrap), map (false|'defer'|'sync'),
 * cluster, chart, sub (secondary page => back button on mobile).
 */
function nu_page_config() {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? '');
    $root = str_replace('\\', '/', realpath(__DIR__ . '/..'));
    $rel = ltrim(substr($script, strlen($root)), '/');

    $pages = [
        'index.php'                    => ['title' => 'Every season. Trusted local pros. One hub.', 'tab' => 'home', 'lean' => true, 'landing' => true],
        'admin/index.php'              => ['title' => 'Admin Portal', 'tab' => 'login', 'lean' => true, 'minimal_footer' => true],
        'public/index.php'             => ['title' => 'Every season. Trusted local pros. One hub.', 'tab' => 'home', 'lean' => true, 'landing' => true],
        'public/auth.php'              => ['title' => 'Welcome', 'tab' => 'login', 'lean' => true, 'minimal_footer' => true],
        'public/login.php'             => ['title' => 'Sign in', 'tab' => 'login', 'lean' => true, 'minimal_footer' => true],
        'public/forgot_password.php'   => ['title' => 'Forgot password', 'tab' => 'login', 'lean' => true, 'sub' => true, 'minimal_footer' => true],
        'public/reset_password.php'    => ['title' => 'Reset password', 'tab' => 'login', 'lean' => true, 'sub' => true, 'minimal_footer' => true],
        'public/login_client.php'      => ['title' => 'Client sign in', 'tab' => 'login', 'lean' => true, 'sub' => true, 'minimal_footer' => true],
        'public/login_provider.php'    => ['title' => 'Provider sign in', 'tab' => 'login', 'lean' => true, 'sub' => true, 'minimal_footer' => true],
        'public/login_admin.php'       => ['title' => 'Team sign in', 'tab' => 'login', 'lean' => true, 'sub' => true, 'minimal_footer' => true],
        'public/login_manager.php'     => ['title' => 'Manager sign in', 'tab' => 'login', 'lean' => true, 'sub' => true, 'minimal_footer' => true],
        'public/login_superadmin.php'  => ['title' => 'Superadmin sign in', 'tab' => 'login', 'lean' => true, 'sub' => true, 'minimal_footer' => true],
        'public/register.php'          => ['title' => 'Create account', 'tab' => 'join', 'lean' => true, 'minimal_footer' => true],
        'public/register_client.php'   => ['title' => 'Join as a client', 'tab' => 'join', 'lean' => true, 'sub' => true, 'minimal_footer' => true],
        'public/register_provider.php' => ['title' => 'Join as a provider', 'tab' => 'join', 'lean' => true, 'sub' => true, 'minimal_footer' => true],
        'public/provider_onboarding.php' => ['title' => 'Become a provider', 'tab' => 'join', 'lean' => true, 'minimal_footer' => true],
        'public/verify_email.php'      => ['title' => 'Verify email', 'tab' => 'login', 'lean' => true, 'sub' => true, 'minimal_footer' => true],
        'public/register_admin.php'    => ['title' => 'Add an admin', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/register_manager.php'  => ['title' => 'Add a manager', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/register_superadmin.php' => ['title' => 'Add a superadmin', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/jobs.php'              => ['title' => 'Seasonal jobs', 'tab' => 'jobs', 'lean' => true, 'map' => 'lazy'],
        'public/discover_Jobs.php'     => ['title' => 'Jobs map', 'tab' => 'map', 'lean' => true, 'map' => 'defer', 'cluster' => true, 'sub' => true],
        'public/provider_home.php'     => ['title' => 'Jobs hub', 'tab' => 'today', 'lean' => true],
        'public/client_home.php'       => ['title' => 'Home', 'tab' => 'home', 'lean' => true],
        'public/my_jobs.php'           => ['title' => 'My jobs', 'tab' => 'myjobs', 'lean' => true, 'map' => 'lazy'],
        'public/applications.php'      => ['title' => 'My applications', 'tab' => 'applied', 'lean' => true],
        'public/client_applications.php' => ['title' => 'Applicants', 'tab' => 'applicants', 'lean' => true],
        'public/saved_jobs.php'        => ['title' => 'Saved jobs', 'tab' => 'saved', 'lean' => true, 'map' => 'lazy'],
        'public/my_activity.php'       => ['title' => 'My activity', 'tab' => 'applied', 'lean' => true, 'map' => 'lazy', 'sub' => true],
        'public/manage_applications.php' => ['title' => 'Applications', 'tab' => 'apps', 'lean' => true],
        'public/dashboard.php'         => ['title' => 'Dashboard', 'tab' => 'dash', 'lean' => true, 'chart' => true],
        'public/profile.php'           => ['title' => 'Profile', 'tab' => 'profile', 'lean' => true],
        'public/book.php'              => ['title' => 'Book a service', 'tab' => 'book', 'lean' => true, 'sub' => true],
        'public/track.php'             => ['title' => 'Track your service', 'tab' => 'bookings', 'lean' => true, 'sub' => true, 'map' => 'defer'],
        'public/bookings.php'          => ['title' => 'My bookings', 'tab' => 'bookings', 'lean' => true],
        'public/messages.php'          => ['title' => 'Messages', 'tab' => 'messages', 'lean' => true],
        'public/chat.php'              => ['title' => 'Chat', 'tab' => 'inbox', 'lean' => true, 'sub' => true],
        'public/calendar.php'          => ['title' => 'Calendar', 'tab' => 'calendar', 'lean' => true],
        'public/provider_route.php'    => ['title' => 'Today’s route', 'tab' => 'route', 'lean' => true],
        'public/service.php'           => ['title' => 'Book a service', 'tab' => 'book', 'lean' => true, 'sub' => true, 'map' => 'defer'],
        'public/plans.php'             => ['title' => 'Basic or Premium', 'tab' => 'book', 'lean' => true, 'sub' => true],
        'public/premium_snow.php'      => ['title' => 'Premium snow contract', 'tab' => 'book', 'lean' => true, 'sub' => true, 'map' => 'defer'],
        'public/care_plans.php'        => ['title' => 'Your care plans', 'tab' => 'bookings', 'lean' => true, 'sub' => true],
        'public/change_appointment.php' => ['title' => 'Change appointment', 'tab' => 'bookings', 'lean' => true, 'sub' => true],
        'public/snow_event.php'        => ['title' => 'Snow event', 'tab' => 'bookings', 'lean' => true, 'sub' => true, 'map' => 'defer'],
        'public/activity.php'          => ['title' => 'Activity', 'tab' => 'activity', 'lean' => true],
        'public/mechanics.php'         => ['title' => 'Mobile Mechanics', 'tab' => 'book', 'lean' => true, 'sub' => true],
        'public/mechanic_request.php'  => ['title' => 'Mechanic request', 'tab' => 'book', 'lean' => true, 'sub' => true, 'map' => 'defer'],
        'public/post_task.php'         => ['title' => 'Post a task', 'tab' => 'book', 'lean' => true, 'sub' => true, 'map' => 'defer'],
        'public/offers.php'            => ['title' => 'Review offers', 'tab' => 'bookings', 'lean' => true, 'sub' => true],
        'public/contractor.php'        => ['title' => 'Contractor profile', 'tab' => '', 'lean' => true, 'sub' => true],
        'public/approve.php'           => ['title' => 'Review and approve', 'tab' => 'bookings', 'lean' => true, 'sub' => true],
        'public/open_jobs.php'         => ['title' => 'Open jobs near you', 'tab' => 'jobs', 'lean' => true],
        'public/quote.php'             => ['title' => 'Review quote', 'tab' => 'bookings', 'lean' => true, 'sub' => true],
        'public/provider_dashboard.php' => ['title' => 'Today', 'tab' => 'today', 'lean' => true],
        'public/operations.php'        => ['title' => 'Operations', 'tab' => 'ops', 'lean' => true],
        'public/service_settings.php'  => ['title' => 'Service settings', 'tab' => 'ops', 'lean' => true, 'sub' => true],
        'actions/marketplace.php'      => ['title' => 'Nuahn', 'tab' => '', 'lean' => true, 'sub' => true],
        'public/pay.php'               => ['title' => 'Secure payment', 'tab' => 'bookings', 'lean' => true, 'sub' => true],
        'public/contractor_setup.php'  => ['title' => 'Contractor profile', 'tab' => 'profile', 'lean' => true, 'map' => 'defer'],
        'public/updates.php'           => ['title' => 'Updates', 'tab' => 'messages', 'lean' => true],
        'public/status.php'            => ['title' => 'Job states', 'tab' => '', 'lean' => true, 'sub' => true],
        'public/provider_directory.php' => ['title' => 'Provider Directory', 'tab' => 'providers', 'lean' => true],
        'public/provider_profile.php'  => ['title' => 'Provider Profile', 'tab' => 'providers', 'lean' => true, 'sub' => true],
        'public/inbox.php'             => ['title' => 'Inbox', 'tab' => 'inbox', 'lean' => true],
        'public/notifications.php'     => ['title' => 'Notifications', 'tab' => 'messages', 'lean' => true],
        'public/schedule.php'          => ['title' => 'Schedule Manager', 'tab' => 'calendar', 'lean' => true],
        'public/weather_map.php'       => ['title' => 'Weather Risk Map', 'tab' => 'calendar', 'lean' => true, 'sub' => true, 'map' => 'sync'],
        'public/weather_jobs_report.php' => ['title' => 'Weather Jobs Report', 'tab' => 'ops', 'lean' => true, 'sub' => true],
        'public/analytics_dashboard.php' => ['title' => 'Analytics Dashboard', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/job_reports.php'       => ['title' => 'Job Reports', 'tab' => 'ops', 'lean' => true, 'sub' => true],
        'public/edit_job.php'          => ['title' => 'Edit Job', 'tab' => 'myjobs', 'lean' => true, 'sub' => true, 'map' => 'sync'],
        'public/products.php'          => ['title' => 'Seasonal Store', 'tab' => 'book', 'lean' => true, 'sub' => true],
        'public/cart.php'              => ['title' => 'Your Cart', 'tab' => 'book', 'lean' => true, 'sub' => true],
        'public/profile_notifications.php' => ['title' => 'Notification Preferences', 'tab' => 'profile', 'lean' => true, 'sub' => true],
        'public/update_job_status.php' => ['title' => 'Update Job Status', 'tab' => 'myjobs', 'lean' => true, 'sub' => true],
        'public/admin/dashboard.php'   => ['title' => 'Admin overview', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/admin/manage_users.php' => ['title' => 'Manage users', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/admin/manage_admins.php' => ['title' => 'Manage staff', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/admin/subscriptions.php' => ['title' => 'Subscriptions', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/admin/create_plan.php' => ['title' => 'New plan', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/admin/edit_plan.php'   => ['title' => 'Edit plan', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/admin/assign_subscription.php' => ['title' => 'Assign plan', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/admin/notifications.php' => ['title' => 'Notifications', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/admin/notifications_history.php' => ['title' => 'Notification history', 'tab' => 'dash', 'lean' => true, 'sub' => true],
        'public/admin/notifications_analytics.php' => ['title' => 'Notification analytics', 'tab' => 'dash', 'lean' => true, 'sub' => true, 'chart' => true],
        'public/admin/analytics_dashboard.php' => ['title' => 'Analytics', 'tab' => 'dash', 'lean' => true, 'sub' => true, 'chart' => true],
    ];

    $cfg = $pages[$rel] ?? null;
    if ($cfg === null) {
        // Legacy page: keep Bootstrap and sniff which libraries it uses.
        $src = is_file($script) ? (string) @file_get_contents($script) : '';
        $title = ucwords(str_replace(['_', '-'], ' ', basename($rel, '.php')));
        $cfg = [
            'title' => $title ?: 'Nuahn',
            'tab'   => strpos($rel, 'admin/') !== false ? 'dash' : '',
            'sub'   => true,
            'map'   => (strpos($src, 'initMap') !== false || strpos($src, 'L.map') !== false || strpos($src, 'nuahnMount') !== false) ? 'sync' : false,
            'icons' => (bool) preg_match('/\bbi bi-|class="bi\b/', $src),
            'bsjs'  => (strpos($src, 'data-bs-') !== false || strpos($src, 'bootstrap.') !== false),
        ];
    }
    $cfg += ['console' => false, 'lean' => false, 'map' => false, 'cluster' => false, 'chart' => false, 'icons' => false, 'bsjs' => false, 'sub' => false, 'landing' => false, 'minimal_footer' => false, 'tab' => ''];
    $cfg['rel'] = $rel;
    $cfg['slug'] = preg_replace('/[^a-z0-9]+/', '-', strtolower(str_replace('.php', '', $rel)));
    return $cfg;
}

/** Navigation items for the current role: [key, label, url, icon, iconActive, primary]. */
function nu_nav_items() {
    $u = 'nu_url';
    switch (nu_role()) {
        case 'provider':
            return [
                ['today', 'Today', $u('public/provider_dashboard.php'), 'calendar-check', 'calendar2-check'],
                ['jobs', 'Open jobs', $u('public/open_jobs.php'), 'search', 'search'],
                ['calendar', 'Schedule', $u('public/schedule.php'), 'clock', 'clock'],
                ['messages', 'Updates', $u('public/notifications.php'), 'bell', 'bell-fill'],
                ['profile', 'Profile', $u('public/contractor_setup.php'), 'person', 'person-fill'],
            ];
        case 'client':
            return [
                ['home', 'Home', $u('public/client_home.php'), 'house', 'house-fill'],
                ['bookings', 'Bookings', $u('public/bookings.php'), 'calendar-check', 'calendar2-check'],
                ['book', 'Book', $u('public/post_task.php'), 'plus-lg', 'plus-lg', true],
                ['inbox', 'Inbox', $u('public/inbox.php'), 'chat-square-text', 'chat-square-text'],
                ['messages', 'Updates', $u('public/notifications.php'), 'bell', 'bell-fill'],
            ];
        case 'manager': case 'admin': case 'superadmin':
            return [
                ['ops', 'Operations', $u('public/operations.php'), 'speedometer2', 'speedometer2'],
                ['dash', 'Dashboard', $u('public/dashboard.php'), 'grid-1x2', 'grid-1x2-fill'],
                ['apps', 'Applications', $u('public/manage_applications.php'), 'clipboard-check', 'clipboard-check-fill'],
                ['jobs', 'Jobs', $u('public/jobs.php'), 'briefcase', 'briefcase-fill'],
                ['profile', 'Profile', $u('public/profile.php'), 'person', 'person-fill'],
            ];
        default:
            return [
                ['home', 'Home', $u('public/index.php'), 'house', 'house-fill'],
                ['services', 'Services', $u('public/index.php#services'), 'grid-1x2', 'grid-1x2-fill'],
                ['jobs', 'Jobs', $u('public/jobs.php'), 'search', 'search'],
                ['login', 'Sign in', $u('public/login.php'), 'person-circle', 'person-fill'],
            ];
    }
}

/** Render a shared auth card header. */
function nu_auth_head($title, $subtitle, $icon = 'person-circle', $navy = false) {
    echo '<div class="auth-card__head">';
    echo '<h1>' . nu_e($title) . '</h1><p>' . nu_e($subtitle) . '</p></div>';
}

/** Left sculpted seasonal visual panel of the auth & registration layout. */
function nu_auth_aside($headline = 'Welcome Back to Nuahn.', $copy = 'Sign in to manage seasonal bookings, compare quotes from vetted local pros, or accept jobs in your city.') {
    $season = strtoupper((string) ($GLOBALS['nuSeason'] ?? 'winter'));
    echo '<aside class="auth__aside">';
    echo '<div class="nu-auth-vtop">';
    echo '<a class="nu-auth-brand" href="' . nu_e(nu_url('public/index.php')) . '">' . nu_logo(34) . '</a>';
    echo '<div class="nu-auth-vacts">';
    echo '<button type="button" class="icon-btn nu-auth-theme" data-theme-toggle aria-label="Toggle dark mode"><span class="theme-ic-light">' . nu_lucide('moon', 15) . '</span><span class="theme-ic-dark">' . nu_lucide('sun', 15) . '</span></button>';
    echo '<a class="nu-auth-back" href="' . nu_e(nu_url('public/index.php')) . '">' . nu_lucide('chevron-left', 14) . '<span>Home</span></a>';
    echo '</div></div>';
    echo '<div class="nu-auth-vcopy">';
    echo '<div class="nu-auth-eyebrow">EVERY SEASON &middot; ONE TRUSTED HUB &middot; <span data-season-label>' . nu_e($season) . '</span></div>';
    echo '<h2>' . nu_e($headline) . '</h2><p>' . nu_e($copy) . '</p>';
    echo '</div>';
    echo '<div class="nu-auth-trust">';
    echo '<div class="nu-auth-trust__grid">';
    echo '<div><strong>100%</strong><span>Escrow Safe</span></div>';
    echo '<div><strong>250+</strong><span>Vetted Pros</span></div>';
    echo '<div><strong>4.9 &#9733;</strong><span>Avg Rating</span></div>';
    echo '</div>';
    echo '<div class="nu-auth-trust__quote">';
    echo '<span class="nu-auth-trust__av">JM</span>';
    echo '<span>&ldquo;Booked snow clearing in 60 seconds and got before &amp; after photos by 7 AM.&rdquo;</span>';
    echo '</div></div>';
    echo '</aside>';
}

/** Hidden CSRF token plus the validated post-login destination (?next=) for the sign-in and register forms. */
function nu_csrf_token() {
    if (!function_exists('mk_csrf_token')) require_once __DIR__ . '/marketplace/core.php';
    return mk_csrf_token();
}
function nu_csrf_field($carryNext = true) {
    if (!function_exists('mk_csrf_field')) require_once __DIR__ . '/marketplace/core.php';
    $o = mk_csrf_field();
    if ($carryNext) {
        $n = mk_safe_next($_POST['next'] ?? ($_GET['next'] ?? ''));
        if ($n !== '') $o .= '<input type="hidden" name="next" value="' . nu_e($n) . '">';
    }
    return $o;
}

/** Password input with show/hide toggle and optional Forgot password link. */
function nu_password_field($name, $id, $label, $autocomplete = 'current-password', $extra = '', $forgotHref = '') {
    if ($forgotHref !== '') {
        echo '<div class="field"><div class="pw-head-row"><label class="label" for="' . nu_e($id) . '">' . nu_e($label) . '</label><a class="pw-forgot-link" href="' . nu_e($forgotHref) . '">Forgot password?</a></div>';
        echo '<span class="input-icon has-reveal">' . nu_lucide('lock', 16);
        echo '<input type="password" class="input" name="' . nu_e($name) . '" id="' . nu_e($id) . '" autocomplete="' . nu_e($autocomplete) . '" required ' . $extra . '>';
        echo '<button type="button" class="reveal-btn" data-reveal-for="' . nu_e($id) . '" aria-label="Show password">' . nu_lucide('eye', 16) . '</button>';
        echo '</span></div>';
        return;
    }
    echo '<label class="field" for="' . nu_e($id) . '"><span class="label">' . nu_e($label) . '</span>';
    echo '<span class="input-icon has-reveal">' . nu_lucide('lock', 16);
    echo '<input type="password" class="input" name="' . nu_e($name) . '" id="' . nu_e($id) . '" autocomplete="' . nu_e($autocomplete) . '" required ' . $extra . '>';
    echo '<button type="button" class="reveal-btn" data-reveal-for="' . nu_e($id) . '" aria-label="Show password">' . nu_lucide('eye', 16) . '</button>';
    echo '</span></label>';
}

/** Simple login form used by the per-role login pages (fields: email, password). */
function nu_login_form($action, $btnLabel = 'Sign in') {
    $act = $action === null ? '' : ' action="' . nu_e($action) . '"';
    echo '<form method="POST"' . $act . ' class="auth-form">';
    echo nu_csrf_field();
    if (function_exists('nu_recaptcha_field')) {
        echo nu_recaptcha_field('login');
    }
    echo '<label class="field" for="email"><span class="label">Email address</span><span class="input-icon">' . nu_icon('envelope');
    echo '<input type="email" name="email" id="email" class="input" placeholder="you@example.com" autocomplete="email" required autofocus></span></label>';
    nu_password_field('password', 'password', 'Password', 'current-password', '', nu_url('public/forgot_password.php'));
    echo '<button type="submit" class="btn btn-primary btn-lg btn-block">' . nu_e($btnLabel) . ' ' . nu_icon('arrow-right') . '</button>';
    echo '</form>';
}

/** Name/email/password form used by the per-role register pages. */
function nu_register_form($btnLabel = 'Create account') {
    echo '<form method="POST" class="auth-form">';
    echo nu_csrf_field(false);
    echo '<label class="field" for="name"><span class="label">Full name</span><span class="input-icon">' . nu_icon('person');
    echo '<input type="text" name="name" id="name" class="input" placeholder="Jane Doe" autocomplete="name" required></span></label>';
    echo '<label class="field" for="email"><span class="label">Email address</span><span class="input-icon">' . nu_icon('envelope');
    echo '<input type="email" name="email" id="email" class="input" placeholder="you@example.com" autocomplete="email" required></span></label>';
    nu_password_field('password', 'password', 'Password', 'new-password');
    echo '<button type="submit" class="btn btn-primary btn-lg btn-block">' . nu_e($btnLabel) . ' ' . nu_icon('arrow-right') . '</button>';
    echo '</form>';
}

/** Job card markup shared by listing pages. $opts: map(bool), footer(html), showStatus(bool) */
function nu_job_card($job, $opts = []) {
    if (!function_exists('nu_upload_exists')) require_once __DIR__ . '/cloudinary.php';
    $id = (int) ($job['id'] ?? 0);
    $uid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($opts['uid'] ?? $id));
    $client = $job['client_name'] ?? '';
    $hasCoords = isset($job['location_lat'], $job['location_lng']) && $job['location_lat'] !== null && $job['location_lat'] !== '';
    $i = $opts['i'] ?? 0;
    echo '<article class="card job-card" id="job' . $uid . '" data-reveal style="--i:' . ((int) $i % 6) . '">';
    $hasImage = nu_upload_exists($job['image'] ?? '', 'jobs');
    if ($hasImage) {
        echo '<div class="job-card__media">' . nu_icon('image');
        echo '<img src="' . nu_e(nu_upload_url($job['image'], 'jobs')) . '" alt="" loading="lazy" decoding="async" width="640" height="280" data-fallback>';
        if (!empty($opts['showStatus'])) echo nu_status_chip($job['status'] ?? '');
        echo '</div>';
    }
    echo '<div class="job-card__body">';
    echo '<div class="job-card__top"><div class="job-card__logo" aria-hidden="true">' . nu_e(nu_initials($client ?: ($job['title'] ?? 'J'))) . '</div>';
    echo '<div><h3 class="job-card__title">' . nu_e($job['title'] ?? '') . '</h3>';
    if ($client !== '') echo '<p class="job-card__by">' . nu_e($client) . '</p>';
    echo '</div><div class="job-card__pay">' . nu_money($job['payment_amount'] ?? 0) . '<small>FIXED PAY</small></div></div>';
    if (!empty($job['description'])) echo '<p class="job-card__desc">' . nu_e($job['description']) . '</p>';
    echo '<div class="job-card__meta">';
    echo '<span>' . nu_icon('geo-alt-fill') . nu_e(nu_place($job)) . '</span>';
    if (!empty($job['created_at'])) echo '<span>' . nu_icon('clock') . nu_e(nu_ago($job['created_at'])) . '</span>';
    if (!$hasImage && !empty($opts['showStatus'])) echo nu_status_chip($job['status'] ?? '');
    if (!empty($opts['meta'])) echo $opts['meta'];
    echo '</div>';
    if (!empty($opts['map']) && $hasCoords) {
        echo '<div class="map-frame" id="mapframe' . $uid . '"><div id="map' . $uid . '" data-lat="' . nu_e($job['location_lat']) . '" data-lng="' . nu_e($job['location_lng']) . '" data-title="' . nu_e($job['title'] ?? '') . '"></div></div>';
    }
    echo '</div>';
    $foot = $opts['footer'] ?? '';
    $mapBtn = (!empty($opts['map']) && $hasCoords)
        ? '<button type="button" class="btn btn-soft btn-sm map-toggle" data-map-toggle="' . $uid . '" aria-expanded="false" aria-controls="mapframe' . $uid . '">' . nu_icon('map') . ' Map</button>'
        : '';
    if ($foot !== '' || $mapBtn !== '') {
        echo '<div class="job-card__foot">' . $mapBtn . '<span class="spacer"></span>' . $foot . '</div>';
    }
    echo '</article>';
}

/** Empty state block. */
function nu_empty($icon, $title, $text, $actionHtml = '') {
    echo '<div class="empty" data-reveal><div class="empty__icon">' . nu_icon($icon) . '</div>';
    echo '<h3>' . nu_e($title) . '</h3><p>' . nu_e($text) . '</p>' . $actionHtml . '</div>';
}

/** Navy page header band used by dashboard-style pages. $actions is trusted HTML. */
function nu_band($icon, $eyebrow, $title, $lead = '', $actions = '') {
    echo '<section class="band"><div class="wrap band__row"><div>';
    echo '<span class="eyebrow">' . nu_icon($icon) . ' ' . nu_e($eyebrow) . '</span>';
    echo '<h1>' . nu_e($title) . '</h1>';
    if ($lead !== '') echo '<p>' . nu_e($lead) . '</p>';
    echo '</div>';
    if ($actions !== '') echo '<div class="row-flex">' . $actions . '</div>';
    echo '</div></section>';
}

/** Shared Chart.js look harmonized with the seasonal sculpted palette & dark mode. Call inside DOMContentLoaded. */
function nu_chart_defaults_js() {
    return "var css=getComputedStyle(document.documentElement);var acc=(css.getPropertyValue('--accent')||'#0F5E8C').trim();var ink=(css.getPropertyValue('--ink')||'#14171F').trim();function tone(){var d=document.documentElement.getAttribute('data-theme')==='dark';Chart.defaults.color=d?'#9CA3AF':'#64748B';Chart.defaults.borderColor=d?'rgba(255,255,255,.08)':'rgba(20,23,31,.07)';}tone();Chart.defaults.font.family=css.getPropertyValue('--font');Chart.defaults.font.weight=600;Chart.defaults.maintainAspectRatio=false;Chart.defaults.plugins.legend.labels.usePointStyle=true;Chart.defaults.plugins.tooltip.backgroundColor='#14171F';Chart.defaults.plugins.tooltip.padding=12;Chart.defaults.plugins.tooltip.cornerRadius=12;var PALETTE=[acc,'#38BDF8','#157A54','#F59E0B','#EA580C','#8B5CF6','#64748B'];";
}

/** Sculpted 28px seasonal-gradient inner-page hero header (matches nuahn_modern_concept_preview.html). */
function nu_page_hero($eyebrow, $title, $lead = '', $actionsHtml = '', $asideHtml = '') {
    $season = strtoupper((string) ($GLOBALS['nuSeason'] ?? 'winter'));
    echo '<section class="nu-inner-hero' . ($asideHtml !== '' ? ' nu-inner-hero--split' : '') . '">';
    echo '<div class="nu-inner-hero__copy">';
    echo '<div class="nu-inner-hero__eyebrow">' . nu_e($eyebrow) . ' &middot; <span data-season-label>' . nu_e($season) . '</span></div>';
    echo '<h1 class="nu-inner-hero__title">' . $title . '</h1>';
    if ($lead !== '') echo '<p class="nu-inner-hero__lead">' . nu_e($lead) . '</p>';
    if ($actionsHtml !== '') echo '<div class="nu-inner-hero__acts">' . $actionsHtml . '</div>';
    echo '</div>';
    if ($asideHtml !== '') echo '<div class="nu-inner-hero__aside">' . $asideHtml . '</div>';
    echo '</section>';
}

/** Run a read-only COUNT query for display; returns 0 on any error. */
function nu_count($pdo, $sql, $params = []) {
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return (int) $st->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}


/* ---------- v2 (client design) helpers ---------- */

/**
 * SAMPLE DATA loader for features that have no backend yet (bookings, plans, weather, tracking,
 * messages, queue, notifications, proof of work). One file per feature in /fixtures.
 * See docs/UI-DATA-HOOKUP.md for the endpoint each one should be replaced with.
 */
function nu_fixture($name) {
    static $cache = [];
    $name = preg_replace('/[^a-z0-9_]/', '', $name);
    if (!isset($cache[$name])) {
        $f = __DIR__ . '/../fixtures/' . $name . '.php';
        $cache[$name] = is_file($f) ? (array) require $f : [];
    }
    return $cache[$name];
}

/** "Sample data" marker shown on screens fed by fixtures. */
function nu_sample_tag($text = 'Sample data') {
    return '<span class="sample-tag" title="Preview content until the backend endpoint is connected">' . nu_icon('info-circle') . nu_e($text) . '</span>';
}

/**
 * Responsive self-hosted photo: AVIF + WebP sources, JPEG fallback, lazy by default.
 * $name = base name in public/assets/img/photos (files are {name}-{w}.{avif|webp}, largest also .jpg).
 */
function nu_photo($name, $alt, $opts = []) {
    $widths = $opts['widths'] ?? [400, 800];
    $sizes  = $opts['sizes'] ?? '(max-width: 640px) 92vw, 320px';
    $ratio  = $opts['ratio'] ?? (4 / 3);
    $eager  = !empty($opts['eager']);
    $class  = $opts['class'] ?? '';
    $dir = 'public/assets/img/photos/';
    $set = function ($ext) use ($widths, $name, $dir) {
        $o = [];
        foreach ($widths as $w) { $o[] = nu_url($dir . $name . '-' . $w . '.' . $ext) . ' ' . $w . 'w'; }
        return implode(', ', $o);
    };
    $max = max($widths);
    $jpgW = $max;
    $h = (int) round($max / $ratio);
    $out = '<picture class="' . nu_e($class) . '">';
    $out .= '<source type="image/avif" srcset="' . nu_e($set('avif')) . '" sizes="' . nu_e($sizes) . '">';
    $out .= '<source type="image/webp" srcset="' . nu_e($set('webp')) . '" sizes="' . nu_e($sizes) . '">';
    $jpg = is_file(__DIR__ . '/../' . $dir . $name . '-' . $jpgW . '.jpg') ? $name . '-' . $jpgW . '.jpg' : $name . '-' . $jpgW . '.webp';
    $out .= '<img src="' . nu_e(nu_url($dir . $jpg)) . '" alt="' . nu_e($alt) . '" width="' . $max . '" height="' . $h . '"'
          . ($eager ? ' fetchpriority="high" decoding="async"' : ' loading="lazy" decoding="async"') . '>';
    return $out . '</picture>';
}

/**
 * Brand mark only (four-petal mark), for compact places such as the mobile bar. $h = display height in px.
 * One small webp (96 px source, 256 px for high-density), explicit width and height so nothing shifts.
 */
function nu_logo_mark($h = 34) {
    $h = (int) $h; $w = (int) round($h * 256 / 250);
    return '<img class="logo-mark" src="' . nu_e(nu_asset('public/assets/img/mark-96.webp')) . '" srcset="' . nu_e(nu_asset('public/assets/img/mark-96.webp')) . ' 96w, ' . nu_e(nu_asset('public/assets/img/mark-256.webp')) . ' 256w"'
        . ' sizes="' . $w . 'px" width="' . $w . '" height="' . $h . '" alt="Nuahn Seasonal Hub" decoding="async">';
}

/**
 * Brand lockup: the four-petal mark (image) beside the words "Nuahn Seasonal Hub" as real text in the page font
 * (Plus Jakarta Sans 800). $h = mark height in px; the text scales with it. The text follows currentColor: ink on
 * light surfaces, white inside dark areas (.logo--dark, the footer, sign-in aside, console and the dark theme).
 * $mode: 'auto' (inherits, theme CSS decides), 'dark' (always white text, for dark teal surfaces) or 'light'.
 */
function nu_logo($h = 34, $mode = 'auto') {
    $h = (int) $h; $w = (int) round($h * 256 / 250); $fs = round($h * 0.52, 1);
    $m = nu_e(nu_asset('public/assets/img/mark-96.webp')); $m2 = nu_e(nu_asset('public/assets/img/mark-256.webp'));
    return '<span class="logo logo--' . nu_e($mode) . '"><img class="logo-mark" src="' . $m . '" srcset="' . $m . ' 96w, ' . $m2 . ' 256w" sizes="' . $w . 'px" width="' . $w . '" height="' . $h . '" alt="" decoding="async">'
        . '<span class="logo__text" style="font-size:' . $fs . 'px">Nuahn Seasonal Hub</span></span>';
}

/** Legacy (v2) service slugs -> current slugs, so old links keep working. */
function nu_service_slug($slug) {
    $alias = ['garbage-can-cleaning' => 'garbage-bin-cleaning', 'mobile-detailing' => 'car-wash', 'car-wash-detailing' => 'car-wash', 'summer-cleanup' => 'fall-cleanup', 'snow' => 'snow-removal'];
    $slug = (string) $slug;
    return $alias[$slug] ?? $slug;
}
/** Service page URL (doc2 p2-7: one page per service with the booking form). */
/** The service detail page (about, what is included, direct-price sample). Locked services only have this page. */
function nu_service_page_url($slug) { return nu_url('public/service.php') . '?s=' . rawurlencode(nu_service_slug($slug)); }
/** Main "start" link for a service card: live services go straight into the marketplace flow, locked ones to their coming-soon page. */
function nu_book_url($slug) { return nu_start_url($slug); }
/**
 * Where a live service's main "start" button goes in the marketplace model: Snow Removal opens the task builder,
 * Mobile Mechanics opens the pathway chooser. Locked services keep the coming-soon service page.
 */
function nu_start_url($slug) {
    $s = nu_service_slug($slug);
    if ($s === 'snow-removal') return nu_url('public/post_task.php');
    if ($s === 'mobile-mechanics') return nu_url('public/mechanics.php');
    return nu_service_page_url($s);
}

/**
 * Remember returning users via a 5-day cookie (3–7 day window) so the single header
 * auth button shows "Sign in" for returning visitors and "Register" for new visitors.
 */
function nu_mark_returning_visitor($days = 5) {
    if (headers_sent()) return;
    $days = max(3, min(7, (int) $days));
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie('nuahn_returning', '1', [
        'expires'  => time() + ($days * 86400),
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE['nuahn_returning'] = '1';
}

function nu_is_returning_visitor() {
    return !empty($_COOKIE['nuahn_returning']);
}

/**
 * Context-aware "Get started" CTA label across the site for both customers and providers.
 * Customizes to the specific service for customers without forcing a blanket rule.
 */
function nu_get_started_label($serviceSlug = null, $audience = null) {
    if ($audience === 'provider') {
        return 'Get started as a Pro';
    }
    if ($serviceSlug !== null && $serviceSlug !== '') {
        $s = nu_service_slug($serviceSlug);
        $map = [
            'snow-removal'         => 'Get started · Snow clearing',
            'mobile-mechanics'     => 'Get started · Mobile mechanic',
            'lawn-mowing'          => 'Get started · Lawn mowing',
            'fall-cleanup'         => 'Get started · Fall cleanup',
            'garbage-bin-cleaning' => 'Get started · Bin cleaning',
            'car-wash'             => 'Get started · Car wash',
        ];
        if (isset($map[$s])) return $map[$s];
    }
    return 'Get started';
}

/**
 * Dynamic schedule label for snow removal bookings/tasks:
 * Returns "Snow Removal Due Today" or "Snow Removal Due Tomorrow" based on scheduled date.
 */
function nu_snow_schedule_label($dateOrWhen = null) {
    $today = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    if ($dateOrWhen !== null && $dateOrWhen !== '') {
        $raw = trim((string) $dateOrWhen);
        $low = strtolower($raw);
        if ($low === 'today' || $low === '+0 day' || $low === '0 day') {
            return 'Snow Removal Due Today';
        }
        if ($low === 'tomorrow' || $low === '+1 day' || $low === '1 day') {
            return 'Snow Removal Due Tomorrow';
        }
        $ts = strtotime($raw);
        if ($ts !== false) {
            $d = date('Y-m-d', $ts);
            if ($d === $today) return 'Snow Removal Due Today';
            if ($d === $tomorrow) return 'Snow Removal Due Tomorrow';
            return 'Snow Removal · ' . date('M j', $ts);
        }
    }
    return 'Snow Removal Due Today';
}

/**
 * Load Maps configuration: Google Maps (Primary) with Jawg Maps (Fallback) and OpenStreetMap (Final Fallback).
 * Priority for Google Maps key: Admin DB (google_maps_api_key) -> GOOGLE_MAPS_API_KEY env -> config/maps.local.php -> google_places_key.
 */
function nu_map_config() {
    $cfg = [
        'provider'          => 'osm',
        'fallback_provider' => 'osm',
        'google_maps_key'   => '',
        'google_map_id'     => 'DEMO_MAP_ID',
        'jawg_token'        => '',
        'style_light'       => 'jawg-streets',
        'style_sunny'       => 'jawg-sunny',
        'style_terrain'     => 'jawg-terrain',
        'style_snow'        => 'jawg-light',
        'style_dark'        => 'jawg-dark',
        'weather_cat'       => '',
    ];
    $localFile = __DIR__ . '/../config/maps.local.php';
    if (is_file($localFile)) {
        $local = include $localFile;
        if (is_array($local)) {
            if (!empty($local['google_maps_key'])) $cfg['google_maps_key'] = trim((string) $local['google_maps_key']);
            if (!empty($local['google_map_id']))   $cfg['google_map_id']   = trim((string) $local['google_map_id']);
            if (!empty($local['jawg_token']))      $cfg['jawg_token']      = trim((string) $local['jawg_token']);
            if (!empty($local['style_light']))     $cfg['style_light']     = trim((string) $local['style_light']);
            if (!empty($local['style_sunny']))     $cfg['style_sunny']     = trim((string) $local['style_sunny']);
            if (!empty($local['style_terrain']))   $cfg['style_terrain']   = trim((string) $local['style_terrain']);
            if (!empty($local['style_snow']))      $cfg['style_snow']      = trim((string) $local['style_snow']);
            if (!empty($local['style_dark']))      $cfg['style_dark']      = trim((string) $local['style_dark']);
        }
    }
    $envGm = getenv('GOOGLE_MAPS_API_KEY');
    if (is_string($envGm) && trim($envGm) !== '') {
        $cfg['google_maps_key'] = trim($envGm);
    }
    $envGmId = getenv('GOOGLE_MAPS_MAP_ID');
    if (is_string($envGmId) && trim($envGmId) !== '') {
        $cfg['google_map_id'] = trim($envGmId);
    }
    $envTok = getenv('JAWG_ACCESS_TOKEN');
    if (is_string($envTok) && trim($envTok) !== '') {
        $cfg['jawg_token'] = trim($envTok);
    }
    $setFile = __DIR__ . '/settings.php';
    if (is_file($setFile)) {
        require_once $setFile;
        if (function_exists('nu_setting_get')) {
            $dbGm = nu_setting_get('google_maps_api_key');
            if ($dbGm !== '') $cfg['google_maps_key'] = $dbGm;
            $dbGmId = nu_setting_get('google_maps_map_id');
            if ($dbGmId !== '') $cfg['google_map_id'] = $dbGmId;
            $dbTok = nu_setting_get('jawg_access_token');
            if ($dbTok !== '') $cfg['jawg_token'] = $dbTok;
            // Reuse saved Google Places API key if a dedicated Google Maps key was not separately set
            if ($cfg['google_maps_key'] === '') {
                $dbGp = nu_setting_get('google_places_key');
                if ($dbGp !== '') $cfg['google_maps_key'] = $dbGp;
            }
        }
    }
    if ($cfg['google_maps_key'] === '') {
        $envGp = getenv('GOOGLE_PLACES_KEY');
        if (is_string($envGp) && trim($envGp) !== '') {
            $cfg['google_maps_key'] = trim($envGp);
        }
    }
    $cfg['fallback_provider'] = $cfg['jawg_token'] !== '' ? 'jawg' : 'osm';
    if ($cfg['google_maps_key'] !== '') {
        $cfg['provider'] = 'google';
    } else {
        $cfg['provider'] = $cfg['fallback_provider'];
    }
    // Pull live weather category from cached Open-Meteo data when available
    $wxFile = __DIR__ . '/weather.php';
    if (is_file($wxFile)) {
        require_once $wxFile;
        if (function_exists('nu_wx_fetch')) {
            try {
                $wx = nu_wx_fetch();
                $cfg['weather_cat'] = (string) ($wx['now']['cat'] ?? '');
            } catch (Throwable $e) {
                $cfg['weather_cat'] = '';
            }
        }
    }
    return $cfg;
}
/** Service record for a slug (aliases resolved), or null. */
function nu_service($slug) { $all = nu_fixture('services'); return $all[nu_service_slug($slug)] ?? null; }

/** True when a service is bookable ('live'). Unknown slugs count as not live. */
function nu_service_live($slug) { $sv = nu_service($slug); return $sv !== null && ($sv['status'] ?? 'live') === 'live'; }
/** Services filtered by status, keeping fixture order: nu_services_by_status('live') | ('coming_soon'). */
function nu_services_by_status($status) {
    return array_filter(nu_fixture('services'), function ($sv) use ($status) { return ($sv['status'] ?? 'live') === $status; });
}
/** "Coming soon" badge (locked services). */
function nu_soon_chip($label = 'Coming soon') {
    return '<span class="chip chip--soon">' . nu_icon('lock-fill') . nu_e($label) . '</span>';
}

/**
 * Coming-soon state for a locked service: what to expect + a UI-only "Notify me when it launches" form.
 * Used by public/service.php and public/book.php (direct hits). Nothing is stored or sent.
 * Sir Paul: POST /api/notify {email, postal_code, service} when the endpoint exists (docs/UI-DATA-HOOKUP.md).
 */
function nu_soon_panel($slug, $sv) {
    $isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['notify_email']);
    $rcOk = true;
    $rcErr = '';
    if ($isPost && function_exists('nu_recaptcha_verify')) {
        $rc = nu_recaptcha_verify('notify_launch');
        $rcOk = !empty($rc['ok']);
        $rcErr = (string) ($rc['error'] ?? '');
    }
    $validEmail = $isPost && filter_var(trim((string) $_POST['notify_email']), FILTER_VALIDATE_EMAIL);
    $done = $isPost && $validEmail && $rcOk;
    $bad = $isPost && !$done;
    $errMsg = !$rcOk && $rcErr !== '' ? $rcErr : 'Please enter a valid email address.';
    $expect = [
        ['shield-check', 'Vetted local independent pros', 'Every pro on Nuahn is reviewed before they can take jobs in your area.'],
        ['cash-coin', 'Clear price before you confirm', 'See the price and the arrival window first. Nothing is charged until you confirm.'],
        ['camera', 'Proof of work', 'Photos and a checklist land in your activity feed when the job is done.'],
    ];
    $live = nu_services_by_status('live');
    ob_start(); ?>
  <section class="soonp" aria-labelledby="soonp-h">
    <div class="sv-card soonp__info">
      <p class="soonp__tag"><?= nu_soon_chip() ?> <span>Not bookable yet</span></p>
      <h2 id="soonp-h" class="soonp__h">What to expect from <?= nu_e($sv['name']) ?></h2>
      <p class="soonp__lead"><?= nu_e($sv['blurb']) ?> We are opening Nuahn with <?= nu_e(implode(' and ', array_map(function ($x) { return $x['name']; }, $live))) ?> first. This service follows.</p>
      <ul class="soonp__list">
<?php foreach ($expect as $e): ?>
        <li><span class="soonp__ic"><?= nu_icon($e[0]) ?></span><div><b><?= nu_e($e[1]) ?></b><span><?= nu_e($e[2]) ?></span></div></li>
<?php endforeach; ?>
      </ul>
      <p class="soonp__meta"><?= nu_icon('calendar3') ?> Season: <?= nu_e($sv['season']) ?> <?= nu_sample_tag('Sample details') ?></p>
    </div>
    <div class="sv-card soonp__form">
      <h2 class="soonp__h">Notify me when it launches</h2>
      <p class="soonp__lead">Leave your email and we will tell you the day <?= nu_e($sv['name']) ?> opens in your area.</p>
      <form class="soonp-form" method="post" action="#notify" id="notify" novalidate data-notify<?= $done ? ' hidden' : '' ?>>
        <?= function_exists('nu_recaptcha_field') ? nu_recaptcha_field('notify_launch') : '' ?>
        <label class="label" for="soonp-email">Email address</label>
        <input class="input" id="soonp-email" name="notify_email" type="email" inputmode="email" autocomplete="email" placeholder="you@example.com" required>
        <label class="label" for="soonp-zip">Postal code <span class="muted">(optional)</span></label>
        <input class="input" id="soonp-zip" name="notify_postal" type="text" autocomplete="postal-code" placeholder="T5J 0N3" maxlength="7">
        <p class="soonp-err" role="alert" data-err<?= $bad ? '' : ' hidden' ?>><?= nu_e($errMsg) ?></p>
        <button class="btn btn-primary btn-lg btn-block" type="submit"><?= nu_icon('bell') ?> Notify me when it launches</button>
        <p class="soonp__fine">We only use this to tell you about the launch. <?= nu_sample_tag('Preview only, nothing is stored') ?></p>
      </form>
      <div class="soonp-thanks" role="status" data-thanks<?= $done ? '' : ' hidden' ?>>
        <span class="soonp-thanks__ic"><?= nu_icon('check-lg') ?></span>
        <div><b>Thanks, we'll be in touch.</b><span>We will let you know when <?= nu_e($sv['name']) ?> is ready to book.</span></div>
      </div>
      <div class="soonp__alt">
        <p>Need help now? Book one of the services launching first:</p>
<?php foreach ($live as $ls => $lv): ?>
        <a class="btn btn-outline btn-sm" href="<?= nu_e(nu_book_url($ls)) ?>"><?= nu_icon($lv['icon']) ?> <?= nu_e($lv['name']) ?></a>
<?php endforeach; ?>
      </div>
    </div>
  </section>
  <script>
  (function () {
    var f = document.querySelector('[data-notify]'), t = document.querySelector('[data-thanks]'), e = document.querySelector('[data-err]');
    if (!f) return;
    f.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var v = f.elements.notify_email.value.trim();
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) { e.hidden = false; f.elements.notify_email.focus(); f.elements.notify_email.setAttribute('aria-invalid', 'true'); return; }
      e.hidden = true; f.hidden = true; t.hidden = false; t.setAttribute('tabindex', '-1'); t.focus();
    });
  })();
  </script>
<?php return ob_get_clean();
}

/**
 * Shared booking / job status vocabulary (doc1 p8 "State and payment rules", doc2 p21).
 * One value drives every panel for customer, provider and admin. Returns [label, tone].
 */
function nu_booking_status($s) {
    $m = [
        'requested' => ['Requested', 'warning'], 'searching' => ['Searching for provider', 'warning'], 'no_provider' => ['No provider available', 'danger'],
        'quote_pending' => ['Quote pending', 'blue'], 'awaiting_quote' => ['Awaiting quote', 'blue'], 'reschedule_pending' => ['Reschedule pending', 'warning'], 'confirmed' => ['Confirmed', 'blue'], 'assigned' => ['Assigned', 'blue'],
        'unassigned' => ['Unassigned', 'warning'], 'change_requested' => ['Change requested', 'warning'],
        'on_the_way' => ['On the way', 'success'], 'arrived' => ['Arrived', 'success'], 'in_progress' => ['In progress', 'success'],
        'paused' => ['Paused', 'warning'], 'delayed' => ['Delayed', 'danger'], 'weather_review' => ['Weather review', 'danger'],
        'completed' => ['Completed', 'navy'], 'disputed' => ['Disputed', 'danger'], 'closed' => ['Closed', ''], 'cancelled' => ['Cancelled', 'danger'],
        'reminder_due' => ['Reminder due', 'blue'], 'skipped' => ['Skipped', ''], 'next' => ['Up next', 'blue'], 'queued' => ['Queued', ''],
        'available' => ['Available', 'success'], 'busy' => ['Busy', 'danger'],
        'awaiting_payment' => ['Awaiting payment', 'warning'], 'open_for_bids' => ['Open for bids', 'blue'], 'pending_approval' => ['Pending approval', 'warning'], 'approved' => ['Approved', 'navy'],
        'funds_held' => ['Confirmed · funds held', 'blue'], 'review' => ['In review', 'warning'], 'open' => ['Open', 'warning'],
    ];
    return $m[$s] ?? [ucfirst(str_replace('_', ' ', (string) $s)), ''];
}
function nu_booking_chip($s, $dot = true) {
    [$l, $t] = nu_booking_status($s);
    return '<span class="chip' . ($t ? ' chip--' . $t : '') . ($dot ? ' chip--dot' : '') . '">' . nu_e($l) . '</span>';
}
/** Where a booking row opens, by job state. $b = a task row (id, status); real task links, no previews. */
function nu_booking_href($b) {
    $id = rawurlencode((string) $b['id']);
    if (!ctype_digit((string) $b['id'])) return nu_url('public/track.php') . '?id=' . $id;
    switch ($b['status']) {
        case 'awaiting_payment': return nu_url('public/pay.php') . '?task=' . $id;
        case 'open_for_bids': return nu_url('public/offers.php') . '?task=' . $id;
        case 'quote_pending': return nu_url('public/quote.php') . '?task=' . $id;
        case 'pending_approval': return nu_url('public/approve.php') . '?id=' . $id;
        default: return nu_url('public/track.php') . '?id=' . $id;
    }
}
/** Payment is a separate state from job progress (doc2 p21). */
function nu_payment_chip($s) {
    // Marketplace payment states: Unpaid, Authorized (funds held), Captured (paid out), Refunded, Disputed.
    $m = ['unpaid' => ['Unpaid', '', 'credit-card'], 'authorized' => ['Authorized · funds held', 'blue', 'lock-fill'], 'held' => ['Authorized · funds held', 'blue', 'lock-fill'],
          'paid' => ['Captured · paid out', 'success', 'check-circle-fill'], 'captured' => ['Captured · payout queued', 'success', 'check-circle-fill'], 'released' => ['Captured · paid out', 'success', 'check-circle-fill'],
          'failed' => ['Payment failed', 'danger', 'exclamation-circle'], 'disputed' => ['Disputed · funds held', 'danger', 'flag-fill'],
          'partially_refunded' => ['Partially refunded', 'warning', 'arrow-repeat'], 'refunded' => ['Refunded', '', 'arrow-repeat']];
    [$l, $t, $ic] = $m[$s] ?? [ucfirst((string) $s), '', 'credit-card'];
    return '<span class="chip chip--pay' . ($t ? ' chip--' . $t : '') . '">' . nu_icon($ic) . nu_e($l) . '</span>';
}
/** Plain-text label for a payment state (for lists and aria text). */
function nu_payment_label($s) { return trim(strip_tags(nu_payment_chip($s))); }
/** Payment state implied by a job state in the marketplace state machine (they are still stored separately). */
function nu_job_payment($state) {
    if (in_array($state, ['requested', 'open_for_bids', 'quote_pending', 'searching'], true)) return 'unpaid';
    if ($state === 'approved' || $state === 'completed') return 'captured';
    if ($state === 'disputed') return 'disputed';
    return 'authorized';
}
/**
 * Job state machine (Requested → Open for bids → Confirmed with funds held → On the way → Arrived → In progress →
 * Completed, pending approval → Approved or Disputed). $key is a fixtures/marketplace.php 'states' key or 'disputed'.
 * mode 'bar' = compact 8-segment bar with the current state; mode 'list' = the full timeline. Job status and payment
 * status stay separate: the payment chip is rendered next to it by the caller.
 */
function nu_job_machine($key, $mode = 'bar', $times = []) {
    $st = nu_fixture('marketplace')['states'];
    $keys = array_keys($st);
    $disputed = $key === 'disputed';
    if ($disputed) $key = 'pending_approval';
    $alias = ['awaiting_payment' => 'requested', 'no_provider' => 'open_for_bids', 'cancelled' => 'requested', 'completed' => 'pending_approval', 'quote_pending' => 'open_for_bids', 'awaiting_quote' => 'open_for_bids', 'searching' => 'open_for_bids', 'assigned' => 'confirmed', 'change_requested' => 'confirmed', 'weather_review' => 'confirmed', 'paused' => 'in_progress', 'closed' => 'approved'];
    if (isset($alias[$key])) $key = $alias[$key];
    $at = array_search($key, $keys, true); if ($at === false) $at = 0;
    $labels = $st; if ($disputed) $labels['approved'] = 'Disputed';
    $final = $disputed ? ' is-disputed' : '';
    if ($mode === 'bar') {
        $o = '<div class="jsm' . $final . '" role="group" aria-label="Job progress"><div class="jsm__bar" aria-hidden="true">';
        foreach ($keys as $i => $k) $o .= '<i class="' . ($i < $at ? 'is-done' : ($i === $at ? 'is-now' : '')) . '"></i>';
        $o .= '</div><p class="jsm__now"><b>' . nu_e($disputed ? 'Disputed · under review' : $labels[$key]) . '</b><span>Step ' . ($at + 1) . ' of ' . count($keys) . '</span></p></div>';
        return $o;
    }
    $o = '<ol class="jsm-list' . $final . '" aria-label="Job progress">';
    foreach ($keys as $i => $k) {
        $c = $i < $at ? 'is-done' : ($i === $at ? 'is-now' : '');
        $o .= '<li class="' . $c . '"' . ($i === $at ? ' aria-current="step"' : '') . '><span class="jsm-list__dot">' . ($i <= $at ? nu_icon('check-lg') : '') . '</span><span class="jsm-list__l">' . nu_e($labels[$k]) . '</span>'
            . (!empty($times[$k]) ? '<small>' . nu_e($times[$k]) . '</small>' : '') . '</li>';
    }
    return $o . '</ol>';
}

/** Independent contractor lookup (fixtures/contractors.php), or null. */
function nu_contractor($id) {
    if (ctype_digit((string) $id)) {
        if (!function_exists('mk_contractor_card')) require_once __DIR__ . '/marketplace/core.php';
        try { return mk_contractor_card((int) $id); } catch (Throwable $e) { return null; }
    }
    $all = nu_fixture('contractors'); return $all[$id] ?? null;
}
/** Initials avatar for a contractor (no photo, so nothing to load). */
function nu_avatar($c, $size = 'md') {
    return '<span class="avt avt--' . nu_e($c['tone'] ?? 'teal') . ' avt--' . nu_e($size) . '" aria-hidden="true">' . nu_e($c['initials']) . '</span>';
}
/** Trust badges. $compact = icons + short text only for the first three. */
function nu_badges($c, $compact = false) {
    $bioTitle = !empty($c['biometric_verified']) ? 'Biometric government ID and live selfie verified' : 'Government ID verified';
    $def = [
        'verified'   => ['Verified', 'patch-check-fill', 'Approved by Nuahn'],
        'id_checked' => ['ID Verified', 'person-vcard', $bioTitle],
        'insured'    => ['Insured', 'shield-check', 'Liability insurance on file'],
        'certified'  => ['Certified', 'award', 'Trade certified'],
    ];
    $o = '<span class="bdgs">';
    foreach ($c['badges'] as $b) {
        if (!isset($def[$b])) continue;
        $o .= '<span class="bdg bdg--' . $b . '" title="' . nu_e($def[$b][2]) . '">' . nu_icon($def[$b][1]) . $def[$b][0] . '</span>';
    }
    return $o . '</span>';
}
/** Star rating line, e.g. "★ 4.9 (212)". */
function nu_rating($c) {
    return '<span class="rate">' . nu_icon('star-fill') . '<b>' . number_format($c['rating'], 1) . '</b><small>(' . (int) $c['reviews'] . ')</small></span>';
}
/** Trust copy about payments. UI copy only: no processor names or logos. */
function nu_trust_note($variant = 'held') {
    $t = [
        'held' => ['Funds held securely until you approve the work', 'Your card details never touch Nuahn. They go straight to our secure payment processor and we only keep a token. You are charged only when you approve the finished job.'],
        'card' => ['Payment is handled by a secure processor', 'Card details are entered in the processor’s secure form, never on Nuahn’s servers. We store a token, not your card number.'],
    ][$variant] ?? ['', ''];
    return '<p class="trust"><span class="trust__ic">' . nu_icon('lock-fill') . '</span><span><b>' . nu_e($t[0]) . '</b><small>' . nu_e($t[1]) . '</small></span></p>';
}

/**
 * Horizontal progress stepper. $steps = [[label, time], ...]; $at = index of the current step (-1 = none yet).
 * Done steps get a check, the current step a filled ring.
 */
function nu_steps($steps, $at, $class = '') {
    $o = '<ol class="hsteps ' . nu_e($class) . '">';
    foreach ($steps as $i => $st) {
        $label = is_array($st) ? $st[0] : $st; $time = is_array($st) ? ($st[1] ?? '') : '';
        $cls = $i < $at ? 'is-done' : ($i === $at ? 'is-current' : '');
        $o .= '<li class="' . $cls . '"' . ($i === $at ? ' aria-current="step"' : '') . '><span class="hsteps__dot">' . ($i < $at || $i === $at ? nu_icon('check-lg') : '') . '</span>'
            . '<span class="hsteps__l">' . nu_e($label) . '</span>' . ($time !== '' ? '<span class="hsteps__t">' . nu_e($time) . '</span>' : '') . '</li>';
    }
    return $o . '</ol>';
}

/**
 * Property / location picker: address field, "Use my location", and a draggable pin on a self-contained map
 * (inline SVG, no external scripts or tiles). The pin also moves with the arrow keys.
 *
 * HOOK FOR GOOGLE MAPS OR MAPBOX (Sir Paul): define window.NuahnMapProvider BEFORE public/assets/map-picker.js runs:
 *   { mount(el, {lat, lng, onMove(lat, lng)}) -> {setPosition(lat, lng)},   // draw the real map inside el
 *     geocode(addressText) -> Promise<{lat, lng, label}>,                     // address box "Find"
 *     reverse(lat, lng) -> Promise<string> }                                  // pin dropped -> address text
 * Without it, the built-in static sample map is used. Hidden inputs <name>_lat / <name>_lng carry the pin position.
 * Never put an API key in this file; read it from server config.
 */
function nu_map_picker($o = []) {
    $o += ['name' => 'loc', 'address' => '', 'lat' => 53.5461, 'lng' => -113.4938, 'label' => 'Service location', 'placeholder' => 'Enter the property address'];
    $n = nu_e($o['name']);
    ob_start(); ?>
<div class="mp" data-map-picker data-lat="<?= (float) $o['lat'] ?>" data-lng="<?= (float) $o['lng'] ?>">
  <label class="label" for="<?= $n ?>-addr"><?= nu_e($o['label']) ?></label>
  <div class="mp__row">
    <span class="mp__in">
      <?= nu_icon('geo-alt') ?>
      <input class="input" id="<?= $n ?>-addr" name="<?= $n ?>_address" value="<?= nu_e($o['address']) ?>" placeholder="<?= nu_e($o['placeholder']) ?>" autocomplete="off" data-mp-addr>
      <div class="mp__suggest" data-mp-suggest hidden role="listbox" aria-label="Address suggestions"></div>
    </span>
    <button class="btn btn-soft btn-sm" type="button" data-mp-find>Find</button>
  </div>
  <div class="mp__snap">
    <div class="mp__map" data-mp-map>
      <div class="mp__canvas" data-mp-canvas role="application" aria-label="Interactive aerial property map. Click or drag the pin to your house or driveway."></div>
      <div class="mp__view-toggle" role="group" aria-label="Map view mode">
        <button type="button" class="is-active" data-mp-view="satellite" aria-pressed="true">Satellite</button>
        <button type="button" data-mp-view="street" aria-pressed="false">Map</button>
      </div>
      <button class="mp__pin" type="button" data-mp-pin aria-label="Property pin. Drag it, or use the arrow keys, to move it." style="left:50%;top:50%" hidden><span class="mp__pulse"></span><?= nu_icon('geo-alt-fill') ?></button>
      <button class="mp__loc" type="button" data-mp-locate><?= nu_icon('crosshair') ?> Use my location</button>
    </div>
    <div class="mp__card" data-mp-card<?= trim((string) $o['address']) === '' ? ' hidden' : '' ?>>
      <span class="mp__card-ic" aria-hidden="true"><?= nu_icon('geo-alt-fill') ?></span>
      <div class="mp__card-body">
        <strong class="mp__card-title" data-mp-card-title><?= nu_e(trim((string) $o['address'])) ?></strong>
        <span class="mp__card-sub" data-mp-card-sub>Canada · Drag pin to adjust exact driveway</span>
      </div>
      <span class="mp__card-badge">House view</span>
    </div>
  </div>
  <p class="mp__msg" data-mp-msg role="status"><?= nu_icon('pin-map') ?> <span data-mp-text>Search your street address, click the map, or drag the pin onto your property.</span></p>
  <input type="hidden" name="<?= $n ?>_lat" data-mp-lat value="<?= (float) $o['lat'] ?>"><input type="hidden" name="<?= $n ?>_lng" data-mp-lng value="<?= (float) $o['lng'] ?>">
</div>
<?php return ob_get_clean();
}

/**
 * Live Jawg Maps route preview (service pages & snow event cards).
 */
function nu_mini_map($v = 0, $label = 'Map preview of the contractor’s route to your home') {
    return '<div class="minimap nu-minimap" data-nu-minimap="' . ((int) $v % 3) . '" role="img" aria-label="' . nu_e($label) . '"></div>';
}

/**
 * Render one service-form field (fixtures/services.php form[] / fixtures/mechanic.php fields[]).
 * Presentation only: names are what Sir Paul's booking endpoint should accept.
 */
function nu_form_field($f, $idp = 'f') {
    $name = (string) ($f['name'] ?? 'field');
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '-', $idp . '-' . $name);
    $label = $f['label'] ?? '';
    $ic = !empty($f['icon']) ? nu_icon($f['icon']) : '';
    $val = $f['value'] ?? null; $o = '';
    $lab = function ($for = null) use ($label, $ic, $f) {
        if ($label === '') return '';
        $tag = $for ? '<label class="label" for="' . nu_e($for) . '">' : '<span class="label">';
        return $tag . ($ic && empty($f['icon_in']) ? $ic : '') . nu_e($label) . ($for ? '</label>' : '</span>');
    };
    switch ($f['type']) {
        case 'address':
            $v = !empty($f['prefix']) ? $f['prefix'] . ' · Edmonton, AB' : '123 Maple Grove Drive, Edmonton, AB';
            $o .= $lab($id) . '<span class="input-icon">' . nu_icon('geo-alt-fill') . '<input class="input" id="' . $id . '" name="' . nu_e($name) . '" value="' . nu_e($v) . '" autocomplete="street-address"></span>';
            if (!empty($f['note'])) $o .= '<p class="fld-note">' . nu_icon('file-text') . nu_e($f['note']) . '</p>';
            break;
        case 'select':
            $o .= $lab($id) . '<select class="input" id="' . $id . '" name="' . nu_e($name) . '">';
            foreach ($f['options'] as $op) { $o .= '<option' . ((string) $val === (string) $op ? ' selected' : '') . '>' . nu_e($op) . '</option>'; }
            $o .= '</select>';
            if (!empty($f['links'])) $o .= '<p class="fld-links"><a href="' . nu_e(nu_url('public/mechanics.php')) . '#roadside">Roadside help ' . nu_icon('arrow-right') . '</a><a href="' . nu_e(nu_url('public/mechanics.php')) . '#services">Browse all repairs ' . nu_icon('arrow-right') . '</a></p>';
            break;
        case 'checks':
            $o .= '<fieldset class="fset"><legend class="label">' . $ic . nu_e($label) . '</legend><div class="checks' . (!empty($f['inline']) ? ' checks--inline' : '') . (!empty($f['cols']) ? ' checks--2' : '') . '">';
            foreach ($f['options'] as $op) {
                [$t, $d] = array_pad(explode('|', $op, 2), 2, '');
                $on = in_array($t, (array) $val, true);
                $o .= '<label class="check"><input type="checkbox" name="' . nu_e($name) . '[]" value="' . nu_e($t) . '"' . ($on ? ' checked' : '') . '><span class="check__box">' . nu_icon('check-lg') . '</span><span class="check__t">' . nu_e($t) . ($d !== '' ? '<small>' . nu_e($d) . '</small>' : '') . '</span></label>';
            }
            $o .= '</div></fieldset>';
            break;
        case 'radios':
            $o .= '<fieldset class="fset"><legend class="label">' . $ic . nu_e($label) . '</legend><div class="radios' . (!empty($f['pills']) ? ' radios--pills' : '') . '">';
            foreach ($f['options'] as $op) {
                $o .= '<label class="radio"><input type="radio" name="' . nu_e($name) . '" value="' . nu_e($op) . '"' . ((string) $val === (string) $op ? ' checked' : '') . '><span>' . nu_e($op) . '</span></label>';
            }
            $o .= '</div></fieldset>';
            break;
        case 'cards':
            $o .= '<fieldset class="fset"><legend class="label">' . nu_e($label) . '</legend><div class="ocards">';
            foreach ($f['options'] as $op) {
                $o .= '<label class="ocard"><input type="radio" name="' . nu_e($name) . '" value="' . nu_e($op[0]) . '"' . ($val === $op[0] ? ' checked' : '') . '><span>' . nu_icon($op[1]) . '<b>' . nu_e($op[0]) . '</b><i class="ocard__r" aria-hidden="true"></i></span></label>';
            }
            $o .= '</div></fieldset>';
            break;
        case 'utility':
            $w = $f['water'] ?? 'provider'; $p = $f['power'] ?? 'provider';
            $o .= '<div class="util" data-util>';
            $o .= '<fieldset class="fset"><legend class="label">Water supply</legend><div class="radios"><label class="radio"><input type="radio" name="water_source" value="customer"' . ($w === 'customer' ? ' checked' : '') . '><span>Use my water</span></label><label class="radio"><input type="radio" name="water_source" value="provider"' . ($w === 'provider' ? ' checked' : '') . '><span>Provider brings water</span></label></div></fieldset>';
            $o .= '<fieldset class="fset"><legend class="label">' . nu_icon('plug') . 'Electricity supply</legend><div class="radios"><label class="radio"><input type="radio" name="power_source" value="customer"' . ($p === 'customer' ? ' checked' : '') . '><span>Use my electricity</span></label><label class="radio"><input type="radio" name="power_source" value="provider"' . ($p === 'provider' ? ' checked' : '') . '><span>Provider brings power</span></label></div></fieldset>';
            $o .= '<p class="util__note" data-util-note aria-live="polite">' . nu_icon('check-circle-fill') . '<span>Self-contained visit: provider brings water and power.</span></p></div>';
            break;
        case 'vehicle':
        case 'vehicle4':
            $vv = (array) ($val ?? []);
            $parts = $f['type'] === 'vehicle4' ? [['Year', 'Select year', ['2024', '2023', '2022', '2021', '2020', '2019', '2018', 'Older']], ['Make', 'Select make', ['Toyota', 'Honda', 'Ford', 'Chevrolet', 'Hyundai', 'Other']], ['Model', 'Select model', ['RAV4', 'Corolla', 'Camry', 'Other']], ['Trim / engine', 'Select if known', ['LE 2.5 L', 'XLE 2.5 L', 'Hybrid', 'Not sure']]]
                                              : [['Year', '', ['2022', '2021', '2020', '2019', '2018']], ['Make', '', ['Toyota', 'Honda', 'Ford', 'Hyundai']], ['Model', '', ['RAV4', 'Corolla', 'Camry']]];
            $o .= '<fieldset class="fset"><legend class="label">' . (!empty($f['icon']) ? nu_icon($f['icon']) : '') . nu_e($label) . '</legend><div class="vgrid vgrid--' . count($parts) . '">';
            foreach ($parts as $k => $pt) {
                $pid = $id . '-' . $k; $sel = $vv[$k] ?? '';
                $o .= '<label class="vgrid__f" for="' . $pid . '"><span class="label label--sm">' . nu_e($pt[0]) . '</span><select class="input" id="' . $pid . '" name="' . nu_e($name) . '[' . strtolower(strtok($pt[0], ' ')) . ']">';
                if ($pt[1] !== '') $o .= '<option value="">' . nu_e($pt[1]) . '</option>';
                foreach ($pt[2] as $op) { $o .= '<option' . ($sel === $op ? ' selected' : '') . '>' . nu_e($op) . '</option>'; }
                $o .= '</select></label>';
            }
            $o .= '</div></fieldset>';
            break;
        case 'textarea':
            $max = (int) ($f['max'] ?? 500);
            $o .= $lab($id) . '<textarea class="input" id="' . $id . '" name="' . nu_e($name) . '" rows="2" maxlength="' . $max . '" placeholder="' . nu_e($f['placeholder'] ?? '') . '" data-chars></textarea>';
            if (!empty($f['max'])) $o .= '<span class="counter" aria-hidden="true"><span data-count-out>0</span>/' . $max . '</span>';
            break;
        case 'upload':
            $o .= '<span class="label">' . nu_e($label) . '</span><label class="drop2" for="' . $id . '">' . nu_icon('image') . '<span>Drag and drop photos here<small>or click to upload</small></span><span class="btn btn-soft btn-sm">' . nu_icon('upload') . ' Add photos</span>'
                . '<input type="file" id="' . $id . '" name="' . nu_e($name) . '[]" accept="image/*" multiple class="sr-only" data-files></label>';
            break;
        default: // text
            $o .= $lab($id) . '<span class="input-icon">' . ($ic ?: nu_icon('pencil')) . '<input class="input" id="' . $id . '" name="' . nu_e($name) . '" value="' . nu_e(is_string($val) ? $val : '') . '" placeholder="' . nu_e($f['placeholder'] ?? '') . '"></span>';
    }
    return '<div class="fld' . (!empty($f['half']) ? ' fld--half' : '') . '">' . $o . '</div>';
}

/** Render a list of form fields, pairing consecutive half-width fields in one row. */
function nu_form_fields($fields, $idp = 'f') {
    $o = ''; $buf = [];
    foreach ($fields as $f) {
        if (!empty($f['half'])) { $buf[] = nu_form_field($f, $idp); if (count($buf) === 2) { $o .= '<div class="fld-row">' . implode('', $buf) . '</div>'; $buf = []; } continue; }
        if ($buf) { $o .= '<div class="fld-row">' . implode('', $buf) . '</div>'; $buf = []; }
        $o .= nu_form_field($f, $idp);
    }
    if ($buf) $o .= '<div class="fld-row">' . implode('', $buf) . '</div>';
    return $o;
}

/**
 * Dark sidebar for the provider / admin consoles (doc1 p4-5, doc2 p19-20). Becomes a scrolling pill row on mobile.
 * $items = [[key, label, url, icon, badge?], ...]
 */
function nu_console_nav($items, $active, $label, $tagline = '') {
    $o = '<aside class="console__side" aria-label="' . nu_e($label) . '"><a class="console__brand" href="' . nu_e(nu_home_url()) . '">' . nu_logo(52, 'dark') . '</a><nav class="console__nav">';
    foreach ($items as $it) {
        $o .= '<a href="' . nu_e($it[2]) . '"' . ($it[0] === $active ? ' aria-current="page"' : '') . '>' . nu_icon($it[3]) . '<span>' . nu_e($it[1]) . '</span>'
            . (!empty($it[4]) ? '<b class="console__badge">' . (int) $it[4] . '</b>' : '') . '</a>';
    }
    $o .= '</nav>';
    if ($tagline !== '') $o .= '<div class="console__art" aria-hidden="true"></div><p class="console__tag">' . nu_e($tagline) . '</p>';
    return $o . '</aside>';
}

/** Contractor console nav shared by provider_dashboard.php and open_jobs.php. */
function nu_provider_nav() {
    $u = function ($p) { return nu_url('public/' . $p); };
    $open = 0; $unread = nu_unread_count(true);
    try { if (function_exists('mk_board') || @include_once __DIR__ . '/marketplace/bootstrap.php') $open = count(mk_board(mk_uid())); } catch (Throwable $e) {}
    return [
        ['today', 'Today', $u('provider_dashboard.php'), 'calendar-event'],
        ['open', 'Open jobs', $u('open_jobs.php'), 'megaphone', $open],
        ['jobs', 'My jobs', $u('provider_home.php'), 'list-ul'],
        ['route', 'Route', $u('provider_route.php'), 'geo-alt'],
        ['messages', 'Updates', $u('updates.php'), 'bell', $unread],
        ['earnings', 'Earnings', $u('provider_dashboard.php') . '#earnings', 'wallet2'],
        ['profile', 'My profile', $u('contractor_setup.php'), 'person-vcard'],
        ['availability', 'Availability', $u('provider_dashboard.php') . '#availability', 'calendar2-week'],
        ['support', 'Support', $u('chat.php') . '?thread=support', 'question-circle'],
    ];
}

/** Vehicle selector: Year, Make, Model, Trim, Engine. Model options depend on the make (data-vehicle JSON; behaviour in public/assets/mech.js). SAMPLE lists from fixtures/mechanic.php. */
function nu_vehicle_select($name = 'vehicle') {
    $m = nu_fixture('mechanic'); $n = nu_e($name);
    $years = array_merge(range(2026, 2005), ['Older']);
    $sel = function ($key, $label, $ph, $opts, $dis = false) use ($n) {
        $o = '<label class="vgrid__f" for="' . $n . '-' . $key . '"><span class="label label--sm">' . nu_e($label) . '</span><select class="input" id="' . $n . '-' . $key . '" name="' . $n . '[' . $key . ']" data-v="' . $key . '"' . ($dis ? ' disabled' : '') . '><option value="">' . nu_e($ph) . '</option>';
        foreach ($opts as $x) $o .= '<option>' . nu_e($x) . '</option>';
        return $o . '</select></label>';
    };
    return '<fieldset class="fset" data-vehicle=\'' . nu_e(json_encode($m['vehicles'])) . '\'><legend class="label">Your vehicle</legend><div class="vgrid vgrid--5">'
        . $sel('year', 'Year', 'Select', $years) . $sel('make', 'Make', 'Select', array_keys($m['vehicles'])) . $sel('model', 'Model', 'Select make first', [], true)
        . $sel('trim', 'Trim', 'If known', $m['trims']) . $sel('engine', 'Engine', 'If known', $m['engines'])
        . '</div></fieldset>';
}

/** Operations console nav shared by operations.php and service_settings.php. */
function nu_ops_nav() {
    $u = function ($p) { return nu_url('public/' . $p); };
    $c = ['open' => 0, 'vetting' => 0, 'disputes' => 0, 'payouts' => 0];
    try { if (function_exists('mk_ops_counts') || @include_once __DIR__ . '/marketplace/bootstrap.php') $c = mk_ops_counts(); } catch (Throwable $e) {}
    return [
        ['overview', 'Overview', $u('operations.php'), 'grid-fill'],
        ['open', 'Open jobs', $u('operations.php') . '?view=open', 'megaphone', $c['open']],
        ['vetting', 'Vetting queue', $u('operations.php') . '?view=vetting', 'person-vcard', $c['vetting']],
        ['disputes', 'Disputes', $u('operations.php') . '?view=disputes', 'flag-fill', $c['disputes']],
        ['bookings', 'All jobs', $u('jobs.php'), 'calendar3'],
        ['payments', 'Payments', $u('operations.php') . '?view=payouts', 'credit-card', $c['payouts']],
        ['audit', 'Audit log', $u('operations.php') . '?view=audit', 'journal-text'],
        ['snow', 'Snow events', $u('operations.php') . '?view=snow', 'cloud-snow'],
        ['settings', 'Service settings', $u('service_settings.php'), 'gear-fill'],
        ['support', 'Support', $u('chat.php') . '?thread=support', 'question-circle'],
    ];
}

/** Unified unread count across both notifications and job_notifications for all signed-in roles. */
function nu_unread_count($force = false) {
    if (empty($_SESSION['user_id'])) return 0;
    static $cachedUid = null;
    static $cachedCount = 0;
    $uid = (int) $_SESSION['user_id'];
    if ($cachedUid === $uid && !$force) return $cachedCount;
    $total = 0;
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        try {
            $st = $GLOBALS['pdo']->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
            $st->execute([$uid]);
            $total += (int) $st->fetchColumn();
        } catch (Throwable $e) {}
    }
    try {
        if (!function_exists('mk_unread_count')) require_once __DIR__ . '/marketplace/core.php';
        $total += (int) mk_unread_count();
    } catch (Throwable $e) {}
    $cachedUid = $uid;
    $cachedCount = $total;
    return $total;
}

/**
 * Resolve the canonical workspace shell ('client' | 'provider' | 'admin')
 * for the current signed-in user (or an explicit role string).
 */
function nu_workspace_role($role = null) {
    $r = $role !== null ? (string) $role : (string) nu_role();
    if ($r === 'provider') return 'provider';
    if (in_array($r, ['admin', 'manager', 'superadmin'], true)) return 'admin';
    return 'client';
}

/**
 * Open the unified SPA-style backend shell (.nu-dash-shell) for a role workspace.
 * Every Client, Provider, and Admin backend page shares its role's single frame:
 *   - Dedicated persistent sidebar (.nu-ws__side) with labeled navigation + profile card
 *   - Clean workspace top bar (.nu-dash-top) with active section label + search/CTA
 *   - Swappable SPA content stage ([data-nu-spa-grid] / [data-nu-spa-body])
 *   - Optional right spotlight column (.nu-dash-spot) when $opts['has_spot'] = true
 */
function nu_workspace_open($role, $active, $opts = []) {
    $ws = nu_workspace_role($role);
    $u  = function ($p) { return nu_url('public/' . $p); };
    $hasSpot      = !empty($opts['has_spot']);
    $contentClass = trim((string) ($opts['content_class'] ?? ''));
    $contentId    = trim((string) ($opts['content_id'] ?? ''));
    $showFlash    = array_key_exists('flash', $opts) ? (bool) $opts['flash'] : true;
    $userName     = trim((string) ($_SESSION['user_name'] ?? ($ws === 'admin' ? 'Staff Member' : ($ws === 'provider' ? 'Provider' : 'Client'))));
    $initials     = nu_initials($userName ?: ($ws === 'admin' ? 'A' : ($ws === 'provider' ? 'P' : 'C')));
    $unread       = nu_unread_count();

    if ($ws === 'provider') {
        $aria    = 'Provider workspace';
        $wsLabel = 'Provider Workspace';
        $roleSub = 'Contractor Profile';
        $openCnt = 0;
        $inboxUnread = 0;
        try {
            if (function_exists('mk_board') || @include_once __DIR__ . '/marketplace/bootstrap.php') {
                $openCnt = count(mk_board(mk_uid()));
            }
        } catch (Throwable $e) {}
        if (!empty($_SESSION['user_id']) && isset($GLOBALS['pdo'])) {
            try {
                $mSt = $GLOBALS['pdo']->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0");
                $mSt->execute([(int) $_SESSION['user_id']]);
                $inboxUnread = (int) $mSt->fetchColumn();
            } catch (Throwable $e) {}
        }
        $nav = [
            ['home',     'Provider Hub',      $u('provider_home.php'),      'home',           0],
            ['today',    'Today & Earnings',  $u('provider_dashboard.php'), 'calendar',       0],
            ['open',     'Open Jobs',         $u('open_jobs.php'),          'briefcase',      $openCnt],
            ['map',      'Jobs Map',          $u('discover_Jobs.php'),      'map',            0],
            ['calendar', 'Schedule',          $u('schedule.php'),           'clock',          0],
            ['inbox',    'Inbox',             $u('inbox.php'),              'message-circle', $inboxUnread],
            ['updates',  'Updates',           $u('notifications.php'),      'bell',           $unread],
            ['profile',  'Profile & Vetting', $u('contractor_setup.php'),   'shield-check',   0],
        ];
        $profileHref  = $u('contractor_setup.php');
        $toolsHtml = '<form action="' . nu_e($u('open_jobs.php')) . '" method="get" class="nu-dash-search">'
            . nu_lucide('search', 14)
            . '<input type="search" name="q" placeholder="Search open jobs…">'
            . '</form>'
            . '<a class="btn btn-primary btn-sm nu-ws__cta" href="' . nu_e($u('open_jobs.php')) . '" data-spa-link>'
            . nu_lucide('briefcase', 14) . '<span>Browse Board</span></a>';
    } elseif ($ws === 'admin') {
        $aria    = 'Staff workspace';
        $wsLabel = ucfirst((string) ($_SESSION['role'] ?? 'Admin')) . ' Console';
        $roleSub = 'Staff Account';
        $nav = [
            ['home',          'Dashboard',        $u('dashboard.php'),             'home',           0],
            ['operations',    'Operations',       $u('operations.php'),            'sliders',        0],
            ['analytics',     'Analytics',        $u('analytics_dashboard.php'),   'bar-chart-3',    0],
            ['apps',          'Applications',     $u('manage_applications.php'),   'user-check',     0],
            ['reports',       'Job Reports',      $u('job_reports.php'),           'file-text',      0],
            ['weather',       'Weather Report',   $u('weather_jobs_report.php'),   'cloud-rain',     0],
            ['wmap',          'Weather Map',      $u('weather_map.php'),           'cloud-sun',      0],
            ['calendar',      'Schedule',         $u('schedule.php'),              'calendar',       0],
            ['users',         'Manage Users',     $u('admin/manage_users.php'),    'users',          0],
            ['subscriptions', 'Subscriptions',    $u('admin/subscriptions.php'),   'award',          0],
            ['broadcasts',    'Broadcasts',       $u('admin/notifications.php'),   'send',           0],
            ['updates',       'Notifications',    $u('notifications.php'),         'bell',           $unread],
        ];
        if (($_SESSION['role'] ?? '') === 'superadmin') {
            $nav[] = ['settings', 'Integrations', $u('operations.php?view=settings'), 'settings', 0];
        }
        $profileHref  = $u('profile.php');
        $toolsHtml = '<a class="btn btn-soft btn-sm nu-ws__cta" href="' . nu_e($u('manage_applications.php')) . '" data-spa-link>'
            . nu_lucide('users', 14) . '<span>Applications</span></a>'
            . '<a class="btn btn-primary btn-sm nu-ws__cta" href="' . nu_e($u('jobs.php')) . '">'
            . nu_lucide('briefcase', 14) . '<span>Browse Jobs</span></a>';
    } else {
        $aria    = 'Client workspace';
        $wsLabel = 'Client Workspace';
        $roleSub = 'Client Account';
        $clientInboxUnread = 0;
        if (!empty($_SESSION['user_id']) && isset($GLOBALS['pdo'])) {
            try {
                $mSt = $GLOBALS['pdo']->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0");
                $mSt->execute([(int) $_SESSION['user_id']]);
                $clientInboxUnread = (int) $mSt->fetchColumn();
            } catch (Throwable $e) {}
        }
        $nav = [
            ['home',      'Overview',      $u('client_home.php'),        'home',           0],
            ['bookings',  'My Bookings',   $u('bookings.php'),           'briefcase',      0],
            ['calendar',  'Schedule',      $u('schedule.php'),           'calendar',       0],
            ['providers', 'Providers',     $u('provider_directory.php'), 'users',          0],
            ['plans',     'Plans',         $u('plans.php'),              'layers',         0],
            ['wmap',      'Weather Map',   $u('weather_map.php'),        'cloud-sun',      0],
            ['inbox',     'Inbox',         $u('inbox.php'),              'message-circle', $clientInboxUnread],
            ['updates',   'Notifications', $u('notifications.php'),      'bell',           $unread],
        ];
        $profileHref  = $u('profile.php');
        $toolsHtml = '<form action="' . nu_e($u('provider_directory.php')) . '" method="get" class="nu-dash-search">'
            . nu_lucide('search', 14)
            . '<input type="search" name="search" placeholder="Search jobs, providers…">'
            . '</form>'
            . '<a class="btn btn-primary btn-sm nu-ws__cta" href="' . nu_e($u('post_task.php')) . '">'
            . nu_lucide('plus', 14) . '<span>Post Task</span></a>';
    }

    $activeLabel = $wsLabel;
    foreach ($nav as $item) {
        if ($item[0] === $active) { $activeLabel = $item[1]; break; }
    }
    if ($active === 'profile' && $ws !== 'provider') { $activeLabel = 'Profile Settings'; }
    if ($active === 'route' && $ws === 'provider') { $activeLabel = "Today's Route"; }

    echo '<div class="wrap nu-ws-wrap"><section class="nu-dash-shell nu-ws nu-ws--' . nu_e($ws) . '" data-nu-workspace="' . nu_e($ws) . '" data-nu-active="' . nu_e($active) . '">';
    echo '<div class="nu-ws__frame">';

    /* Dedicated persistent sidebar (extendable / retractable into minimal icon rail) */
    echo '<aside class="nu-ws__side" aria-label="' . nu_e($aria) . '">';
    echo '<div class="nu-ws__side-head">'
        . '<span class="nu-ws__side-kicker">' . nu_e($wsLabel) . '</span>'
        . '<button type="button" class="nu-ws__toggle" data-ws-toggle aria-expanded="true" title="Collapse sidebar" aria-label="Toggle sidebar">'
        . nu_lucide('chevron-left', 15)
        . '</button>'
        . '</div>';
    echo '<nav class="nu-ws__side-nav">';
    foreach ($nav as $item) {
        $on = $item[0] === $active ? ' class="is-on" aria-current="page"' : '';
        $hasBadge = !empty($item[4]);
        $badge = $hasBadge ? '<b class="nu-ws__side-badge">' . (int) $item[4] . '</b>' : '';
        echo '<a href="' . nu_e($item[2]) . '" data-ws-tab="' . nu_e($item[0]) . '" data-ws-label="' . nu_e($item[1]) . '"' . ($hasBadge ? ' data-has-badge="1"' : '') . ' title="' . nu_e($item[1]) . '" data-spa-link' . $on . '>'
            . nu_lucide($item[3], 16)
            . '<span>' . nu_e($item[1]) . '</span>'
            . $badge
            . '</a>';
    }
    echo '</nav>';
    $profOn = $active === 'profile' ? ' is-on' : '';
    echo '<a href="' . nu_e($profileHref) . '" data-ws-tab="profile" data-ws-label="' . nu_e($userName . ' · ' . $roleSub) . '" title="' . nu_e($userName . ' · ' . $roleSub) . '" data-spa-link class="nu-ws__side-user' . $profOn . '">'
        . '<span class="nu-ws__side-av">' . nu_e($initials) . '</span>'
        . '<span class="nu-ws__side-umeta"><strong>' . nu_e($userName) . '</strong><small>' . nu_e($roleSub) . '</small></span>'
        . '</a>';
    echo '</aside>';

    /* Right workspace stage */
    echo '<div class="nu-ws__stage">';
    echo '<div class="nu-dash-top">';
    echo '<div class="nu-ws__crumb"><span class="nu-ws__crumb-role">' . nu_e($wsLabel) . '</span><span class="nu-ws__crumb-sep">/</span><strong data-nu-ws-title>' . nu_e($activeLabel) . '</strong></div>';
    echo '<div class="nu-ws__tools">' . $toolsHtml . '</div>';
    echo '</div>';

    if ($showFlash && file_exists(__DIR__ . '/flash.php')) {
        include_once __DIR__ . '/flash.php';
    }

    echo '<div class="nu-dash-grid' . ($hasSpot ? '' : ' nu-dash-grid--full') . '" data-nu-spa-grid>';
    $bodyCls = trim('nu-ws__body ' . $contentClass);
    $idAttr  = $contentId !== '' ? ' id="' . nu_e($contentId) . '"' : '';
    echo '<div class="' . nu_e($bodyCls) . '" data-nu-spa-body' . $idAttr . '>';
}

/**
 * Close the unified SPA-style backend shell opened by nu_workspace_open().
 * Pass optional $spotHtml to render the right-hand seasonal spotlight panel.
 */
function nu_workspace_close($spotHtml = '') {
    echo '</div>';
    if ($spotHtml !== '') {
        echo '<aside class="nu-dash-spot">' . $spotHtml . '</aside>';
    }
    echo '</div></div></div></section></div>';
}

} // end guard
