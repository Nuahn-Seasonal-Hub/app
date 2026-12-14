<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// public/plans.php: Clean, compact 2-tier overview — General (automatic Basic access on signup) & Premium
// (scheduled/recurring contracts). Premium snow contract setup opens its own dedicated page (public/premium_snow.php).
require_once("../config/init.php");
require_once("../includes/marketplace/config.php");
$logged = isset($_SESSION['user_id']);
$isProvider = $logged && isRole('provider');
$inClientWs = $logged && isRole('client');
include_once("../includes/header.php");
?>
<?php if ($inClientWs): nu_workspace_open('client', 'plans'); endif; ?>
<div class="pl" id="plans">
  <div class="pl-head">
    <div class="nu-inner-hero__eyebrow">MEMBERSHIP &amp; CONTRACTS &middot; <span data-season-label><?= nu_e(strtoupper((string) ($GLOBALS['nuSeason'] ?? 'winter'))) ?></span></div>
    <h1>Simple access. <span style="color:var(--accent)">Premium</span> when you want it.</h1>
    <p>Everyone who signs up automatically gets <strong>General (Basic)</strong> marketplace access — no plan to pick. Upgrade to <strong>Premium</strong> for scheduled, recurring contracts without re-posting jobs.</p>
  </div>

  <!-- 2-Tier Overview: General (automatic) vs Premium -->
  <div class="pl-grid">
    <section class="pl-card">
      <span class="pl-ic"><?= nu_icon('lightning-charge-fill') ?></span>
      <p class="pl-tag">General · Automatic on signup</p>
      <h2>Included for every user</h2>
      <ul class="pl-list">
        <li><?= nu_icon('check-lg') ?>Automatically Basic on signup — no separate Basic plan to select</li>
        <li><?= nu_icon('check-lg') ?>Post individual jobs anytime across live services</li>
        <li><?= nu_icon('check-lg') ?>Receive competitive bids within 10–30 minutes based on job value</li>
        <li><?= nu_icon('check-lg') ?>Compare offers, check ratings, and pick your preferred provider</li>
        <li><?= nu_icon('check-lg') ?>Funds held safely until you approve before/after photos</li>
      </ul>
      <a class="btn btn-outline btn-lg btn-block" href="<?= nu_e(nu_url('public/post_task.php')) ?>">Post an individual job <?= nu_icon('arrow-right') ?></a>
    </section>

    <section class="pl-card pl-card--prem">
      <span class="pl-ic"><?= nu_icon('arrow-repeat') ?></span>
      <p class="pl-tag">Premium · Scheduled &amp; recurring</p>
      <h2>Hands-free seasonal &amp; monthly care</h2>
      <ul class="pl-list">
        <li><?= nu_icon('check-lg') ?><span><strong>Snow Removal:</strong> 2-month, 3-month, or Full Winter season contracts</span></li>
        <li><?= nu_icon('check-lg') ?><span><strong>Business properties:</strong> Supported right inside Premium (no separate commercial division)</span></li>
        <li><?= nu_icon('check-lg') ?><span><strong>Mobile Mechanic:</strong> <a href="<?= nu_e(nu_url('public/mechanics.php')) ?>" style="color:inherit;text-decoration:underline">Once- or twice-monthly scheduled maintenance</a></span></li>
        <li><?= nu_icon('check-lg') ?><span><strong>Mobile Car Wash:</strong> <a href="<?= nu_e(nu_book_url('car-wash')) ?>" style="color:inherit;text-decoration:underline">Once- or twice-monthly scheduled car wash</a></span></li>
        <li><?= nu_icon('check-lg') ?><span>No need to repeatedly post jobs whenever it snows or service is due</span></li>
      </ul>
      <a class="btn btn-primary btn-lg btn-block" href="<?= nu_e(nu_url('public/premium_snow.php')) ?>">Set up Premium snow contract <?= nu_icon('arrow-right') ?></a>
    </section>
  </div>

  <!-- Compact summary notes (keeps Plans page short & scannable) -->
  <div class="pl-rules">
    <div>
      <h3>Value-based bidding windows</h3>
      <p>30 min under $100 · 20 min ($100–$249) · 15 min ($250–$499) · 10 min ($500+) so higher-value jobs match faster.</p>
    </div>
    <div>
      <h3>Residential &amp; Business Premium</h3>
      <p>Homes and businesses (apartments, group homes, plazas, restaurants, gas stations &amp; motels) are configured on the <a href="<?= nu_e(nu_url('public/premium_snow.php')) ?>">Premium snow contract page</a>.</p>
    </div>
    <div>
      <h3>Scheduled vehicle care</h3>
      <p>Book recurring monthly or twice-monthly visits for <a href="<?= nu_e(nu_url('public/mechanics.php')) ?>">Mobile Mechanics</a> and <a href="<?= nu_e(nu_book_url('car-wash')) ?>">Mobile Car Wash</a>.</p>
    </div>
    <div>
      <h3>Premium Service Providers</h3>
      <p>Vetted pros can opt in to recurring &amp; business contracts (<?= (int) MK_COMMISSION_PCT ?>% general · <?= (int) MK_PREMIUM_COMMISSION_PCT ?>% Premium sample rate). <a href="<?= nu_e($isProvider ? nu_url('public/contractor_setup.php') : nu_url('public/provider_onboarding.php')) ?>"><?= $isProvider ? 'Manage status' : 'Become a provider' ?> &rarr;</a></p>
    </div>
  </div>
</div>
<?php if ($inClientWs): nu_workspace_close(); endif; ?>
<?php include_once("../includes/footer.php"); ?>
