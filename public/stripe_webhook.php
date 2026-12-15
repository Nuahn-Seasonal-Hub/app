<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// public/stripe_webhook.php: Stripe webhook endpoint. Intentionally does NOT include the launch gate, init.php or
// sessions: Stripe must reach it on the public host. Safety comes from signature verification (HMAC-SHA256 with the
// webhook signing secret, 5 minute replay window) and event-id de-duplication. Without a configured secret it refuses everything.
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/marketplace/handlers.php';
require_once __DIR__ . '/../includes/onboarding.php';
require_once __DIR__ . '/../services/StripeIdentityService.php';
require_once __DIR__ . '/../services/StripeConnectService.php';

header('Content-Type: text/plain; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('POST only'); }
$cfg = mk_pay_config();
$payload = (string) file_get_contents('php://input');
if (strlen($payload) > 262144) { http_response_code(413); exit('Too large'); }
$sigHeader = (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
$secrets = array_values(array_unique(array_filter([
    trim((string) ($cfg['webhook'] ?? '')),
    trim((string) ($cfg['identity_webhook'] ?? '')),
    trim((string) ($cfg['connect_webhook'] ?? '')),
])));
$sigValid = false;
foreach ($secrets as $sec) {
    if (StripeProvider::verifySignature($payload, $sigHeader, $sec)) {
        $sigValid = true;
        break;
    }
}
if (!$sigValid) {
    http_response_code(400); exit('Bad signature');
}
$event = json_decode($payload, true);
if (!is_array($event) || empty($event['id']) || empty($event['type'])) { http_response_code(400); exit('Bad payload'); }
$eventId = substr((string) $event['id'], 0, 120);
$eventType = substr((string) $event['type'], 0, 80);

try {
    if (!mk_ready()) {
        http_response_code(503);
        exit('Service unavailable');
    }
    // De-duplicate: Stripe retries. INSERT IGNORE tells us whether this is the first delivery.
    $ins = $pdo->prepare('INSERT IGNORE INTO webhook_events (event_id, type) VALUES (?, ?)');
    $ins->execute([$eventId, $eventType]);
    if (!$ins->rowCount()) { http_response_code(200); exit('Duplicate'); }

    // Optional audit log in stripe_webhook_logs (from Update 3 schema)
    try {
        $pdo->prepare("INSERT IGNORE INTO stripe_webhook_logs (stripe_event_id, event_type, processing_status, payload, created_at) VALUES (?, ?, 'received', ?, NOW())")
            ->execute([$eventId, $eventType, $payload]);
    } catch (Throwable $e) {
    }

    $obj = $event['data']['object'] ?? [];
    $intent = (string) ($obj['id'] ?? '');
    $taskFor = function ($pi) use ($pdo) { $s = $pdo->prepare("SELECT task_id FROM payments WHERE provider = 'stripe' AND processor_ref = ?"); $s->execute([$pi]); return (int) $s->fetchColumn(); };
    switch ($eventType) {
        case 'payment_intent.amount_capturable_updated':
            if ($tid = $taskFor($intent)) { if (mk_payment_confirm($tid)) mk_after_authorized($tid); }
            break;
        case 'payment_intent.payment_failed':
        case 'payment_intent.canceled':
            if ($tid = $taskFor($intent)) {
                $pay = mk_payment($tid);
                if ($pay && $pay['state'] === 'unpaid') {
                    mk_payment_set($pay, 'failed');
                    mk_payment_event($pay['id'], 'webhook_' . $eventType, null, $intent, 'wh-' . $eventId, 'from webhook');
                } elseif ($pay && in_array($pay['state'], ['authorized', 'disputed'], true) && $eventType === 'payment_intent.canceled') {
                    // Handle 7-day hold expiration or external cancellation in Stripe
                    mk_payment_set($pay, 'failed', ['payout_status' => 'none']);
                    mk_payment_event($pay['id'], 'hold_expired', $pay['total'], $intent, 'wh-' . $eventId, 'Stripe hold canceled/expired');
                    mk_audit('payment.hold_expired', 'task', $tid, 'Stripe hold canceled/expired (' . $intent . ')', null, 'system');
                    mk_notify_staff($tid, 'hold_expired', 'Escrow hold expired', 'Stripe canceled the uncaptured hold on task #' . $tid . '. Re-authorization required.', nu_url('public/operations.php') . '?view=audit');
                    $tRow = mk_task($tid);
                    if ($tRow && !empty($tRow['client_id'])) {
                        mk_notify($tRow['client_id'], $tid, 'pay_failed', 'Card hold expired', 'Your payment hold expired before completion. Please contact support or update payment.', nu_url('public/track.php') . '?id=' . $tid);
                    }
                    if ($tRow && !empty($tRow['contractor_id'])) {
                        mk_notify($tRow['contractor_id'], $tid, 'pay_failed', 'Client payment hold expired', 'The payment hold on ' . ($tRow['title'] ?? 'this job') . ' expired. Pause work and contact Nuahn Ops before continuing.', nu_url('public/track.php') . '?id=' . $tid);
                    }
                }
            }
            break;
        case 'charge.dispute.created':
            $pi = (string) ($obj['payment_intent'] ?? '');
            if ($pi && ($tid = $taskFor($pi))) {
                $pay = mk_payment($tid);
                $tRow = mk_task($tid);
                if ($pay) {
                    // Freeze pending payouts immediately when a Stripe chargeback is opened (preserve already-'paid' records)
                    $set = ($pay['payout_status'] ?? '') === 'pending' ? ['payout_status' => 'none'] : [];
                    mk_payment_set($pay, 'disputed', $set);
                    mk_payment_event($pay['id'], 'chargeback', $pay['total'], (string) ($obj['id'] ?? ''), 'wh-' . $eventId, 'Stripe chargeback opened' . ($set ? '; payout frozen' : ''));
                }
                // Surface the chargeback in Ops Disputes queue if no open dispute exists for this task
                try {
                    $hasOpen = $pdo->prepare("SELECT 1 FROM disputes WHERE task_id = ? AND status = 'open' LIMIT 1");
                    $hasOpen->execute([$tid]);
                    if (!$hasOpen->fetchColumn() && $tRow && !empty($tRow['client_id'])) {
                        $reason = 'Stripe chargeback (' . substr((string) ($obj['reason'] ?? 'card_dispute'), 0, 60) . ')';
                        $details = 'Opened automatically from Stripe dispute ' . substr((string) ($obj['id'] ?? ''), 0, 64) . '. Review evidence in Stripe Dashboard.';
                        $pdo->prepare("INSERT INTO disputes (task_id, opened_by, reason, details, wanted, status) VALUES (?,?,?,?, 'refund', 'open')")
                            ->execute([$tid, (int) $tRow['client_id'], $reason, $details]);
                    }
                } catch (Throwable $e) {
                    error_log('chargeback dispute insert: ' . $e->getMessage());
                }
                $ctrId = (int) (($pay['contractor_id'] ?? 0) ?: ($tRow['contractor_id'] ?? 0));
                if ($ctrId > 0) {
                    mk_notify($ctrId, $tid, 'dispute', 'Card dispute received', 'The client\'s bank opened a card dispute on ' . ($tRow['title'] ?? 'your job') . '. Nuahn Ops is reviewing it.', nu_url('public/track.php') . '?id=' . $tid);
                }
                mk_audit('payment.chargeback', 'task', $tid, 'Stripe dispute ' . substr((string) ($obj['id'] ?? ''), 0, 40), null, 'system');
                mk_notify_staff($tid, 'chargeback', 'Card dispute received', 'A Stripe chargeback was opened on ' . ($tRow ? mk_ref($tRow) : 'task #' . $tid) . '. Review it in Disputes & Stripe.', nu_url('public/operations.php') . '?view=disputes');
            }
            break;

        // Subscription & payout lifecycle events (Update 3 integration)
        case 'checkout.session.completed':
            if (($obj['mode'] ?? '') === 'subscription' && in_array((string) ($obj['payment_status'] ?? ''), ['paid', 'no_payment_required'], true)) {
                $meta   = $obj['metadata'] ?? [];
                $uid    = (int) ($meta['user_id'] ?? 0);
                $planId = (int) ($meta['plan_id'] ?? 0);
                $subId  = (string) ($obj['subscription'] ?? '');
                $custId = (string) ($obj['customer'] ?? '');
                if ($uid > 0 && $planId > 0 && $subId !== '') {
                    $chk = $pdo->prepare("SELECT id FROM user_subscriptions WHERE stripe_subscription_id = ? LIMIT 1");
                    $chk->execute([$subId]);
                    if (!$chk->fetchColumn()) {
                        $pdo->prepare("INSERT INTO user_subscriptions (user_id, plan_id, start_date, status, stripe_subscription_id, stripe_customer_id) VALUES (?, ?, NOW(), 'active', ?, ?)")
                            ->execute([$uid, $planId, $subId, $custId]);
                        $pdo->prepare("INSERT INTO subscription_logs (user_id, plan_id, action, created_at) VALUES (?, ?, 'checkout_completed', NOW())")
                            ->execute([$uid, $planId]);
                    }
                }
            }
            break;
        case 'invoice.payment_succeeded':
            $subId  = (string) ($obj['subscription'] ?? '');
            $custId = (string) ($obj['customer'] ?? '');
            $amt    = isset($obj['amount_paid']) ? ((float) $obj['amount_paid'] / 100.0) : 0.0;
            $cur    = strtoupper((string) ($obj['currency'] ?? 'CAD'));
            $piId   = (string) ($obj['payment_intent'] ?? '');
            if ($subId !== '') {
                $sRow = $pdo->prepare("SELECT id, user_id FROM user_subscriptions WHERE stripe_subscription_id = ? LIMIT 1");
                $sRow->execute([$subId]);
                $sub = $sRow->fetch(PDO::FETCH_ASSOC);
                if (!$sub && $custId !== '') {
                    // Handle out-of-order invoice.payment_succeeded arriving before checkout.session.completed
                    $meta = $obj['subscription_details']['metadata'] ?? ($obj['lines']['data'][0]['metadata'] ?? []);
                    $mUid = (int) ($meta['user_id'] ?? 0);
                    $mPlan = (int) ($meta['plan_id'] ?? 0);
                    if ($mUid > 0 && $mPlan > 0) {
                        $pdo->prepare("INSERT IGNORE INTO user_subscriptions (user_id, plan_id, start_date, status, stripe_subscription_id, stripe_customer_id) VALUES (?, ?, NOW(), 'active', ?, ?)")
                            ->execute([$mUid, $mPlan, $subId, $custId]);
                        $sRow->execute([$subId]);
                        $sub = $sRow->fetch(PDO::FETCH_ASSOC);
                    }
                }
                if ($sub) {
                    $pdo->prepare("UPDATE user_subscriptions SET status = 'active' WHERE id = ?")->execute([(int) $sub['id']]);
                    $pdo->prepare("INSERT IGNORE INTO subscription_payments (user_id, subscription_id, amount, currency, payment_type, gateway, stripe_payment_intent, stripe_customer_id, status, paid_at, created_at) VALUES (?, ?, ?, ?, 'subscription', 'stripe', ?, ?, 'paid', NOW(), NOW())")
                        ->execute([(int) $sub['user_id'], (int) $sub['id'], $amt, $cur, $piId, $custId]);
                }
            }
            break;
        case 'invoice.payment_failed':
            $subId = (string) ($obj['subscription'] ?? '');
            if ($subId !== '') {
                $pdo->prepare("UPDATE user_subscriptions SET status = 'past_due' WHERE stripe_subscription_id = ?")->execute([$subId]);
            }
            break;
        case 'customer.subscription.deleted':
            $subId = (string) ($obj['id'] ?? '');
            if ($subId !== '') {
                $pdo->prepare("UPDATE user_subscriptions SET status = 'canceled', end_date = NOW() WHERE stripe_subscription_id = ?")->execute([$subId]);
            }
            break;

        // Stripe Identity provider verification events (ID + live biometric selfie)
        case 'identity.verification_session.verified':
        case 'identity.verification_session.processing':
        case 'identity.verification_session.requires_input':
        case 'identity.verification_session.canceled':
            $meta = is_array($obj['metadata'] ?? null) ? $obj['metadata'] : [];
            $uid  = (int) ($meta['user_id'] ?? 0);
            $vsId = trim((string) ($obj['id'] ?? ''));
            if ($uid <= 0 && $vsId !== '' && StripeIdentityService::isValidSessionId($vsId)) {
                ob_ensure_users_schema();
                if (ob_user_has('stripe_identity_session_id')) {
                    $uLookup = $pdo->prepare('SELECT id FROM `users` WHERE `stripe_identity_session_id` = ? LIMIT 1');
                    $uLookup->execute([$vsId]);
                    $uid = (int) ($uLookup->fetchColumn() ?: 0);
                }
            }
            if ($uid > 0) {
                StripeIdentityService::applySessionResult($pdo, $uid, $obj, 'webhook');
            }
            break;

        // Stripe Connect Express provider bank account sync + automatic sweep of queued payouts
        case 'account.updated':
            $acctId = trim((string) ($obj['id'] ?? ''));
            $meta = is_array($obj['metadata'] ?? null) ? $obj['metadata'] : [];
            $uid = (int) ($meta['user_id'] ?? 0);
            if ($uid <= 0 && $acctId !== '' && StripeConnectService::isValidAccountId($acctId)) {
                StripeConnectService::ensureSchema($pdo);
                $uLookup = $pdo->prepare('SELECT user_id FROM contractor_profiles WHERE stripe_account_id = ? LIMIT 1');
                $uLookup->execute([$acctId]);
                $uid = (int) ($uLookup->fetchColumn() ?: 0);
            }
            if ($uid > 0 && $acctId !== '') {
                $sync = StripeConnectService::applyAccountState($pdo, $uid, $obj, 'webhook');
                if (!empty($sync['payouts_enabled'])) {
                    try { mk_payout_sweep_contractor($uid); } catch (Throwable $e) { error_log('connect webhook sweep: ' . $e->getMessage()); }
                }
            }
            break;
        case 'transfer.reversed':
            $trId = trim((string) ($obj['id'] ?? ''));
            $tMeta = is_array($obj['metadata'] ?? null) ? $obj['metadata'] : [];
            $tid = (int) ($tMeta['task_id'] ?? 0);
            mk_audit('payout.transfer_reversed', 'task', $tid ?: null, 'Stripe transfer reversed: ' . $trId, null, 'system');
            mk_notify_staff($tid ?: null, 'payout_reversed', 'Stripe transfer reversed', 'Transfer ' . $trId . ' was reversed. Review in Stripe Connect & Operations.', nu_url('public/operations.php') . '?view=payouts');
            break;
        case 'payout.failed':
            $poId = trim((string) ($obj['id'] ?? ''));
            $reason = trim((string) ($obj['failure_message'] ?? $obj['failure_code'] ?? 'bank payout failed'));
            mk_audit('payout.bank_failed', 'system', null, $poId . ': ' . substr($reason, 0, 120), null, 'system');
            mk_notify_staff(null, 'payout_failed', 'Stripe bank payout failed', 'Payout ' . $poId . ' failed: ' . substr($reason, 0, 160), nu_url('public/operations.php') . '?view=payouts');
            break;
    }
    try {
        $pdo->prepare("UPDATE stripe_webhook_logs SET processing_status = 'processed', processed_at = NOW() WHERE stripe_event_id = ?")
            ->execute([$eventId]);
    } catch (Throwable $e) {
    }
    http_response_code(200); echo 'ok';
} catch (Throwable $e) {
    try {
        $pdo->prepare('DELETE FROM webhook_events WHERE event_id = ?')->execute([$eventId]); // let Stripe retry
        $pdo->prepare("UPDATE stripe_webhook_logs SET processing_status = 'failed', error_message = ? WHERE stripe_event_id = ?")
            ->execute([substr($e->getMessage(), 0, 500), $eventId]);
    } catch (Throwable $ignore) {
    }
    error_log('stripe webhook: ' . $e->getMessage());
    http_response_code(500); echo 'error';
}
