<?php
// includes/service_hero.php — Shared sculpted 360px framed hero banner for all service pages.
// Expects $svHero (array from fixtures/services.php) and optional $svHeroLocked (bool).
if (empty($svHero) || !is_array($svHero)) { return; }
$svHeroLocked = !empty($svHeroLocked);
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
