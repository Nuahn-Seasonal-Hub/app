<?php
// public/calendar.php — Clean, compact Live Weather & Service Calendar workspace.
// Powered by live Open-Meteo 16-day + hourly forecasts (includes/weather.php & public/weather_api.php).
require_once("../config/init.php");
require_once("../includes/weather.php");

$role = nu_role();
$loggedIn = isset($_SESSION['user_id']);
$isClient = ($role === 'client');
$isProvider = ($role === 'provider');

// Optional query params for city / coordinates
$reqLat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
$reqLon = isset($_GET['lon']) && is_numeric($_GET['lon']) ? (float) $_GET['lon'] : null;
$reqCity = trim((string) ($_GET['city'] ?? ''));

if (($reqLat === null || $reqLon === null) && isset($_GET['q']) && trim((string) $_GET['q']) !== '') {
    $hits = nu_wx_geocode((string) $_GET['q'], 1);
    if (!empty($hits[0])) {
        $reqLat = (float) $hits[0]['lat'];
        $reqLon = (float) $hits[0]['lon'];
        $reqCity = (string) $hits[0]['city'];
    }
}

$wx = nu_wx_fetch($reqLat, $reqLon, $reqCity);
if ($reqLat !== null && $reqLon !== null) {
    nu_wx_save_location((float) $wx['lat'], (float) $wx['lon'], (string) $wx['city']);
}
$presets = nu_wx_presets();

// Load live bookings/jobs for signed-in client or provider
$events = [];
if ($loggedIn && is_file(__DIR__ . '/../includes/marketplace/view.php')) {
    require_once("../includes/marketplace/view.php");
    $uid = mk_uid();
    $rows = [];
    if ($isClient) {
        $rows = mk_client_tasks($uid, false);
    } elseif ($isProvider) {
        $rows = mk_contractor_tasks($uid, false);
    }
    foreach ($rows as $r) {
        $rawDate = $r['scheduled_for'] ?? $r['preferred_date'] ?? $r['service_date'] ?? $r['created_at'] ?? date('Y-m-d');
        $ts = strtotime((string) $rawDate);
        $dKey = $ts ? date('Y-m-d', $ts) : date('Y-m-d');
        $svcName = ($r['service'] ?? '') === 'snow-removal' ? nu_snow_schedule_label($dKey) : (($r['service'] ?? '') === 'mobile-mechanics' ? 'Mobile Mechanics' : ucwords(str_replace('-', ' ', (string) ($r['service'] ?? 'Service'))));
        $events[] = [
            'id'      => (string) ($r['id'] ?? ''),
            'date'    => $dKey,
            'title'   => (($r['service'] ?? '') === 'snow-removal' ? $svcName : (string) ($r['title'] ?: $svcName)),
            'service' => $svcName,
            'slug'    => (string) ($r['service'] ?? 'snow-removal'),
            'status'  => (string) ($r['status'] ?? 'open'),
            'window'  => (string) ($r['time_window'] ?? ($ts ? date('g:i A', $ts) : 'Scheduled')),
            'address' => (string) ($r['address'] ?? ''),
            'team'    => (string) ($r['contractor_name'] ?? ($isProvider ? ($r['client_name'] ?? 'Assigned job') : 'Matching pro')),
            'href'    => nu_booking_href($r),
        ];
    }
}

$notes = $isClient ? nu_fixture('notifications') : [];
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isClient) {
    $a = (string) ($_POST['queue_action'] ?? '');
    if ($a === 'defer') {
        $msg = 'Done: you’ve let others go first. You are now #5 on Jordan Mercer’s list (est. 7:50 – 8:20 AM).';
    } elseif ($a === 'window') {
        $msg = 'Request sent: clear my driveway ' . nu_e($_POST['window'] ?? '') . '. Your contractor will confirm in chat.';
    }
}

$iconSprite = nu_asset('public/assets/icons.svg');
$apiUrl = nu_url('public/weather_api.php');
$bookUrl = $isProvider ? nu_url('public/provider_dashboard.php') : nu_url('public/post_task.php');
$bookLabel = $isProvider ? 'Open provider workspace' : 'Book a service';

include_once("../includes/header.php");
?>
<div class="wrap wxcal-page"
      data-wx-api="<?= nu_e($apiUrl) ?>"
      data-icon-sprite="<?= nu_e($iconSprite) ?>"
      data-role="<?= nu_e($role ?: 'guest') ?>">

  <!-- Compact Top Header + City Search -->
  <header class="wxcal-hero">
    <div class="wxcal-hero__left">
      <div class="wxcal-hero__eyebrow">
        <span class="wxcal-live-pill<?= $wx['live'] ? ' is-live' : '' ?>" id="wx-live-badge">
          <span class="wxcal-live-dot"></span>
          <span id="wx-live-text"><?= $wx['live'] ? 'Live Forecast · Open-Meteo' : 'Forecast Preview' ?></span>
        </span>
        <?php if ($isProvider): ?>
          <span class="wxcal-role-pill">Provider Schedule</span>
        <?php elseif ($isClient): ?>
          <span class="wxcal-role-pill">Client Schedule</span>
        <?php endif; ?>
      </div>
      <h1 class="wxcal-hero__title">Weather &amp; Service Calendar</h1>
      <p class="wxcal-hero__sub">
        <?= nu_icon('geo-alt-fill') ?>
        <strong id="wx-city-label"><?= nu_e($wx['city']) ?></strong>
        <span>·</span>
        <span id="wx-now-summary"><?= (int) $wx['now']['temp'] ?>°C <?= nu_e($wx['now']['text']) ?> · <?= nu_e($wx['now']['detail']) ?></span>
      </p>
    </div>

    <div class="wxcal-hero__controls">
      <div class="wxcal-search-wrap">
        <label class="sr-only" for="wx-city-input">Search city</label>
        <div class="wxcal-search">
          <?= nu_icon('search') ?>
          <input id="wx-city-input" class="wxcal-search__in" type="search" placeholder="Search Canadian or US city (e.g. Calgary, Toronto, Seattle)..." autocomplete="off" value="<?= nu_e($wx['city']) ?>">
          <button type="button" class="wxcal-icon-act" id="wx-geo-btn" title="Use my current location" aria-label="Use my current location"><?= nu_icon('compass') ?></button>
          <button type="button" class="wxcal-icon-act" id="wx-refresh-btn" title="Refresh live weather" aria-label="Refresh live weather"><?= nu_icon('arrow-clockwise') ?></button>
        </div>
        <div class="wxcal-suggest" id="wx-suggest" hidden role="listbox" aria-label="City suggestions"></div>
      </div>
      <div class="wxcal-presets" aria-label="Quick Canadian cities">
        <?php foreach (array_slice($presets, 0, 6) as $p): ?>
          <button type="button" class="wxcal-preset<?= strcasecmp($p['city'], $wx['city']) === 0 ? ' is-active' : '' ?>"
                  data-lat="<?= nu_e((string) $p['lat']) ?>"
                  data-lon="<?= nu_e((string) $p['lon']) ?>"
                  data-city="<?= nu_e($p['city']) ?>"><?= nu_e(explode(',', $p['city'])[0]) ?></button>
        <?php endforeach; ?>
      </div>
    </div>
  </header>

  <?php if ($msg): ?>
    <div class="alert alert-success"><?= nu_icon('check-circle-fill') ?> <span><?= $msg ?></span></div>
  <?php endif; ?>

  <!-- Slim 16-Day KPI Ribbon + Weather Alert Banner (keeps calendar above the fold) -->
  <section class="wxcal-ribbon" aria-label="16-day weather summary">
    <div class="wxstat-kpis" id="wx-stat-kpis">
      <div class="wxkpi wxkpi--snow">
        <span class="wxkpi__ic"><?= nu_icon('snow') ?></span>
        <div class="wxkpi__txt">
          <span class="wxkpi__lbl">16-Day Snowfall</span>
          <strong class="wxkpi__val" id="kpi-snow"><?= nu_e((string) $wx['stats']['total_snow_cm']) ?> cm</strong>
          <span class="wxkpi__meta" id="kpi-snow-days"><?= (int) ($wx['stats']['counts']['snow'] ?? 0) ?> snow day<?= ((int) ($wx['stats']['counts']['snow'] ?? 0) === 1 ? '' : 's') ?></span>
        </div>
      </div>
      <div class="wxkpi wxkpi--rain">
        <span class="wxkpi__ic"><?= nu_icon('cloud-rain') ?></span>
        <div class="wxkpi__txt">
          <span class="wxkpi__lbl">16-Day Rainfall</span>
          <strong class="wxkpi__val" id="kpi-rain"><?= nu_e((string) $wx['stats']['total_rain_mm']) ?> mm</strong>
          <span class="wxkpi__meta" id="kpi-rain-days"><?= (int) ($wx['stats']['counts']['rain'] ?? 0) ?> rain day<?= ((int) ($wx['stats']['counts']['rain'] ?? 0) === 1 ? '' : 's') ?></span>
        </div>
      </div>
      <div class="wxkpi wxkpi--temp">
        <span class="wxkpi__ic"><?= nu_icon('thermometer-half') ?></span>
        <div class="wxkpi__txt">
          <span class="wxkpi__lbl">Avg High / Low</span>
          <strong class="wxkpi__val" id="kpi-temp"><?= nu_e((string) $wx['stats']['avg_high']) ?>° / <?= nu_e((string) $wx['stats']['avg_low']) ?>°C</strong>
          <span class="wxkpi__meta" id="kpi-temp-ext">Range <?= (int) ($wx['stats']['coldest']['temp'] ?? 0) ?>° to <?= (int) ($wx['stats']['warmest']['temp'] ?? 0) ?>°C</span>
        </div>
      </div>
      <div class="wxkpi wxkpi--wind">
        <span class="wxkpi__ic"><?= nu_icon('wind') ?></span>
        <div class="wxkpi__txt">
          <span class="wxkpi__lbl">Peak Wind &amp; Chance</span>
          <strong class="wxkpi__val" id="kpi-wind"><?= (int) ($wx['stats']['peak_wind']['kmh'] ?? 0) ?> km/h</strong>
          <span class="wxkpi__meta" id="kpi-prob">Avg precip <?= (int) ($wx['stats']['avg_precip_prob'] ?? 0) ?>%</span>
        </div>
      </div>
    </div>
    <div class="wxstat-alerts" id="wx-stat-alerts"></div>
  </section>

  <!-- Main Workspace: Spacious Calendar Stage + Clean Right Inspector Rail -->
  <div class="wxcal-layout">
    <!-- Left Main Stage: Monthly Calendar + Tabbed Hourly / 16-Day / Breakdown Drawer -->
    <section class="panel2 wxcal-board" aria-label="Interactive weather calendar">
      <div class="wxcal-toolbar">
        <div class="wxcal-toolbar__nav">
          <button type="button" class="btn btn-outline btn-sm" id="cal-prev" aria-label="Previous month"><?= nu_icon('chevron-left') ?></button>
          <h2 class="wxcal-month-title" id="cal-month-label"><?= nu_e(date('F Y')) ?></h2>
          <button type="button" class="btn btn-outline btn-sm" id="cal-next" aria-label="Next month"><?= nu_icon('chevron-right') ?></button>
          <button type="button" class="btn btn-soft btn-sm" id="cal-today">Today</button>
        </div>
        <div class="wxcal-toolbar__right">
          <div class="wxcal-filter" role="group" aria-label="Filter weather condition">
            <button type="button" class="wxfilt is-active" data-filter="all">All</button>
            <button type="button" class="wxfilt" data-filter="snow">Snow</button>
            <button type="button" class="wxfilt" data-filter="rain">Rain</button>
            <button type="button" class="wxfilt" data-filter="sun">Sunny</button>
          </div>
        </div>
      </div>

      <div class="wxcal-weekdays" aria-hidden="true">
        <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
      </div>
      <div class="wxcal-days" id="cal-grid" role="grid" aria-label="Calendar days with weather forecast"></div>

      <!-- Bottom Tabbed Outlook Drawer (Hourly Timeline | 16-Day Trend | Condition Split) -->
      <div class="wxdrawer">
        <div class="wxdrawer__bar">
          <div class="wxcal-filter" role="tablist" aria-label="Forecast view">
            <button type="button" class="wxfilt is-active" role="tab" aria-selected="true" data-wxtab="hourly"><?= nu_icon('clock') ?> Hourly (<span id="wx-hr-daylbl">Today</span>)</button>
            <button type="button" class="wxfilt" role="tab" aria-selected="false" data-wxtab="trend"><?= nu_icon('graph-up') ?> 16-Day Trend</button>
            <button type="button" class="wxfilt" role="tab" aria-selected="false" data-wxtab="split"><?= nu_icon('bar-chart-line') ?> Breakdown</button>
          </div>
          <span class="wxtrend__hint" id="wx-stat-window">16-day live forecast · <?= nu_e($wx['city']) ?></span>
        </div>

        <!-- Pane 1: Full-width 12-slot Hourly Forecast (fits natively across the wide stage!) -->
        <div class="wxdrawer__pane" data-wxpane="hourly" id="det-hourly-wrap">
          <div class="wxday-hourly" id="det-hourly"></div>
        </div>

        <!-- Pane 2: 16-Day Temperature & Precipitation Trend -->
        <div class="wxdrawer__pane" data-wxpane="trend" hidden>
          <div class="wxtrend__bars" id="wx-trend-bars"></div>
        </div>

        <!-- Pane 3: 16-Day Condition Distribution -->
        <div class="wxdrawer__pane" data-wxpane="split" hidden>
          <div class="wxstat-dist__bar" id="wx-dist-bar" role="img" aria-label="Condition distribution across forecast days"></div>
          <div class="wxstat-dist__pills" id="wx-dist-pills"></div>
        </div>
      </div>
    </section>

    <!-- Right Sticky Inspector Rail: Selected Day Snapshot + Services -->
    <aside class="wxcal-side">
      <section class="panel2 wxday-detail" id="wx-day-detail" aria-live="polite">
        <div class="wxday-detail__head">
          <div class="wxday-detail__titlewrap">
            <span class="wxday-detail__kicker" id="det-kicker">Today’s Forecast</span>
            <h2 class="wxday-detail__title" id="det-date-title"><?= nu_e(date('l, M j')) ?></h2>
          </div>
          <span class="wxday-detail__badge" id="det-badge"><?= nu_icon($wx['now']['icon']) ?> <span><?= nu_e($wx['now']['text']) ?></span></span>
        </div>

        <div class="wxday-detail__metrics" id="det-metrics"></div>

        <div class="wxday-events-wrap">
          <h3 class="wxday-subh"><?= nu_icon('calendar-check') ?> <?= $isProvider ? 'Assigned Jobs' : 'Services on This Day' ?></h3>
          <div class="wxday-events" id="det-events"></div>
          <div class="mt-3" id="det-cta-wrap">
            <?php if ($isProvider): ?>
              <a class="btn btn-primary btn-sm btn-block" id="det-action-btn" href="<?= nu_e(nu_url('public/provider_dashboard.php')) ?>"><?= nu_icon('calendar-check') ?> Plan schedule &amp; open jobs</a>
            <?php else: ?>
              <a class="btn btn-primary btn-sm btn-block" id="det-action-btn" data-base-href="<?= nu_e(nu_url('public/post_task.php')) ?>" href="<?= nu_e(nu_url('public/post_task.php')) ?>"><?= nu_icon('snow') ?> Book snow removal</a>
            <?php endif; ?>
          </div>
        </div>
      </section>

      <?php if (nu_is_staff() && is_file(__DIR__ . '/../includes/marketplace/view.php')): require_once("../includes/marketplace/view.php"); ?>
      <section class="panel2">
        <h2 class="panel2__h"><?= nu_icon('bell') ?> Staff · Weather Alert</h2>
        <?= mk_form('weather_reminder', [], 'class="mk-form"', 'calendar.php') ?>
          <label>Audience
            <select class="input" name="audience">
              <option value="both">Clients &amp; Providers</option>
              <option value="client">Clients only</option>
              <option value="provider">Providers only</option>
            </select>
          </label>
          <input type="hidden" name="forecast_date" id="adm-rem-date" value="<?= nu_e($wx['days'][0]['date'] ?? date('Y-m-d')) ?>">
          <input type="hidden" name="area" id="adm-rem-area" value="<?= nu_e($wx['city']) ?>">
          <label class="mt-2">Title
            <input class="input" name="title" id="adm-rem-title" maxlength="160" value="Snowfall Alert: Book Snow Removal Ahead" required>
          </label>
          <label class="mt-2">Message
            <textarea class="input" name="body" id="adm-rem-body" rows="2" maxlength="400" required>Snowfall is expected in <?= nu_e($wx['city']) ?>. Clients: book snow removal early. Providers: check the live weather calendar to plan your schedule.</textarea>
          </label>
          <button class="btn btn-primary btn-sm btn-block mt-3" type="submit"><?= nu_icon('bell') ?> Send weather alert</button>
        </form>
      </section>
      <?php endif; ?>

      <!-- Upcoming Services -->
      <section class="panel2">
        <h2 class="panel2__h">
          <?= nu_icon('calendar-event') ?>
          <?= $isProvider ? 'Upcoming Assigned Jobs' : 'Upcoming Services' ?>
        </h2>
        <?php if (!$loggedIn): ?>
          <div class="wxcal-guest-box">
            <p>Sign in to sync your bookings, snow-clearing contracts, and routes directly onto this calendar.</p>
            <div class="row-flex mt-3" style="gap:8px">
              <a class="btn btn-primary btn-sm" href="<?= nu_e(nu_url('public/register.php')) ?>">Create account</a>
              <a class="btn btn-outline btn-sm" href="<?= nu_e(nu_url('public/login.php?next=' . rawurlencode('public/calendar.php'))) ?>">Sign in</a>
            </div>
          </div>
        <?php elseif (empty($events)): ?>
          <div class="wxcal-guest-box">
            <p><?= $isProvider ? 'No upcoming assigned jobs yet. Browse open jobs near you.' : 'No upcoming services booked yet. Pick any date on the calendar to schedule ahead.' ?></p>
            <a class="btn btn-primary btn-sm btn-block mt-3" href="<?= nu_e($bookUrl) ?>"><?= nu_icon('plus-lg') ?> <?= nu_e($bookLabel) ?></a>
          </div>
        <?php else: ?>
          <div class="agenda">
            <?php foreach (array_slice($events, 0, 5) as $ev): $ts = strtotime($ev['date']); ?>
              <a class="agenda__item" href="<?= nu_e($ev['href']) ?>">
                <span class="agenda__date"><small><?= $ts ? date('D', $ts) : '' ?></small><b><?= $ts ? date('j', $ts) : '' ?></b></span>
                <span style="flex:1;min-width:0">
                  <span class="brow__t" style="display:block"><?= nu_e($ev['title']) ?></span>
                  <span class="brow__s" style="display:block"><?= nu_e($ev['window']) ?> · <?= nu_e($ev['team']) ?></span>
                </span>
                <?= nu_booking_chip($ev['status']) ?>
              </a>
            <?php endforeach; ?>
          </div>
          <div class="row-flex mt-3" style="gap:8px">
            <a class="btn btn-primary btn-sm" style="flex:1" href="<?= nu_e($bookUrl) ?>"><?= nu_icon('plus-lg') ?> <?= nu_e($bookLabel) ?></a>
            <?php if ($isProvider): ?>
              <a class="btn btn-outline btn-sm" href="<?= nu_e(nu_url('public/provider_route.php')) ?>"><?= nu_icon('geo-alt') ?> Route</a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </section>

      <?php if ($isClient && !empty($notes)): ?>
      <section class="panel2">
        <h2 class="panel2__h"><?= nu_icon('bell') ?> Snow-Day Queue</h2>
        <?php foreach ($notes as $n): ?>
          <div class="notif notif--<?= nu_e($n['type']) ?>">
            <span class="notif__ic"><?= nu_icon($n['icon']) ?></span>
            <div style="flex:1;min-width:0">
              <div class="row-flex" style="gap:8px;flex-wrap:nowrap">
                <p class="notif__t"><?= nu_e($n['title']) ?></p>
                <span class="notif__time"><?= nu_e($n['time']) ?></span>
              </div>
              <p class="notif__x"><?= nu_e($n['text']) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </section>
      <?php endif; ?>
    </aside>
  </div>
</div>

<script id="wx-initial-data" type="application/json"><?= json_encode([
    'weather' => $wx,
    'events'  => $events,
    'today'   => $wx['days'][0]['date'] ?? date('Y-m-d'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>

<script>
(function () {
  var root = document.querySelector('.wxcal-page');
  var dataEl = document.getElementById('wx-initial-data');
  if (!root || !dataEl) return;

  var state = JSON.parse(dataEl.textContent || '{}');
  var wx = state.weather;
  var events = state.events || [];
  var apiUrl = root.getAttribute('data-wx-api');
  var sprite = root.getAttribute('data-icon-sprite');

  var todayStr = (wx && wx.days && wx.days[0]) ? wx.days[0].date : state.today;
  var selectedDate = todayStr;
  var activeFilter = 'all';

  var todayParts = todayStr.split('-').map(Number);
  var viewYear = todayParts[0];
  var viewMonth = todayParts[1] - 1;

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function ic(name, cls) {
    return '<svg class="ic ' + (cls || '') + '" aria-hidden="true" focusable="false"><use href="' + sprite + '#' + esc(name) + '"></use></svg>';
  }

  function fmtDateNice(iso) {
    var p = iso.split('-').map(Number);
    var d = new Date(p[0], p[1] - 1, p[2]);
    return d.toLocaleDateString('en-CA', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
  }

  function fmtShortDate(iso) {
    var p = iso.split('-').map(Number);
    var d = new Date(p[0], p[1] - 1, p[2]);
    return d.toLocaleDateString('en-CA', { month: 'short', day: 'numeric' });
  }

  function wxByDate() {
    var map = {};
    (wx.days || []).forEach(function (d) { map[d.date] = d; });
    return map;
  }

  function eventsByDate() {
    var map = {};
    events.forEach(function (ev) {
      if (!map[ev.date]) map[ev.date] = [];
      map[ev.date].push(ev);
    });
    return map;
  }

  // Bottom drawer tabs (Hourly | 16-Day Trend | Breakdown)
  document.querySelectorAll('[data-wxtab]').forEach(function (tab) {
    tab.addEventListener('click', function () {
      var target = tab.getAttribute('data-wxtab');
      document.querySelectorAll('[data-wxtab]').forEach(function (t) {
        var on = t === tab;
        t.classList.toggle('is-active', on);
        t.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      document.querySelectorAll('[data-wxpane]').forEach(function (p) {
        p.hidden = p.getAttribute('data-wxpane') !== target;
      });
    });
  });

  function renderHeader() {
    var badge = document.getElementById('wx-live-badge');
    var badgeText = document.getElementById('wx-live-text');
    badge.classList.toggle('is-live', !!wx.live);
    badgeText.textContent = wx.live ? 'Live Forecast · ' + (wx.source || 'Open-Meteo') : 'Forecast Preview';

    document.getElementById('wx-city-label').textContent = wx.city;
    document.getElementById('wx-now-summary').textContent =
      wx.now.temp + '°C ' + wx.now.text + ' · ' + wx.now.detail;
    document.getElementById('wx-city-input').value = wx.city;
    document.getElementById('wx-stat-window').textContent =
      (wx.stats.window_days || 16) + '-day live forecast · ' + wx.city;

    document.querySelectorAll('.wxcal-preset').forEach(function (btn) {
      btn.classList.toggle('is-active', btn.getAttribute('data-city').toLowerCase() === wx.city.toLowerCase());
    });
  }

  function renderStats() {
    var st = wx.stats || {};
    var c = st.counts || {};
    var total = Math.max(1, st.window_days || (wx.days ? wx.days.length : 1));

    document.getElementById('kpi-snow').textContent = (st.total_snow_cm || 0) + ' cm';
    document.getElementById('kpi-snow-days').textContent = (c.snow || 0) + ' snow day' + ((c.snow || 0) === 1 ? '' : 's');
    document.getElementById('kpi-rain').textContent = (st.total_rain_mm || 0) + ' mm';
    document.getElementById('kpi-rain-days').textContent = (c.rain || 0) + ' rain day' + ((c.rain || 0) === 1 ? '' : 's');
    document.getElementById('kpi-temp').textContent = (st.avg_high || 0) + '° / ' + (st.avg_low || 0) + '°C';
    document.getElementById('kpi-temp-ext').textContent =
      'Low ' + (st.coldest ? st.coldest.temp + '°' : '—') +
      ' · High ' + (st.warmest ? st.warmest.temp + '°' : '—');
    document.getElementById('kpi-wind').textContent = (st.peak_wind ? st.peak_wind.kmh : 0) + ' km/h';
    document.getElementById('kpi-prob').textContent = 'Avg precip ' + (st.avg_precip_prob || 0) + '%';

    var cats = [
      { key: 'sun',    label: 'Sunshine',      icon: 'sun-fill',   n: c.sun || 0 },
      { key: 'partly', label: 'Partly Cloudy', icon: 'cloud-sun',  n: c.partly || 0 },
      { key: 'cloud',  label: 'Cloudy',        icon: 'cloud',      n: c.cloud || 0 },
      { key: 'rain',   label: 'Rain',          icon: 'cloud-rain', n: c.rain || 0 },
      { key: 'snow',   label: 'Snowfall',      icon: 'snow',       n: c.snow || 0 }
    ];

    var barHtml = '';
    var pillsHtml = '';
    cats.forEach(function (item) {
      var pct = Math.round((item.n / total) * 100);
      if (item.n > 0) {
        barHtml += '<span class="wxdist-seg wxdist-seg--' + item.key + '" style="width:' + pct + '%" title="' + item.label + ': ' + item.n + ' days (' + pct + '%)"></span>';
      }
      pillsHtml += '<span class="wxdist-pill wxdist-pill--' + item.key + '">' +
        ic(item.icon) + ' <b>' + item.n + '</b> ' + item.label + ' <small>(' + pct + '%)</small></span>';
    });
    document.getElementById('wx-dist-bar').innerHTML = barHtml;
    document.getElementById('wx-dist-pills').innerHTML = pillsHtml;

    var alertsEl = document.getElementById('wx-stat-alerts');
    var snowAlerts = st.snow_alert_days || [];
    var rainAlerts = st.rain_alert_days || [];
    var alertHtml = '';
    if (snowAlerts.length > 0) {
      var list = snowAlerts.slice(0, 4).map(function (a) {
        return '<button type="button" class="wxalert-chip" data-jump-date="' + a.date + '">' +
          fmtShortDate(a.date) + (a.snow_cm > 0 ? ' · ' + a.snow_cm + ' cm' : ' · ' + a.prob + '%') + '</button>';
      }).join('');
      alertHtml += '<div class="wxalert wxalert--snow">' + ic('exclamation-triangle-fill') +
        '<div><strong>Snowfall Alert (' + snowAlerts.length + ' day' + (snowAlerts.length === 1 ? '' : 's') + '):</strong> ' +
        'Plan snow clearing ahead for ' + list + '</div></div>';
    }
    if (rainAlerts.length > 0) {
      var rlist = rainAlerts.slice(0, 4).map(function (a) {
        return '<button type="button" class="wxalert-chip" data-jump-date="' + a.date + '">' +
          fmtShortDate(a.date) + (a.rain_mm > 0 ? ' · ' + a.rain_mm + ' mm' : ' · ' + a.prob + '%') + '</button>';
      }).join('');
      alertHtml += '<div class="wxalert wxalert--rain">' + ic('droplet-fill') +
        '<div><strong>Rain Outlook (' + rainAlerts.length + ' day' + (rainAlerts.length === 1 ? '' : 's') + '):</strong> ' +
        rlist + '</div></div>';
    }
    alertsEl.innerHTML = alertHtml;
    alertsEl.hidden = !alertHtml;

    alertsEl.querySelectorAll('[data-jump-date]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        selectDate(btn.getAttribute('data-jump-date'), true);
      });
    });
  }

  function renderCalendar() {
    var monthDate = new Date(viewYear, viewMonth, 1);
    document.getElementById('cal-month-label').textContent =
      monthDate.toLocaleDateString('en-CA', { month: 'long', year: 'numeric' });

    var firstDow = monthDate.getDay();
    var daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
    var prevMonthDays = new Date(viewYear, viewMonth, 0).getDate();

    var wxMap = wxByDate();
    var evMap = eventsByDate();
    var cells = [];

    for (var i = firstDow - 1; i >= 0; i--) {
      cells.push({ date: new Date(viewYear, viewMonth - 1, prevMonthDays - i), outside: true });
    }
    for (var d = 1; d <= daysInMonth; d++) {
      cells.push({ date: new Date(viewYear, viewMonth, d), outside: false });
    }
    while (cells.length % 7 !== 0) {
      var nextIdx = cells.length - (firstDow + daysInMonth) + 1;
      cells.push({ date: new Date(viewYear, viewMonth + 1, nextIdx), outside: true });
    }

    var html = cells.map(function (cell) {
      var y = cell.date.getFullYear();
      var m = String(cell.date.getMonth() + 1).padStart(2, '0');
      var dayNum = String(cell.date.getDate()).padStart(2, '0');
      var iso = y + '-' + m + '-' + dayNum;
      var w = wxMap[iso];
      var evs = evMap[iso] || [];
      var isToday = (iso === todayStr);
      var isSelected = (iso === selectedDate);
      var dimmed = false;
      if (activeFilter !== 'all') {
        if (!w) dimmed = true;
        else if (activeFilter === 'snow' && w.cat !== 'snow') dimmed = true;
        else if (activeFilter === 'rain' && w.cat !== 'rain') dimmed = true;
        else if (activeFilter === 'sun' && w.cat !== 'sun' && w.cat !== 'partly') dimmed = true;
      }

      var cls = ['wxcell'];
      if (cell.outside) cls.push('is-outside');
      if (isToday) cls.push('is-today');
      if (isSelected) cls.push('is-selected');
      if (w) cls.push('wxcell--' + w.cat);
      if (dimmed) cls.push('is-dimmed');

      var wxHtml = '';
      if (w) {
        var precipChip = '';
        if (w.snow_cm > 0) precipChip = '<span class="wxcell__precip wxcell__precip--snow">' + w.snow_cm + ' cm</span>';
        else if (w.rain_mm > 0) precipChip = '<span class="wxcell__precip wxcell__precip--rain">' + w.rain_mm + ' mm</span>';

        wxHtml =
          '<div class="wxcell__wx">' +
            '<span class="wxcell__ic">' + ic(w.icon) + '</span>' +
            '<span class="wxcell__cond">' + esc(w.short) + '</span>' +
          '</div>' +
          '<div class="wxcell__temps"><b>' + w.hi + '°</b><span>' + w.lo + '°</span>' + precipChip + '</div>';
      } else {
        wxHtml = '<div class="wxcell__empty">—</div>';
      }

      var evHtml = '';
      if (evs.length > 0) {
        evHtml = '<div class="wxcell__evs">' + evs.slice(0, 2).map(function (ev) {
          return '<span class="wxcell__ev" title="' + esc(ev.title) + '">' + esc(ev.title) + '</span>';
        }).join('') + (evs.length > 2 ? '<span class="wxcell__evmore">+' + (evs.length - 2) + '</span>' : '') + '</div>';
      }

      return '<button type="button" class="' + cls.join(' ') + '" data-date="' + iso + '" role="gridcell" aria-selected="' + (isSelected ? 'true' : 'false') + '">' +
        '<div class="wxcell__top"><span class="wxcell__num">' + cell.date.getDate() + '</span>' + (isToday ? '<span class="wxcell__today">Today</span>' : '') + '</div>' +
        wxHtml + evHtml +
      '</button>';
    }).join('');

    var grid = document.getElementById('cal-grid');
    grid.innerHTML = html;
    grid.querySelectorAll('.wxcell').forEach(function (btn) {
      btn.addEventListener('click', function () {
        selectDate(btn.getAttribute('data-date'), false);
      });
    });
  }

  function renderTrend() {
    var days = wx.days || [];
    if (!days.length) return;
    var maxPrecip = Math.max(5, ...days.map(function (d) { return Math.max(d.snow_cm || 0, d.rain_mm || 0); }));
    var html = days.map(function (d) {
      var val = d.snow_cm > 0 ? d.snow_cm : (d.rain_mm > 0 ? d.rain_mm : 0);
      var pct = val > 0 ? Math.max(14, Math.round((val / maxPrecip) * 100)) : 6;
      var barCls = d.snow_cm > 0 ? 'is-snow' : (d.rain_mm > 0 ? 'is-rain' : 'is-dry');
      var sel = d.date === selectedDate ? ' is-selected' : '';
      return '<button type="button" class="wxtrend__col' + sel + '" data-date="' + d.date + '" title="' + esc(d.date + ': ' + d.label + ' ' + d.hi + '°/' + d.lo + '°') + '">' +
        '<span class="wxtrend__hi">' + d.hi + '°</span>' +
        '<span class="wxtrend__barwrap"><span class="wxtrend__bar ' + barCls + '" style="height:' + pct + '%"></span></span>' +
        '<span class="wxtrend__ic">' + ic(d.icon) + '</span>' +
        '<span class="wxtrend__day">' + esc(d.date.slice(8)) + '</span>' +
      '</button>';
    }).join('');
    var el = document.getElementById('wx-trend-bars');
    el.innerHTML = html;
    el.querySelectorAll('.wxtrend__col').forEach(function (btn) {
      btn.addEventListener('click', function () {
        selectDate(btn.getAttribute('data-date'), true);
      });
    });
  }

  function renderDayDetail() {
    var wxMap = wxByDate();
    var evMap = eventsByDate();
    var w = wxMap[selectedDate];
    var evs = evMap[selectedDate] || [];

    document.getElementById('det-kicker').textContent = selectedDate === todayStr ? 'Today’s Forecast' : 'Selected Day';
    document.getElementById('det-date-title').textContent = fmtDateNice(selectedDate);
    var hrLbl = document.getElementById('wx-hr-daylbl');
    if (hrLbl) hrLbl.textContent = selectedDate === todayStr ? 'Today' : fmtShortDate(selectedDate);

    var badgeEl = document.getElementById('det-badge');
    var metricsEl = document.getElementById('det-metrics');
    var hourlyEl = document.getElementById('det-hourly');

    if (w) {
      badgeEl.className = 'wxday-detail__badge wxday-detail__badge--' + w.cat;
      badgeEl.innerHTML = ic(w.icon) + ' <span>' + esc(w.short || w.label) + '</span>';

      metricsEl.innerHTML =
        '<div class="wxm"><span>High / Low</span><strong>' + w.hi + '° / ' + w.lo + '°C</strong></div>' +
        '<div class="wxm"><span>Precip</span><strong>' + w.prob + '%</strong></div>' +
        '<div class="wxm"><span>Snowfall</span><strong>' + (w.snow_cm || 0) + ' cm</strong></div>' +
        '<div class="wxm"><span>Rainfall</span><strong>' + (w.rain_mm || 0) + ' mm</strong></div>' +
        '<div class="wxm"><span>Wind</span><strong>' + w.wind + ' km/h</strong></div>' +
        '<div class="wxm"><span>Sun</span><strong>' + esc((w.sunrise || '—') + '–' + (w.sunset || '—')) + '</strong></div>';

      var hrs = w.hourly || [];
      if (hrs.length > 0) {
        var step = hrs.filter(function (_, idx) { return idx % 2 === 0; });
        hourlyEl.innerHTML = step.map(function (h) {
          var amt = h.snow > 0 ? (h.snow + 'cm') : (h.rain > 0 ? (h.rain + 'mm') : (h.prob + '%'));
          return '<div class="wxhr wxhr--' + h.cat + '">' +
            '<span class="wxhr__t">' + esc(h.time) + '</span>' +
            '<span class="wxhr__ic">' + ic(h.icon) + '</span>' +
            '<strong class="wxhr__temp">' + h.temp + '°</strong>' +
            '<span class="wxhr__p">' + esc(amt) + '</span>' +
          '</div>';
        }).join('');
      } else {
        hourlyEl.innerHTML = '<p class="wxday-none">Hourly breakdown is unavailable for this date.</p>';
      }
    } else {
      badgeEl.className = 'wxday-detail__badge';
      badgeEl.innerHTML = ic('calendar3') + ' <span>16+ days out</span>';
      metricsEl.innerHTML = '<p class="wxday-none" style="grid-column:1/-1">Live forecasts cover the next 16 days. Select a highlighted date on the calendar.</p>';
      hourlyEl.innerHTML = '<p class="wxday-none">Select a date within the next 16 days to view hourly temperatures and snow/rain probabilities.</p>';
    }

    var evEl = document.getElementById('det-events');
    if (evs.length > 0) {
      evEl.innerHTML = evs.map(function (ev) {
        return '<a class="wxev-card" href="' + esc(ev.href) + '">' +
          '<div><strong>' + esc(ev.title) + '</strong><span>' + esc(ev.window + ' · ' + ev.team) + '</span></div>' +
          '<span class="wxev-status">' + esc(ev.status) + '</span></a>';
      }).join('');
    } else {
      evEl.innerHTML = '<p class="wxday-none">No services scheduled on ' + esc(fmtShortDate(selectedDate)) + '.</p>';
    }

    var actBtn = document.getElementById('det-action-btn');
    if (actBtn && actBtn.getAttribute('data-base-href')) {
      actBtn.setAttribute('href', actBtn.getAttribute('data-base-href') + '?date=' + encodeURIComponent(selectedDate));
      if (w && w.snow) {
        actBtn.innerHTML = ic('snow') + ' Book snow clearing · ' + fmtShortDate(selectedDate) + (w.snow_cm > 0 ? ' (' + w.snow_cm + ' cm)' : '');
      } else {
        actBtn.innerHTML = ic('plus-lg') + ' Book snow clearing · ' + fmtShortDate(selectedDate);
      }
    }
    var admDate = document.getElementById('adm-rem-date');
    var admArea = document.getElementById('adm-rem-area');
    if (admDate) admDate.value = selectedDate;
    if (admArea) admArea.value = wx.city;
  }

  function selectDate(iso, jumpMonth) {
    selectedDate = iso;
    if (jumpMonth) {
      var p = iso.split('-').map(Number);
      viewYear = p[0];
      viewMonth = p[1] - 1;
    }
    renderCalendar();
    renderTrend();
    renderDayDetail();
  }

  function renderAll() {
    renderHeader();
    renderStats();
    renderCalendar();
    renderTrend();
    renderDayDetail();
  }

  async function loadWeather(params) {
    root.classList.add('is-loading');
    try {
      var qs = new URLSearchParams(params);
      var res = await fetch(apiUrl + '?' + qs.toString(), { headers: { 'Accept': 'application/json' } });
      var data = await res.json();
      if (data && data.ok && data.weather) {
        wx = data.weather;
        todayStr = (wx.days && wx.days[0]) ? wx.days[0].date : todayStr;
        if (!wxByDate()[selectedDate]) {
          selectedDate = todayStr;
        }
        try {
          localStorage.setItem('nuahn-wx-loc-v2', JSON.stringify({ lat: wx.lat, lon: wx.lon, city: wx.city }));
          localStorage.removeItem('nuahn-wx-loc');
        } catch (_) {}
        if (data.season && window.nuahnSyncWeatherSeason) {
          window.nuahnSyncWeatherSeason(data.season);
        }
        renderAll();
      }
    } catch (e) {
      console.error('Weather fetch failed:', e);
    } finally {
      root.classList.remove('is-loading');
    }
  }

  document.getElementById('cal-prev').addEventListener('click', function () {
    viewMonth--;
    if (viewMonth < 0) { viewMonth = 11; viewYear--; }
    renderCalendar();
  });
  document.getElementById('cal-next').addEventListener('click', function () {
    viewMonth++;
    if (viewMonth > 11) { viewMonth = 0; viewYear++; }
    renderCalendar();
  });
  document.getElementById('cal-today').addEventListener('click', function () {
    selectDate(todayStr, true);
  });

  document.querySelectorAll('[data-filter]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      activeFilter = btn.getAttribute('data-filter');
      document.querySelectorAll('[data-filter]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
      renderCalendar();
    });
  });

  document.querySelectorAll('.wxcal-preset').forEach(function (btn) {
    btn.addEventListener('click', function () {
      loadWeather({
        lat: btn.getAttribute('data-lat'),
        lon: btn.getAttribute('data-lon'),
        city: btn.getAttribute('data-city')
      });
    });
  });

  document.getElementById('wx-refresh-btn').addEventListener('click', function () {
    loadWeather({ lat: wx.lat, lon: wx.lon, city: wx.city, refresh: '1' });
  });

  document.getElementById('wx-geo-btn').addEventListener('click', function () {
    if (!navigator.geolocation) return;
    navigator.geolocation.getCurrentPosition(function (pos) {
      loadWeather({
        lat: pos.coords.latitude.toFixed(4),
        lon: pos.coords.longitude.toFixed(4),
        city: 'My Location'
      });
    });
  });

  var input = document.getElementById('wx-city-input');
  var suggestBox = document.getElementById('wx-suggest');
  var debounceTimer = null;

  input.addEventListener('input', function () {
    var q = input.value.trim();
    clearTimeout(debounceTimer);
    if (q.length < 2) { suggestBox.hidden = true; return; }
    debounceTimer = setTimeout(async function () {
      try {
        var res = await fetch(apiUrl + '?suggest=' + encodeURIComponent(q));
        var data = await res.json();
        var list = (data && data.results) || [];
        if (!list.length) { suggestBox.hidden = true; return; }
        suggestBox.innerHTML = list.map(function (item) {
          return '<button type="button" class="wxcal-suggest__item" data-lat="' + item.lat + '" data-lon="' + item.lon + '" data-city="' + esc(item.city) + '">' +
            ic('geo-alt') + ' <span>' + esc(item.city) + '</span></button>';
        }).join('');
        suggestBox.hidden = false;
        suggestBox.querySelectorAll('.wxcal-suggest__item').forEach(function (el) {
          el.addEventListener('click', function () {
            suggestBox.hidden = true;
            loadWeather({
              lat: el.getAttribute('data-lat'),
              lon: el.getAttribute('data-lon'),
              city: el.getAttribute('data-city')
            });
          });
        });
      } catch (_) {}
    }, 220);
  });

  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      suggestBox.hidden = true;
      var q = input.value.trim();
      if (q) loadWeather({ q: q });
    }
  });

  document.addEventListener('click', function (e) {
    if (!e.target.closest('.wxcal-search-wrap')) suggestBox.hidden = true;
  });

  if (!window.location.search) {
    try {
      var saved = JSON.parse(localStorage.getItem('nuahn-wx-loc-v2') || 'null');
      if (saved && saved.lat && saved.lon && saved.city && saved.city !== wx.city) {
        loadWeather({ lat: saved.lat, lon: saved.lon, city: saved.city });
      }
    } catch (_) {}
  }

  renderAll();
})();
</script>

<?php include_once("../includes/footer.php"); ?>
