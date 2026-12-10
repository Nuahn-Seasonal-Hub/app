<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// public/premium_snow.php: Dedicated step-by-step page for setting up a Premium Snow Removal Contract
// (Residential 2-month / 3-month / Full Winter contracts & Business properties accommodated under Premium).
require_once("../config/init.php");
require_once("../includes/marketplace/core.php");
require_once("../includes/onboarding.php");

$m = nu_fixture('marketplace');
$sn = $m['snow'];
$signedIn = isset($_SESSION['user_id']);
$isClient = $signedIn && isRole('client');
$wrongRole = $signedIn && !$isClient;

$prefillAddr = trim((string) ($_GET['address'] ?? ''));
if ($prefillAddr === '' && $isClient) {
    $u = ob_user_get(mk_uid());
    $pd = ob_prof_data($u);
    $savedParts = array_filter([trim((string) ($pd['city'] ?? '')), trim((string) ($pd['postal_code'] ?? ''))]);
    if ($savedParts) {
        $prefillAddr = implode(', ', $savedParts);
    } elseif (!empty($u['location'])) {
        $prefillAddr = trim(str_replace('·', ',', (string) $u['location']));
    }
}

$durations = mk_snow_contract_durations();
$bizTypes = mk_business_property_types();
$prefillDur = isset($durations[$_GET['duration'] ?? '']) ? $_GET['duration'] : 'full_winter';
$prefillBiz = !empty($_GET['business']);
$prefillBizType = isset($bizTypes[$_GET['business_type'] ?? '']) ? $_GET['business_type'] : '';
$prefillBizOther = trim((string) ($_GET['business_other'] ?? ''));
$prefillBizAreas = trim((string) ($_GET['business_areas'] ?? ''));

$cfg = [
    'sizes' => array_map(fn($s) => ['lo' => $s['lo'], 'hi' => $s['hi'], 'sq' => $s['per_sqft'] ?? null], $sn['sizes']),
    'walk' => array_map(fn($w) => [$w[1], $w[2]], $sn['walk']),
    'steps' => array_values($sn['steps'])[0],
    'ice' => [$sn['ice']['lo'], $sn['ice']['hi']],
    'disc' => $sn['seasonal_discount'],
    'pickup' => $sn['pickup'],
    'boostMax' => $sn['boost_max'],
    'trigger' => $sn['trigger_cm'],
    'bidTiers' => mk_bid_tiers(),
];
$next = rawurlencode('public/premium_snow.php?draft=1');
$wizSteps = [
    1 => ['Contract Plan',  'Duration & property'],
    2 => ['Location',       'Property address'],
    3 => ['Clearing Scope', 'Areas & add-ons'],
    4 => ['Budget & Post',  'Confirm contract'],
];
include_once("../includes/header.php");
?>
<main class="screen pt pt--wiz">
  <p class="crumbs"><a href="<?= nu_e(nu_url('public/plans.php')) ?>">Plans</a> / Premium Snow Contract</p>
  <div class="screen__head">
    <div>
      <h1>Set up Premium snow contract</h1>
      <p>Scheduled clearing after qualifying snowfalls (<?= (int) $sn['trigger_cm'] ?> cm+) — no need to re-post jobs every time it snows.</p>
    </div>
  </div>

  <?php if ($wrongRole): ?>
  <p class="of-posted" role="status"><?= nu_icon('info-circle') ?> <span>You are signed in as <b><?= nu_e(isRole('provider') ? 'a contractor' : 'staff') ?></b>. Setting up a snow contract needs a client account.</span></p>
  <?php endif; ?>

  <div class="alert alert-success" id="psRestored" hidden role="status">
    <?= nu_icon('check-circle-fill') ?> <span><b>Welcome back!</b> Your Premium snow contract draft is restored. Review your budget below and submit to local Premium providers.</span>
  </div>

  <div class="pt-wiz">
    <!-- Left Stepper Rail + Live Estimate Summary -->
    <aside class="pt-wiz__rail" aria-label="Contract steps">
      <div class="sv-card pt-rail-card">
        <div class="pt-rail__mob">
          <span class="pt-rail__stepcount" data-step-count>Step 1 of 4</span>
          <b data-step-title>Contract Plan</b>
          <div class="ob-progress" aria-hidden="true"><span data-step-bar style="width:25%"></span></div>
        </div>
        <ol class="pt-rail" id="psRail">
<?php foreach ($wizSteps as $snNum => [$snLbl, $snSub]): ?>
          <li class="<?= $snNum === 1 ? 'is-active' : '' ?>" data-rail-step="<?= $snNum ?>">
            <button type="button" class="pt-rail__btn" data-jump="<?= $snNum ?>">
              <span class="pt-rail__dot"><?= $snNum ?></span>
              <span><b><?= nu_e($snLbl) ?></b><small><?= nu_e($snSub) ?></small></span>
            </button>
          </li>
<?php endforeach; ?>
        </ol>
      </div>

      <div class="sv-card pt-rail-est" aria-live="polite">
        <small>Estimated per-visit range</small>
        <strong data-est>$50–$80</strong>
        <span data-planline>per visit · every <?= (int) $sn['trigger_cm'] ?> cm snowfall</span>
        <p class="pt-rail-est__note"><?= nu_icon('lock-fill') ?> Nothing is charged when you post. Funds are held only after you accept a provider’s offer.</p>
      </div>
    </aside>

    <!-- Active Step Card (one compact card per step — never drops down long) -->
    <div class="pt-wiz__main">
      <form class="pt-form" id="psForm" method="post" action="<?= nu_e(nu_url('actions/marketplace.php')) ?>" data-pt='<?= nu_e(json_encode($cfg)) ?>' data-signed="<?= $isClient ? '1' : '0' ?>" novalidate>
        <?= mk_csrf_field() ?>
        <input type="hidden" name="do" value="snow_post">
        <input type="hidden" name="plan" value="seasonal">
        <input type="hidden" name="is_business" id="psIsBiz" value="<?= $prefillBiz ? '1' : '' ?>">

        <!-- STEP 1: Contract Duration & Residential vs Business -->
        <section class="sv-card pt-sec pt-pane" data-pt-step="1">
          <h2 class="pt-h"><span class="pt-n">1</span> Choose your Premium contract</h2>
          <p class="mk-sub" style="margin-bottom:var(--s4)">Select whether this contract is for a residential home or a business property, then pick your contract length.</p>

          <p class="label" style="margin-bottom:var(--s2)">Property category</p>
          <div class="mk-opts mk-opts--2" role="radiogroup" aria-label="Property category" style="margin-bottom:var(--s5)">
            <label class="mk-opt">
              <input type="radio" name="prop_kind" value="residential"<?= !$prefillBiz ? ' checked' : '' ?>>
              <span><?= nu_icon('house') ?><b>Residential home</b><small>Driveways, front &amp; side walkways, steps</small></span>
            </label>
            <label class="mk-opt">
              <input type="radio" name="prop_kind" value="business"<?= $prefillBiz ? ' checked' : '' ?>>
              <span><?= nu_icon('building') ?><b>Business property</b><small>Group homes, apartments, plazas, restaurants &amp; more</small></span>
            </label>
          </div>

          <p class="label" style="margin-bottom:var(--s2)">Contract duration</p>
          <div class="mk-opts mk-opts--3" role="radiogroup" aria-label="Contract duration">
<?php foreach ($durations as $dk => $du): ?>
            <label class="mk-opt">
              <input type="radio" name="plan_duration" value="<?= nu_e($dk) ?>"<?= $dk === $prefillDur ? ' checked' : '' ?>>
              <span><?= nu_icon('calendar-check') ?><b><?= nu_e($du['label']) ?></b><small><?= nu_e($du['sub']) ?></small></span>
            </label>
<?php endforeach; ?>
          </div>

          <div class="pt-wiz__nav">
            <a class="btn btn-outline btn-lg" href="<?= nu_e(nu_url('public/plans.php')) ?>">Back to Plans</a>
            <button class="btn btn-primary btn-lg" type="button" data-pt-next="2">Continue to location <?= nu_icon('arrow-right') ?></button>
          </div>
        </section>

        <!-- STEP 2: Property Location -->
        <section class="sv-card pt-sec pt-pane" data-pt-step="2" hidden>
          <h2 class="pt-h"><span class="pt-n">2</span> Where is the property?</h2>
          <p class="mk-sub" style="margin-bottom:var(--s4)">Enter the street address or position the map pin so nearby Premium providers can review your contract accurately.</p>
          <?= nu_map_picker(['name' => 'loc', 'address' => $prefillAddr, 'label' => 'Property address']) ?>
          <div class="pt-wiz__nav">
            <button class="btn btn-outline btn-lg" type="button" data-pt-prev="1">Back</button>
            <button class="btn btn-primary btn-lg" type="button" data-pt-next="3">Continue to clearing scope <?= nu_icon('arrow-right') ?></button>
          </div>
        </section>

        <!-- STEP 3: Clearing Scope (Residential OR Business — clean swap, no dropdown bloat) -->
        <section class="sv-card pt-sec pt-pane" data-pt-step="3" hidden>
          <h2 class="pt-h"><span class="pt-n">3</span> <span data-scope-heading><?= $prefillBiz ? 'Business clearing details' : 'Driveway, walkways &amp; ice' ?></span></h2>

          <!-- Residential Scope -->
          <div id="psResScope"<?= $prefillBiz ? ' hidden' : '' ?>>
            <p class="mk-sub" style="margin-bottom:var(--s4)">Choose your driveway size and any walkways or ice melt to include on each scheduled visit.</p>
            <div class="mk-opts mk-opts--3" role="radiogroup" aria-label="Driveway size" style="margin-bottom:var(--s4)">
<?php foreach ($sn['sizes'] as $k => $s): ?>
              <label class="mk-opt"><input type="radio" name="size" value="<?= nu_e($k) ?>" <?= $k === 'standard' ? 'checked' : '' ?>><span><?= nu_icon($s['icon']) ?><b><?= nu_e($s['label']) ?></b><small><?= nu_e($s['sub']) ?></small></span></label>
<?php endforeach; ?>
            </div>
            <div class="mk-opts mk-opts--3" role="radiogroup" aria-label="Walkways">
<?php foreach ($sn['walk'] as $k => $w): ?>
              <label class="mk-opt"><input type="radio" name="walk" value="<?= nu_e($k) ?>" <?= $k === 'front' ? 'checked' : '' ?>><span><b><?= nu_e($w[0]) ?></b><small><?= $w[1] ? '+$' . $w[1] . '–' . $w[2] : 'Driveway only' ?></small></span></label>
<?php endforeach; ?>
            </div>
          </div>

          <!-- Business Scope -->
          <div id="psBizScope"<?= $prefillBiz ? '' : ' hidden' ?>>
            <p class="mk-sub" style="margin-bottom:var(--s4)">Select your business property type and describe the parking bays, entrances, or walkways to clear. Premium service providers apply based on capacity and availability.</p>
            <div class="fld-row">
              <label class="fld" for="psBizType">
                <span class="label">Business property type</span>
                <select class="input" id="psBizType" name="business_type">
                  <option value="">Select property type…</option>
<?php foreach ($bizTypes as $bk => $bl): ?>
                  <option value="<?= nu_e($bk) ?>"<?= $bk === $prefillBizType ? ' selected' : '' ?>><?= nu_e($bl) ?></option>
<?php endforeach; ?>
                </select>
              </label>
              <label class="fld" id="psBizOtherWrap"<?= $prefillBizType === 'other' ? '' : ' hidden' ?>>
                <span class="label">Specify your property</span>
                <input class="input" type="text" id="psBizOther" name="business_other" maxlength="120" value="<?= nu_e($prefillBizOther) ?>" placeholder="e.g. Clinic lot, church walkway…">
              </label>
            </div>
            <label class="fld" for="psBizAreas" style="margin-top:var(--s3)">
              <span class="label">Areas to clear</span>
              <textarea class="input" id="psBizAreas" name="business_areas" rows="2" maxlength="500" placeholder="e.g. Main customer parking lot, front entrance walkway, loading bay…"><?= nu_e($prefillBizAreas) ?></textarea>
            </label>
            <p class="soonp-err" id="psBizErr" role="alert" hidden style="margin-top:var(--s2)">Please select your business property type to continue.</p>
          </div>

          <div style="margin-top:var(--s3)">
            <label class="mk-check"><input type="checkbox" name="steps" value="1" checked><span><b>Steps and stairs</b><small>Cleared and brushed down. +$<?= array_values($sn['steps'])[0][0] ?>–<?= array_values($sn['steps'])[0][1] ?></small></span></label>
            <label class="mk-check"><input type="checkbox" name="ice" value="1" checked><span><b>Ice melt add-on</b><small><?= nu_e($sn['ice']['label']) ?>. +$<?= $sn['ice']['lo'] ?>–<?= $sn['ice']['hi'] ?></small></span></label>
          </div>

          <label class="field mt-4" for="ps-notes">
            <span class="label">Special instructions <small class="ob-sub-inline">(optional)</small></span>
            <textarea class="input" id="ps-notes" name="notes" rows="2" placeholder="Gate code, snow pile area, business opening hours..."></textarea>
          </label>

          <div class="pt-wiz__nav">
            <button class="btn btn-outline btn-lg" type="button" data-pt-prev="2">Back</button>
            <button class="btn btn-primary btn-lg" type="button" data-pt-next="4">Continue to budget <?= nu_icon('arrow-right') ?></button>
          </div>
        </section>

        <!-- STEP 4: Target Budget, Boost & Submit -->
        <section class="sv-card pt-sec pt-budget pt-pane" data-pt-step="4" hidden>
          <h2 class="pt-h"><span class="pt-n">4</span> Target per-visit budget</h2>

          <div class="pt-recap" id="psRecap">
            <div><small>Property</small><b data-recap-addr>—</b></div>
            <div><small>Scope</small><b data-recap-scope>Standard driveway</b></div>
            <div><small>Contract</small><b data-recap-plan>Full winter season</b></div>
          </div>

          <p class="pt-sugg">Suggested per-visit rate (includes Premium seasonal discount): <b data-range>$50–$80</b></p>
          <div class="pt-money">
            <button class="pt-step" type="button" data-bd="-5" aria-label="Lower budget by 5 dollars"><?= nu_icon('dash-lg') ?></button>
            <label class="pt-money__in"><span>$</span><input id="budget" name="budget" type="number" inputmode="numeric" min="10" max="5000" value="50" aria-label="Target budget in dollars"></label>
            <button class="pt-step" type="button" data-bd="5" aria-label="Raise budget by 5 dollars"><?= nu_icon('plus-lg') ?></button>
          </div>
          <p class="pt-hint" data-hint></p>

          <div class="pt-boost">
            <div class="pt-boost__top"><span class="pt-boost__t"><?= nu_icon('rocket-takeoff-fill') ?> Priority boost</span><b data-boosttotal>$50</b></div>
            <p class="pt-boost__s">Optional boost to highlight your contract first to nearby Premium service providers.</p>
            <input class="pt-range" type="range" name="boost" id="boost" min="0" max="<?= (int) $sn['boost_max'] ?>" step="1" value="0" aria-label="Boost amount in dollars" aria-describedby="boostOut">
            <div class="pt-range__l"><span>No boost</span><span>+$<?= (int) $sn['boost_max'] ?></span></div>
            <div class="pt-pick" id="boostOut" role="status">
              <span class="pt-pick__ic"><?= nu_icon('stopwatch') ?></span>
              <span><small>Bidding window · <strong data-bidwin>30 min</strong> (shorter for higher-value contracts)</small><b data-pick>Around 35 min</b></span>
              <span class="pt-meter" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>
            </div>
          </div>

          <div class="pt-wiz__nav mt-4">
            <button class="btn btn-outline btn-lg" type="button" data-pt-prev="3">Back</button>
            <button class="btn btn-primary btn-lg" type="button" id="postBtn" data-signed="<?= $isClient ? '1' : '0' ?>"<?= $wrongRole ? ' disabled' : '' ?>><?= nu_icon('send-fill') ?> <?= $isClient ? 'Submit Premium contract' : 'Sign in or sign up to submit' ?></button>
          </div>

          <div class="mt-4"><?= nu_trust_note('held') ?></div>
        </section>
      </form>
    </div>
  </div>

  <dialog class="msheet" id="signSheet" aria-labelledby="signT">
    <div class="msheet__in">
      <button class="msheet__x" type="button" data-close aria-label="Close"><?= nu_icon('x-lg') ?></button>
      <span class="msheet__ic"><?= nu_icon('person-circle') ?></span>
      <h2 id="signT">Finish submitting your contract</h2>
      <p>Your contract duration, address, scope, and budget are saved. Create a free account or sign in and you’ll return right here to submit in one tap.</p>
      <div class="msheet__sum"><span data-sum-line>Premium snow contract</span><b data-sum-est></b></div>
      <a class="btn btn-primary btn-block" href="<?= nu_e(nu_url('public/register.php')) ?>?next=<?= $next ?>">Create free account <?= nu_icon('arrow-right') ?></a>
      <a class="btn btn-outline btn-block" href="<?= nu_e(nu_url('public/login.php')) ?>?next=<?= $next ?>">Already have an account? Sign in</a>
      <p class="msheet__fine"><?= nu_icon('lock-fill') ?> Nothing is charged when you submit. Funds are held only after you accept an offer.</p>
    </div>
  </dialog>
</main>
<script src="<?= nu_e(nu_asset('public/assets/map-picker.js')) ?>" defer></script>
<script>
(function () {
  var f = document.getElementById('psForm'), C = JSON.parse(f.dataset.pt), $ = function (s) { return f.querySelector(s); };
  var bd = $('#budget'), boost = $('#boost'), notes = $('#ps-notes'), key = 'nuahn.premSnowDraft';
  var panes = Array.from(f.querySelectorAll('.pt-pane'));
  var railItems = Array.from(document.querySelectorAll('#psRail li'));
  var stepTitles = { 1: 'Contract Plan', 2: 'Location', 3: 'Clearing Scope', 4: 'Budget & Post' };
  var step = 1, maxReached = 1, touched = false, last = 0;

  function val(n) { var e = f.querySelector('[name=' + n + ']:checked'); return e ? e.value : ''; }
  function isBiz() { return val('prop_kind') === 'business'; }

  function est() {
    var sizeKey = isBiz() ? 'extra_large' : (val('size') || 'standard');
    var s = C.sizes[sizeKey] || C.sizes.standard;
    var lo = s.lo, hi = s.hi;
    var w = C.walk[isBiz() ? 'full' : (val('walk') || 'front')] || [0, 0];
    lo += w[0]; hi += w[1];
    if (f.steps.checked) { lo += C.steps[0]; hi += C.steps[1]; }
    if (f.ice.checked) { lo += C.ice[0]; hi += C.ice[1]; }
    lo *= (1 - C.disc); hi *= (1 - C.disc);
    return [Math.round(lo / 5) * 5, Math.round(hi / 5) * 5];
  }

  function render() {
    var biz = isBiz();
    $('#psIsBiz').value = biz ? '1' : '';
    $('#psResScope').hidden = biz;
    $('#psBizScope').hidden = !biz;
    var sh = $('[data-scope-heading]');
    if (sh) sh.textContent = biz ? 'Business clearing details' : 'Driveway, walkways & ice';
    var bizSel = $('#psBizType'), bizOth = $('#psBizOtherWrap');
    if (bizOth && bizSel) bizOth.hidden = bizSel.value !== 'other';
    if (biz) {
      var xl = f.querySelector('[name=size][value=extra_large]');
      if (xl) xl.checked = true;
    }

    var r = est(), mid = (r[0] + r[1]) / 2;
    if (!touched) bd.value = Math.round(mid * 0.88 / 5) * 5;
    var b = parseInt(bd.value, 10) || 0, bo = parseInt(boost.value, 10) || 0, tot = b + bo;
    $('[data-range]').textContent = '$' + r[0] + '–$' + r[1];
    document.querySelectorAll('[data-est]').forEach(function (el) { el.textContent = '$' + r[0] + '–$' + r[1]; });
    $('[data-boosttotal]').textContent = '$' + tot + (bo ? ' (' + b + ' + ' + bo + ')' : '');

    var ratio = tot / mid, t = C.pickup[C.pickup.length - 1], idx = C.pickup.length - 1;
    for (var i = 0; i < C.pickup.length; i++) if (ratio < C.pickup[i][0]) { t = C.pickup[i]; idx = i; break; }
    $('[data-pick]').textContent = t[1];
    var m = $('.pt-meter'); m.className = 'pt-meter is-' + t[2]; m.querySelectorAll('i').forEach(function (e, j) { e.classList.toggle('on', j <= idx); });
    var h = $('[data-hint]');
    h.textContent = b < r[0] * 0.8 ? 'Below typical seasonal rates. Raise it or add a boost for faster provider offers.' : (b > r[1] ? 'Strong offer — Premium providers should respond quickly.' : 'Inside the typical seasonal range.');
    h.className = 'pt-hint' + (b < r[0] * 0.8 ? ' is-low' : '');

    var bidMin = 10;
    if (C.bidTiers) {
      for (var bi = 0; bi < C.bidTiers.length; bi++) {
        if (C.bidTiers[bi].max === null || tot <= C.bidTiers[bi].max) { bidMin = C.bidTiers[bi].minutes; break; }
      }
    }
    var bw = $('[data-bidwin]');
    if (bw) bw.textContent = bidMin + ' min';

    $('[data-recap-addr]').textContent = f.loc_address.value.trim() || 'Add address on Step 2';
    var durEl = f.querySelector('[name=plan_duration]:checked');
    var durLbl = durEl ? durEl.parentNode.querySelector('b').textContent : 'Seasonal contract';
    if (biz) {
      var btText = bizSel && bizSel.selectedIndex > 0 ? bizSel.options[bizSel.selectedIndex].text : 'Business property';
      if (bizSel && bizSel.value === 'other' && $('#psBizOther').value.trim()) btText = $('#psBizOther').value.trim();
      $('[data-recap-scope]').textContent = btText + (f.ice.checked ? ' · Ice melt' : '');
      $('[data-recap-plan]').textContent = 'Business Premium · ' + durLbl;
    } else {
      var sizeLbl = f.querySelector('[name=size]:checked').parentNode.querySelector('b').textContent;
      var walkLbl = f.querySelector('[name=walk]:checked').parentNode.querySelector('b').textContent;
      $('[data-recap-scope]').textContent = sizeLbl + ' · ' + walkLbl + (f.steps.checked ? ' · Steps' : '') + (f.ice.checked ? ' · Ice melt' : '');
      $('[data-recap-plan]').textContent = 'Residential · ' + durLbl;
    }

    last = tot;
    save();
  }

  function showStep(n) {
    step = Math.max(1, Math.min(4, n));
    if (step > maxReached) maxReached = step;
    panes.forEach(function (p) { p.hidden = Number(p.dataset.ptStep) !== step; });
    railItems.forEach(function (li) {
      var k = Number(li.dataset.railStep);
      li.classList.toggle('is-active', k === step);
      li.classList.toggle('is-done', k < step);
    });
    var sc = document.querySelector('[data-step-count]');
    var st = document.querySelector('[data-step-title]');
    var sb = document.querySelector('[data-step-bar]');
    if (sc) sc.textContent = 'Step ' + step + ' of 4';
    if (st) st.textContent = stepTitles[step] || '';
    if (sb) sb.style.width = (step * 25) + '%';
    save();
    window.scrollTo({ top: Math.max(0, document.querySelector('.pt-wiz').offsetTop - 90), behavior: 'smooth' });
  }

  function validateLocation() {
    var a = f.loc_address.value.trim();
    if (a.length < 5) {
      f.loc_address.focus();
      f.loc_address.setAttribute('aria-invalid', 'true');
      var txt = $('[data-mp-text]');
      if (txt) txt.textContent = 'Enter the property address (or use your location) to continue.';
      return false;
    }
    f.loc_address.removeAttribute('aria-invalid');
    return true;
  }

  function validateScope() {
    var err = $('#psBizErr');
    if (!isBiz()) { if (err) err.hidden = true; return true; }
    var sel = $('#psBizType'), oth = $('#psBizOther');
    if (!sel.value) {
      if (err) { err.textContent = 'Please select your business property type to continue.'; err.hidden = false; }
      sel.focus();
      return false;
    }
    if (sel.value === 'other' && !oth.value.trim()) {
      if (err) { err.textContent = 'Please specify your business property to continue.'; err.hidden = false; }
      oth.focus();
      return false;
    }
    if (err) err.hidden = true;
    return true;
  }

  function save() {
    try {
      sessionStorage.setItem(key, JSON.stringify({
        prop_kind: val('prop_kind'), plan_duration: val('plan_duration'),
        size: val('size'), walk: val('walk'),
        steps: f.steps.checked, ice: f.ice.checked,
        business_type: $('#psBizType').value,
        business_other: $('#psBizOther').value,
        business_areas: $('#psBizAreas').value,
        budget: bd.value, boost: boost.value,
        addr: f.loc_address.value,
        notes: notes ? notes.value : '',
        touched: touched, step: step
      }));
    } catch (e) {}
  }

  var restored = false;
  function load() {
    try {
      var d = JSON.parse(sessionStorage.getItem(key) || 'null');
      if (!d) return;
      ['prop_kind', 'plan_duration', 'size', 'walk'].forEach(function (n) {
        if (!d[n]) return;
        var e = f.querySelector('[name=' + n + '][value="' + d[n] + '"]');
        if (e) e.checked = true;
      });
      f.steps.checked = !!d.steps;
      f.ice.checked = !!d.ice;
      if (d.business_type) $('#psBizType').value = d.business_type;
      if (d.business_other) $('#psBizOther').value = d.business_other;
      if (d.business_areas) $('#psBizAreas').value = d.business_areas;
      if (d.addr && (!f.loc_address.value || /draft=1/.test(location.search))) f.loc_address.value = d.addr;
      boost.value = d.boost || 0;
      if (notes && d.notes) notes.value = d.notes;
      touched = !!d.touched;
      if (touched && d.budget) bd.value = d.budget;
      restored = true;
    } catch (e) {}
  }

  load();
  try {
    var qs = new URLSearchParams(location.search);
    if (qs.get('duration')) {
      var de = f.querySelector('[name=plan_duration][value="' + qs.get('duration') + '"]');
      if (de) de.checked = true;
    }
    if (qs.get('business') === '1') {
      var be = f.querySelector('[name=prop_kind][value="business"]');
      if (be) be.checked = true;
    }
    if (qs.get('draft') === '1' && restored) {
      maxReached = 4;
      step = 4;
      if (f.dataset.signed === '1') {
        var rb = document.getElementById('psRestored');
        if (rb) rb.hidden = false;
      }
    }
  } catch (e) {}

  render();
  showStep(step);

  f.querySelectorAll('[data-pt-next]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var nextStep = Number(btn.dataset.ptNext);
      if (step === 2 && !validateLocation()) return;
      if (step === 3 && !validateScope()) return;
      showStep(nextStep);
    });
  });
  f.querySelectorAll('[data-pt-prev]').forEach(function (btn) {
    btn.addEventListener('click', function () { showStep(Number(btn.dataset.ptPrev)); });
  });
  document.querySelectorAll('[data-jump]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = Number(btn.dataset.jump);
      if (target > 2 && !validateLocation()) { showStep(2); return; }
      if (target > 3 && !validateScope()) { showStep(3); return; }
      showStep(target);
    });
  });

  f.addEventListener('change', function (e) {
    if (e.target === bd) touched = true;
    if (e.target.name === 'prop_kind') touched = false;
    render();
  });
  f.addEventListener('input', function (e) {
    if (e.target === bd) touched = true;
    if (e.target === boost || e.target === bd || e.target === notes || e.target === f.loc_address || e.target.id === 'psBizOther') render();
  });
  f.addEventListener('mp:change', render);
  f.querySelectorAll('[data-bd]').forEach(function (b) {
    b.addEventListener('click', function () {
      touched = true;
      bd.value = Math.max(10, (parseInt(bd.value, 10) || 0) + parseInt(b.dataset.bd, 10));
      render();
    });
  });

  var sheet = document.getElementById('signSheet'), btn = document.getElementById('postBtn');
  btn.addEventListener('click', function () {
    if (!validateLocation()) { showStep(2); return; }
    if (!validateScope()) { showStep(3); return; }
    save();
    if (btn.dataset.signed === '1') { f.submit(); return; }
    var r = est();
    var durLbl = f.querySelector('[name=plan_duration]:checked').parentNode.querySelector('b').textContent;
    sheet.querySelector('[data-sum-line]').textContent = durLbl + ' · $' + last + '/visit';
    sheet.querySelector('[data-sum-est]').textContent = '$' + r[0] + '–$' + r[1];
    if (sheet.showModal) sheet.showModal(); else sheet.setAttribute('open', '');
  });
  sheet.querySelector('[data-close]').addEventListener('click', function () { sheet.close ? sheet.close() : sheet.removeAttribute('open'); });
  sheet.addEventListener('click', function (e) { if (e.target === sheet) sheet.close(); });
  f.addEventListener('submit', function () { try { sessionStorage.removeItem(key); } catch (e) {} });
}());
</script>
<?php include_once("../includes/footer.php"); ?>
