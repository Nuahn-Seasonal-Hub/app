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

<div class="wrap lhero-shell">
  <section class="lhero lhero--sculpted">
    <picture class="lhero__img">
      <source media="(max-width: 640px)" type="image/avif" srcset="<?= nu_e($hp('hero-winter-house-m-480.avif') . ' 480w, ' . $hp('hero-winter-house-m-800.avif') . ' 800w') ?>" sizes="100vw">
      <source media="(max-width: 640px)" type="image/webp" srcset="<?= nu_e($hp('hero-winter-house-m-480.webp') . ' 480w, ' . $hp('hero-winter-house-m-800.webp') . ' 800w') ?>" sizes="100vw">
      <source type="image/avif" srcset="<?= nu_e($hp('hero-winter-house-768.avif') . ' 768w, ' . $hp('hero-winter-house-1280.avif') . ' 1280w, ' . $hp('hero-winter-house-1920.avif') . ' 1920w') ?>" sizes="100vw">
      <source type="image/webp" srcset="<?= nu_e($hp('hero-winter-house-768.webp') . ' 768w, ' . $hp('hero-winter-house-1280.webp') . ' 1280w, ' . $hp('hero-winter-house-1920.webp') . ' 1920w') ?>" sizes="100vw">
      <img src="<?= nu_e($hp('hero-winter-house-1920.jpg')) ?>" alt="Snowy suburban street with two-storey homes after a fresh snowfall" width="1920" height="800" fetchpriority="high" decoding="async">
    </picture>
    <div class="lhero__grid">
      <div class="lhero__copy">
        <div class="lhero__eyebrow enter">EVERY SEASON &middot; ONE TRUSTED HUB</div>
        <h1 class="lhero__title enter">Every season.<br>Trusted local pros.<br><em>One hub.</em></h1>
        <p class="lhero__lead enter" style="--i:1">A trusted marketplace connecting homeowners with vetted local independent pros.<br>Winter snow removal and mobile mechanics launch first, end of November 2026.</p>
        <div class="lhero__actions enter" style="--i:2">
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

      <div class="lhero__spot enter" style="--i:2">
        <a class="nu-spot-card" href="<?= nu_e(nu_url('public/calendar.php')) ?>">
          <div class="nu-spot-card__top">
            <div>
              <span class="nu-pill">Live Weather</span>
              <div class="nu-spot-card__title"><?= nu_e($weather['city'] ?? 'Edmonton, AB') ?></div>
              <div class="nu-spot-card__sub"><?= nu_lucide('cloud-sun', 14) ?> <?= isset($weather['temp']) ? nu_e($weather['temp'] . '°C · ' . ($weather['label'] ?? 'Forecast ready')) : 'Seasonal forecast ready' ?></div>
            </div>
            <span class="nu-spot-card__go" aria-hidden="true"><?= nu_lucide('arrow-right', 15) ?></span>
          </div>
          <div class="nu-spot-card__foot">
            <span>Snow Removal &amp; Mechanics</span>
            <span class="nu-spot-card__rate"><?= nu_lucide('badge-check', 14) ?> Vetted Pros</span>
          </div>
        </a>
      </div>
    </div>
  </section>

  <form class="addr addr--float enter" style="--i:3" action="#services" method="get" role="search">
    <label class="addr__field">
      <?= nu_lucide('map-pin', 17) ?>
      <span class="sr-only">Service address</span>
      <input type="text" name="address" value="<?= nu_e($addr) ?>" placeholder="Enter your service address (e.g. Edmonton, AB)" autocomplete="street-address">
    </label>
    <button class="btn btn-primary btn-lg" type="submit"><?= nu_lucide('search', 16) ?> Find services</button>
  </form>
</div>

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
