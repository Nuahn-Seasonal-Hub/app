<?php
// includes/service_hero.php — Shared sculpted framed hero banner + standard seasonal CTA card for all service pages.
// Expects $svHero (array from fixtures/services.php), optional $svHeroSlug (string), and optional $svHeroLocked (bool).
if (empty($svHero) || !is_array($svHero)) { return; }
$svHeroLocked = !empty($svHeroLocked);

// Resolve service slug cleanly
$resolvedSlug = isset($svHeroSlug) && is_string($svHeroSlug) && $svHeroSlug !== ''
    ? $svHeroSlug
    : (isset($slug) && is_string($slug) && $slug !== '' ? $slug : '');
if ($resolvedSlug === '') {
    $heroKey = (string) ($svHero['hero'] ?? '');
    $resolvedSlug = strpos($heroKey, 'svc-') === 0 ? substr($heroKey, 4) : 'snow-removal';
}

$svCtaMap = [
    'snow-removal' => [
        'title'         => 'Post a snow clearing job',
        'sub'           => 'Five quick steps to describe your property and target budget. Verified local snow pros send offers.',
        'btn'           => 'Post snow job',
        'url'           => nu_url('public/post_task.php'),
        'provider_link' => 'Sign up to clear snow',
    ],
    'mobile-mechanics' => [
        'title'         => 'Post a mobile mechanic job',
        'sub'           => 'Describe your vehicle issue and location. Vetted local mechanics send transparent upfront quotes.',
        'btn'           => 'Post mechanic job',
        'url'           => nu_url('public/mechanic_request.php'),
        'provider_link' => 'Sign up as a mechanic',
    ],
    'fall-cleanup' => [
        'title'         => 'Post a fall cleanup job',
        'sub'           => 'Describe your yard and cleanup needs. Verified local pros send offers for bagging or haul-away.',
        'btn'           => 'Post cleanup job',
        'url'           => nu_url('public/post_task.php'),
        'provider_link' => 'Sign up for fall cleanup',
    ],
    'lawn-mowing' => [
        'title'         => 'Post a lawn care job',
        'sub'           => 'Share your yard size and schedule. Vetted local lawn pros send competitive offers.',
        'btn'           => 'Post lawn job',
        'url'           => nu_url('public/post_task.php'),
        'provider_link' => 'Sign up for lawn care',
    ],
    'car-wash' => [
        'title'         => 'Post a car detailing job',
        'sub'           => 'Tell us your vehicle and wash package. Vetted mobile detailers come right to your driveway.',
        'btn'           => 'Post detailing job',
        'url'           => nu_url('public/post_task.php'),
        'provider_link' => 'Sign up to detail cars',
    ],
    'garbage-bin-cleaning' => [
        'title'         => 'Post a bin cleaning job',
        'sub'           => 'Share your bin count and collection day. Vetted local pros wash and sanitize right at your curb.',
        'btn'           => 'Post bin clean job',
        'url'           => nu_url('public/post_task.php'),
        'provider_link' => 'Sign up to clean bins',
    ],
];
$svCta = $svCtaMap[$resolvedSlug] ?? [
    'title'         => 'Post a ' . strtolower((string) ($svHero['short'] ?? 'service')) . ' job',
    'sub'           => 'Describe your property and needs. Verified local pros send offers directly to you.',
    'btn'           => 'Post a job',
    'url'           => nu_url('public/post_task.php'),
    'provider_link' => 'Sign up as a provider',
];

$svIsLogged   = isset($_SESSION['user_id']);
$svIsClient   = $svIsLogged && function_exists('isRole') && isRole('client');
$svIsProvider = $svIsLogged && function_exists('isRole') && isRole('provider');
$svShowPost   = !$svIsLogged || $svIsClient; // Guests & Clients see Post button; Providers & Staff do not
$svShowProv   = !$svIsLogged;                // Only Guests see the "Sign up as a provider" link
$svPostHref   = !empty($svCtaAnchor) ? (string) $svCtaAnchor : $svCta['url'];
$svProvHref   = nu_url('public/register_provider.php');
?>
<div class="wrap nu-v4-wrap nu-v4-wrap--sub">
  <div class="nu-v4-frame nu-v4-frame--sub">
    <section class="sv-hero">
      <?= nu_photo($svHero['hero'], $svHero['alt'], ['widths' => [640, 1024, 1600], 'sizes' => '(max-width: 900px) 100vw, 1200px', 'ratio' => 16 / 6, 'eager' => true, 'class' => 'sv-hero__img']) ?>
      <div class="sv-hero__in">
<?php if ($svHeroLocked || !empty($svHero['eyebrow'])): ?>
        <div class="sv-hero__meta">
<?php if ($svHeroLocked): ?>
          <?= nu_soon_chip() ?>
<?php endif; ?>
<?php if (!empty($svHero['eyebrow'])): ?>
          <span class="sv-eyebrow"><?= !empty($svHero['eyebrow_icon']) ? nu_icon($svHero['eyebrow_icon']) : '' ?><?= nu_e($svHero['eyebrow']) ?></span>
<?php endif; ?>
        </div>
<?php endif; ?>
        <h1><?= nu_e($svHero['headline']) ?></h1>
        <p class="sv-lead"><?= nu_e($svHero['lead']) ?></p>
<?php if (!empty($svHero['perks'])): ?>
        <ul class="sv-perks">
<?php foreach ($svHero['perks'] as $pk): ?>
          <li><?= nu_icon($pk[0]) ?><span><?= nu_e($pk[1]) ?></span></li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
      </div>
    </section>
  </div>
</div>

<!-- Standard Seasonal Action Card (carries seasonal sky + snow/petals/birds/maple leaves effect) -->
<div class="wrap nu-sv-cta-wrap">
  <section class="nu-sv-cta-band" aria-label="<?= nu_e($svCta['title']) ?>">
    <div class="nu-sv-cta-band__copy">
      <h2 class="nu-sv-cta-band__title"><?= nu_e($svCta['title']) ?></h2>
      <p class="nu-sv-cta-band__sub"><?= nu_e($svCta['sub']) ?></p>
    </div>
<?php if ($svShowPost || $svShowProv): ?>
    <div class="nu-sv-cta-band__actions">
<?php if ($svShowProv): ?>
      <a class="nu-sv-cta-band__link" href="<?= nu_e($svProvHref) ?>"><?= nu_e($svCta['provider_link']) ?></a>
<?php endif; ?>
<?php if ($svShowPost): ?>
      <a class="nu-cta-pill nu-sv-cta-band__btn" href="<?= nu_e($svPostHref) ?>">
        <span><?= nu_e($svCta['btn']) ?></span>
        <span class="nu-cta-pill__ic"><?= nu_lucide('arrow-right', 14) ?></span>
      </a>
<?php endif; ?>
    </div>
<?php endif; ?>
  </section>
</div>
