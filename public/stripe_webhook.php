<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// public/stripe_webhook.php: Stripe webhook endpoint. Intentionally does NOT include the launch gate, init.php or
// sessions: Stripe must reach it on the public host. Safety comes from signature verification (HMAC-SHA256 with the
// webhook signing secret, 5 minute replay window) and event-id de-duplication. Without a configured secret it refuses everything.
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/marketplace/handlers.php';

header('Content-Type: text/plain; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('POST only'); }
$cfg = mk_pay_config();
$payload = (string) file_get_contents('php://input');
if (strlen($payload) > 262144) { http_response_code(413); exit('Too large'); }
if ($cfg['webhook'] === '' || !StripeProvider::verifySignature($payload, $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '', $cfg['webhook'])) {
    http_response_code(400); exit('Bad signature');
}
$event = json_decode($payload, true);
if (!is_array($event) || empty($event['id']) || empty($event['type'])) { http_response_code(400); exit('Bad payload'); }

// De-duplicate: Stripe retries. INSERT IGNORE tells us whether this is the first delivery.
$ins = $pdo->prepare('INSERT IGNORE INTO webhook_events (event_id, type) VALUES (?, ?)');
$ins->execute([substr((string) $event['id'], 0, 80), substr((string) $event['type'], 0, 80)]);
if (!$ins->rowCount()) { http_response_code(200); exit('Duplicate'); }

// Optional audit log in stripe_webhook_logs (from Update 3 schema)
try {
    $pdo->prepare("INSERT IGNORE INTO stripe_webhook_logs (stripe_event_id, event_type, processing_status, payload, created_at) VALUES (?, ?, 'received', ?, NOW())")
        ->execute([(string) $event['id'], (string) $event['type'], $payload]);
} catch (Throwable $e) {
}

try {
    $obj = $event['data']['object'] ?? [];
    $intent = (string) ($obj['id'] ?? '');
    $taskFor = function ($pi) use ($pdo) { $s = $pdo->prepare("SELECT task_id FROM payments WHERE provider = 'stripe' AND processor_ref = ?"); $s->execute([$pi]); return (int) $s->fetchColumn(); };
    switch ($event['type']) {
        case 'payment_intent.amount_capturable_updated':
            if ($tid = $taskFor($intent)) { if (mk_payment_confirm($tid)) mk_after_authorized($tid); }
            break;
        case 'payment_intent.payment_failed':
        case 'payment_intent.canceled':
            if ($tid = $taskFor($intent)) {
                $pay = mk_payment($tid);
                if ($pay && $pay['state'] === 'unpaid') { mk_payment_set($pay, 'failed'); mk_payment_event($pay['id'], 'webhook_' . $event['type'], null, $intent, null, 'from webhook'); }
            }
            break;
        case 'charge.dispute.created':
            $pi = (string) ($obj['payment_intent'] ?? '');
            if ($pi && ($tid = $taskFor($pi))) { mk_audit('payment.chargeback', 'task', $tid, 'Stripe dispute ' . substr((string) ($obj['id'] ?? ''), 0, 40), null, 'system'); mk_notify_staff($tid, 'chargeback', 'Card dispute received', 'A chargeback was opened on a job. Review it in Stripe.', nu_url('public/operations.php') . '?view=audit'); }
            break;

        // Subscription & payout lifecycle events (Update 3 integration)
        case 'checkout.session.completed':
            if (($obj['mode'] ?? '') === 'subscription') {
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
                if ($sub) {
                    $pdo->prepare("UPDATE user_subscriptions SET status = 'active' WHERE id = ?")->execute([(int) $sub['id']]);
                    $pdo->prepare("INSERT INTO subscription_payments (user_id, subscription_id, amount, currency, payment_type, gateway, stripe_payment_intent, stripe_customer_id, status, paid_at, created_at) VALUES (?, ?, ?, ?, 'subscription', 'stripe', ?, ?, 'paid', NOW(), NOW())")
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
    }
    try {
        $pdo->prepare("UPDATE stripe_webhook_logs SET processing_status = 'processed', processed_at = NOW() WHERE stripe_event_id = ?")
            ->execute([(string) $event['id']]);
    } catch (Throwable $e) {
    }
    http_response_code(200); echo 'ok';
} catch (Throwable $e) {
    $pdo->prepare('DELETE FROM webhook_events WHERE event_id = ?')->execute([(string) $event['id']]); // let Stripe retry
    try {
        $pdo->prepare("UPDATE stripe_webhook_logs SET processing_status = 'failed', error_message = ? WHERE stripe_event_id = ?")
            ->execute([substr($e->getMessage(), 0, 500), (string) $event['id']]);
    } catch (Throwable $ignore) {
    }
    error_log('stripe webhook: ' . $e->getMessage());
    http_response_code(500); echo 'error';
}
