<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// public/pay.php: card step for the escrow hold. Only used when real card payments are configured (Stripe keys present).
// Card details are typed into Stripe's hosted Payment Element and go straight to Stripe; this page and our database only
// ever see the PaymentIntent id. On return (or by webhook) the hold is confirmed and the job moves on.
// With no keys the sandbox provider holds funds instantly and this page just forwards to the job.
require_once __DIR__ . '/../config/init.php';
requireLogin('client');
require_once __DIR__ . '/../includes/marketplace/bootstrap.php';

$taskId = (int) ($_GET['task'] ?? 0);
$a = mk_task_access($taskId);
if (!$a || $a[1] !== 'client') { http_response_code(404); echo 'Not found'; exit; }
$t = $a[0];
$pay = mk_payment($taskId);
$track = nu_url('public/track.php') . '?id=' . $taskId;
if (!$pay) {
    if ($t['status'] !== 'awaiting_payment') { header('Location: ' . $track); exit; }
    $sub = (float) ($t['agreed_amount'] ?: $t['target_budget'] ?: 0);
    $tax = (float) ($t['tax_amount'] ?? round($sub * 0.05, 2));
    $pay = ['state' => 'unpaid', 'provider' => 'sandbox', 'processor_ref' => '', 'subtotal' => $sub, 'tax' => $tax, 'total' => $sub + $tax];
}

if (!empty($_GET['return']) || ($pay && ($pay['state'] ?? '') === 'authorized')) {
    if (($pay['state'] ?? '') !== 'authorized') { try { mk_payment_confirm($taskId); } catch (Throwable $e) { error_log('pay return: ' . $e->getMessage()); } }
    $fresh = mk_payment($taskId);
    if ($fresh) $pay = $fresh;
    if (($pay['state'] ?? '') === 'authorized') {
        $progressed = true;
        try { $progressed = mk_after_authorized($taskId); } catch (Throwable $e) { error_log('after authorized: ' . $e->getMessage()); $progressed = false; }
        if (!$progressed) {
            flashError('That offer is no longer available. Your card hold has been released.');
            $fallback = $t['status'] === 'open_for_bids'
                ? nu_url('public/offers.php') . '?task=' . $taskId
                : ($t['status'] === 'quote_pending' ? nu_url('public/quote.php') . '?task=' . $taskId : nu_url('public/bookings.php'));
            header('Location: ' . $fallback); exit;
        }
        flashSuccess('Payment held securely. Funds are released only when you approve the finished work.');
        header('Location: ' . $track); exit;
    }
    flashError('We could not confirm your card yet. Please try again.');
}
if (!in_array($pay['state'] ?? 'unpaid', ['unpaid', 'failed'], true)) { header('Location: ' . $track); exit; }

$secret = ''; $pk = '';
if (($pay['provider'] === 'stripe' || mk_pay_mode() === 'stripe') && empty($pay['processor_ref']) && $t['status'] === 'awaiting_payment') {
    // Allow recovering a failed/missing PaymentIntent on an awaiting_payment task (e.g. seasonal visit)
    try {
        if (empty($pay['id'])) {
            $pay = mk_payment_prepare($taskId, (int) $t['client_id'], $t['contractor_id'] ?: null, (float) $pay['subtotal'], (float) $pay['tax']);
        }
        $retry = mk_payment_authorize($taskId, ['offer_id' => (int) ($t['snow_event_id'] ?? $t['pending_offer_id'] ?? 0)]);
        if (($retry['status'] ?? '') === 'authorized') {
            mk_after_authorized($taskId);
            flashSuccess('Payment held securely. Funds are released only when you approve the finished work.');
            header('Location: ' . $track); exit;
        }
        $pay = mk_payment($taskId) ?: $pay;
    } catch (Throwable $e) { error_log('pay retry authorize: ' . $e->getMessage()); }
}
if ($pay['provider'] === 'stripe' && !empty($pay['processor_ref'])) {
    try {
        $prov = mk_pay_provider('stripe');
        $s = $prov->status($pay['processor_ref']);
        $secret = (string) ($s['client_secret'] ?? ''); $pk = $prov->publishableKey();
    } catch (Throwable $e) { error_log('pay page: ' . $e->getMessage()); }
}
include_once __DIR__ . '/../includes/header.php';
nu_workspace_open(nu_workspace_role(), 'bookings', ['content_id' => 'pay']);
?>
  <header class="pd-head">
    <div>
      <h1>Hold payment</h1>
      <p><?= nu_e(mk_ref($t)) ?> · <?= nu_e($t['title']) ?></p>
    </div>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
      <?= mk_pay_label_html() ?>
      <a class="btn btn-soft btn-sm" href="<?= nu_e(nu_url('public/bookings.php')) ?>" data-spa-link><?= nu_lucide('chevron-left', 14) ?> Back</a>
    </div>
  </header>
  <section class="sv-card" style="max-width:560px">
    <dl class="ap-sum"><div><dt>Job price</dt><dd>$<?= number_format((float) $pay['subtotal'], 2) ?></dd></div><div><dt>Tax</dt><dd>$<?= number_format((float) $pay['tax'], 2) ?></dd></div><div class="is-total"><dt>Held now</dt><dd>$<?= number_format((float) $pay['total'], 2) ?></dd></div></dl>
    <?= nu_trust_note('held') ?>
<?php if ($secret !== '' && $pk !== ''): ?>
    <div id="pay-root" data-pk="<?= nu_e($pk) ?>" data-secret="<?= nu_e($secret) ?>" data-ret="<?= nu_e(nu_app_url('public/pay.php') . '?task=' . $taskId . '&return=1') ?>">
      <form id="pay-form"><div id="pay-element"></div><p class="ap-err" id="pay-msg" role="alert" hidden></p>
        <button class="btn btn-primary btn-block" id="pay-btn" type="submit"><?= nu_icon('lock') ?> Hold $<?= number_format((float) $pay['total'], 2) ?></button></form>
    </div>
    <script src="https://js.stripe.com/v3/"></script>
    <script src="<?= nu_e(nu_asset('public/assets/pay.js')) ?>" defer></script>
<?php else: ?>
    <p class="ap-fine">Card payments are not available right now. Nothing was charged. <a href="<?= nu_e(nu_url('public/bookings.php')) ?>">Back to your bookings</a></p>
<?php endif; ?>
  </section>
<?php nu_workspace_close(); ?>
<?php include_once __DIR__ . '/../includes/footer.php'; ?>
