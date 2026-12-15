<?php
// UI design & front-end development: Christo Innocent
//   Email: xristoinno@gmail.com | Phone: +256783335335
// (Server-side comment only; never output to the browser.)
// includes/marketplace/payments.php: escrow payments behind one interface.
//   - PaymentProvider: authorize (hold funds) / capture / void / refund / adjust.
//   - SandboxProvider: DEFAULT. No keys, no network. Issues fake tokens. The pages show a "Test payments" label.
//   - StripeProvider: PaymentIntents with manual capture. Card details are typed ONLY into Stripe's hosted Payment
//     Element (Stripe.js) on public/pay.php. Raw card data never reaches our servers, logs or database; we store the
//     PaymentIntent id (a token) only.
// Keys: env STRIPE_SECRET_KEY / STRIPE_PUBLISHABLE_KEY / STRIPE_WEBHOOK_SECRET, or the untracked, gitignored
// config/payments.local.php (see config/payments.example.php). Keys are never committed. With no keys the sandbox is used.
// Payment state lives in payments.state and is mirrored to tasks.payment_status; it is separate from job state.

require_once __DIR__ . '/core.php';
require_once __DIR__ . '/../settings.php';

interface PaymentProvider {
    public function name();       // 'sandbox' | 'stripe'
    public function isSandbox();
    /** Hold funds. @return array [status: authorized|requires_action|failed, ref, client_secret?, message?] */
    public function authorize(array $req);
    /** Current state of a hold. @return array [status: authorized|requires_action|captured|canceled|failed] */
    public function status($ref);
    public function capture($ref, $amountCents, $idem);  // @return array [ok, ref?, message?]
    public function void($ref, $idem);
    public function refund($ref, $amountCents, $idem);
    public function adjust($ref, $newAmountCents, $idem);
}

/** Sandbox/mock provider: always succeeds unless the test card "declined" is chosen. Fake tokens only. */
class SandboxProvider implements PaymentProvider {
    public function name() { return 'sandbox'; }
    public function isSandbox() { return true; }
    private function tok($p) { return $p . '_' . bin2hex(random_bytes(8)); }
    public function authorize(array $req) {
        if (($req['test_card'] ?? '') === 'declined') return ['status' => 'failed', 'ref' => null, 'message' => 'Test card declined. No funds were held.'];
        return ['status' => 'authorized', 'ref' => $this->tok('sbx_auth')];
    }
    public function status($ref) { return ['status' => 'authorized']; }
    public function capture($ref, $amountCents, $idem) { return ['ok' => true, 'ref' => $this->tok('sbx_cap')]; }
    public function void($ref, $idem) { return ['ok' => true, 'ref' => $this->tok('sbx_void')]; }
    public function refund($ref, $amountCents, $idem) { return ['ok' => true, 'ref' => $this->tok('sbx_ref')]; }
    public function adjust($ref, $newAmountCents, $idem) { return $newAmountCents > 0 ? ['ok' => true] : ['ok' => false, 'message' => 'Invalid amount.']; }
}

/** Stripe over HTTPS (no SDK dependency). $transport is injectable so tests can run without network. */
class StripeProvider implements PaymentProvider {
    private $secret; private $publishable; private $transport;
    public function __construct($secret, $publishable, callable $transport = null) {
        $this->secret = $secret; $this->publishable = $publishable; $this->transport = $transport;
    }
    public function name() { return 'stripe'; }
    public function isSandbox() { return false; }
    public function publishableKey() { return $this->publishable; }

    private function call($method, $path, array $params = [], $idem = null) {
        if ($this->transport) return call_user_func($this->transport, $method, $path, $params, $idem);
        $ch = curl_init('https://api.stripe.com/v1' . $path);
        $headers = ['Authorization: Bearer ' . $this->secret, 'Stripe-Version: 2024-06-20'];
        if ($idem) $headers[] = 'Idempotency-Key: ' . $idem;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($method === 'POST') curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $j = is_string($raw) ? json_decode($raw, true) : null;
        return [$code, is_array($j) ? $j : []];
    }
    private function err($body) { return (string) ($body['error']['message'] ?? 'The payment processor did not accept the request.'); }

    public function authorize(array $req) {
        [$c, $b] = $this->call('POST', '/payment_intents', [
            'amount' => (int) $req['amount_cents'], 'currency' => strtolower($req['currency'] ?? 'cad'),
            'capture_method' => 'manual', 'automatic_payment_methods' => ['enabled' => 'true', 'allow_redirects' => 'never'],
            'payment_method_options' => ['card' => ['request_incremental_authorization' => 'if_available']],
            'description' => $req['description'] ?? 'Nuahn job hold', 'metadata' => ['task_id' => (string) ($req['task_id'] ?? '')],
        ], $req['idem'] ?? null);
        if ($c >= 200 && $c < 300 && !empty($b['id'])) return ['status' => 'requires_action', 'ref' => $b['id'], 'client_secret' => $b['client_secret'] ?? null];
        return ['status' => 'failed', 'ref' => null, 'message' => $this->err($b)];
    }
    public function status($ref) {
        [$c, $b] = $this->call('GET', '/payment_intents/' . rawurlencode($ref));
        if ($c !== 200) return ['status' => 'failed', 'message' => $this->err($b)];
        $map = ['requires_capture' => 'authorized', 'succeeded' => 'captured', 'canceled' => 'canceled'];
        return [
            'status'            => $map[$b['status'] ?? ''] ?? 'requires_action',
            'client_secret'     => $b['client_secret'] ?? null,
            'amount_capturable' => isset($b['amount_capturable']) ? (int) $b['amount_capturable'] : null,
            'currency'          => isset($b['currency']) ? strtolower((string) $b['currency']) : null,
        ];
    }
    public function capture($ref, $amountCents, $idem) {
        [$c, $b] = $this->call('POST', '/payment_intents/' . rawurlencode($ref) . '/capture', ['amount_to_capture' => (int) $amountCents], $idem);
        return ($c === 200) ? ['ok' => true, 'ref' => $b['latest_charge'] ?? $ref] : ['ok' => false, 'message' => $this->err($b)];
    }
    public function void($ref, $idem) {
        [$c, $b] = $this->call('POST', '/payment_intents/' . rawurlencode($ref) . '/cancel', [], $idem);
        return ($c === 200) ? ['ok' => true, 'ref' => $ref] : ['ok' => false, 'message' => $this->err($b)];
    }
    public function refund($ref, $amountCents, $idem) {
        [$c, $b] = $this->call('POST', '/refunds', ['payment_intent' => $ref, 'amount' => (int) $amountCents], $idem);
        return ($c === 200) ? ['ok' => true, 'ref' => $b['id'] ?? null] : ['ok' => false, 'message' => $this->err($b)];
    }
    public function adjust($ref, $newAmountCents, $idem) {
        [$c, $b] = $this->call('POST', '/payment_intents/' . rawurlencode($ref) . '/increment_authorization', ['amount' => (int) $newAmountCents], $idem);
        return ($c === 200) ? ['ok' => true] : ['ok' => false, 'message' => $this->err($b)];
    }

    /**
     * Verify a Stripe-Signature header ("t=...,v1=...") against the raw request body. Replays older than $tolerance
     * seconds are rejected. Constant-time compare. $now is injectable for tests.
     */
    public static function verifySignature($payload, $header, $secret, $tolerance = 300, $now = null) {
        if (!is_string($header) || $header === '' || $secret === '') return false;
        $t = null; $sigs = [];
        foreach (explode(',', $header) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) !== 2) continue;
            if ($kv[0] === 't') $t = $kv[1]; elseif ($kv[0] === 'v1') $sigs[] = $kv[1];
        }
        if ($t === null || !ctype_digit($t) || !$sigs) return false;
        if (abs(($now ?? time()) - (int) $t) > $tolerance) return false;
        $expected = hash_hmac('sha256', $t . '.' . $payload, $secret);
        foreach ($sigs as $s) { if (hash_equals($expected, $s)) return true; }
        return false;
    }
}

/** Keys from immutable env vars -> config/payments.local.php -> Admin DB settings. Never logged or echoed. */
function mk_pay_config($refresh = false) {
    static $cfg = null;
    if ($cfg !== null && !$refresh) return $cfg;
    $cfg = [
        'secret'           => trim((string) getenv('STRIPE_SECRET_KEY')) ?: nu_setting_get('stripe_secret'),
        'publishable'      => trim((string) getenv('STRIPE_PUBLISHABLE_KEY')) ?: nu_setting_get('stripe_publishable'),
        'webhook'          => trim((string) getenv('STRIPE_WEBHOOK_SECRET')) ?: nu_setting_get('stripe_webhook_secret'),
        'identity_webhook' => trim((string) getenv('STRIPE_IDENTITY_WEBHOOK_SECRET')) ?: nu_setting_get('stripe_identity_webhook_secret'),
        'connect_webhook'  => trim((string) getenv('STRIPE_CONNECT_WEBHOOK_SECRET')) ?: nu_setting_get('stripe_connect_webhook_secret'),
        'force'            => trim((string) getenv('NUAHN_PAYMENTS')) ?: nu_setting_get('payments_mode'),
    ];
    $file = __DIR__ . '/../../config/payments.local.php';
    if (($cfg['secret'] === '' || $cfg['publishable'] === '' || $cfg['identity_webhook'] === '') && is_file($file)) {
        $l = include $file;
        if (is_array($l)) {
            $cfg['secret'] = $cfg['secret'] ?: (string) ($l['stripe_secret'] ?? '');
            $cfg['publishable'] = $cfg['publishable'] ?: (string) ($l['stripe_publishable'] ?? '');
            $cfg['webhook'] = $cfg['webhook'] ?: (string) ($l['stripe_webhook_secret'] ?? '');
            $cfg['identity_webhook'] = $cfg['identity_webhook'] ?: (string) ($l['stripe_identity_webhook_secret'] ?? '');
            $cfg['force'] = $cfg['force'] ?: (string) ($l['mode'] ?? '');
        }
    }
    return $cfg;
}
function mk_pay_mode() {
    $c = mk_pay_config();
    $isProd = strtolower(trim((string) getenv('APP_ENV'))) === 'production';
    $hasKeys = (bool) (preg_match('/^(sk|rk)_(test|live)_/', $c['secret']) && preg_match('/^pk_(test|live)_/', $c['publishable']));
    $hasLiveKeys = (bool) (preg_match('/^(sk|rk)_live_/', $c['secret']) && preg_match('/^pk_live_/', $c['publishable']));

    if ($isProd) {
        if ($c['force'] === 'sandbox' || !$hasLiveKeys) {
            throw new MkError('Live card payments are required in production but are not properly configured.', 503);
        }
        return 'stripe';
    }
    if ($c['force'] === 'stripe') {
        if (!$hasKeys) {
            throw new MkError('Stripe payments are forced on, but valid Stripe keys are not configured.', 503);
        }
        return 'stripe';
    }
    if ($c['force'] === 'sandbox') return 'sandbox';
    return $hasKeys ? 'stripe' : 'sandbox';
}
function mk_pay_provider($name = null) {
    $name = $name ?: mk_pay_mode();
    if ($name === 'stripe') {
        $c = mk_pay_config();
        if (!preg_match('/^(sk|rk)_/', $c['secret'])) throw new MkError('Card payments are not configured.', 503);
        return new StripeProvider($c['secret'], $c['publishable']);
    }
    return new SandboxProvider();
}
/** HTML label shown wherever payment is collected while the sandbox is active. */
function mk_pay_label_html() {
    try {
        if (mk_pay_mode() !== 'sandbox') return '';
    } catch (Throwable $e) {
        return '<span class="chip chip--danger">Payments unavailable</span>';
    }
    return '<span class="chip chip--warning">Test payments</span>';
}

// ---------- ledger ----------
function mk_payment($taskId) {
    $st = mk_db()->prepare('SELECT * FROM payments WHERE task_id = ?');
    $st->execute([(int) $taskId]);
    return $st->fetch() ?: null;
}
function mk_payment_event($paymentId, $event, $amount = null, $ref = null, $idem = null, $note = '') {
    mk_db()->prepare('INSERT INTO payment_events (payment_id, event, amount, ref, idem_key, note) VALUES (?,?,?,?,?,?)')
        ->execute([(int) $paymentId, substr($event, 0, 40), $amount, $ref, $idem, substr((string) $note, 0, 255)]);
}
/** Single place that changes payments.state; mirrors it to tasks.payment_status. Supports atomic expected-state guard. */
function mk_payment_set(array $pay, $state, array $set = [], ?array $expectedStates = null) {
    static $allowedCols = [
        'processor_ref', 'authorized_at', 'captured_amount', 'refunded_amount', 'commission',
        'commission_pct', 'payout_amount', 'captured_at', 'payout_status', 'payout_ref',
        'released_at', 'refunded_at', 'contractor_id',
    ];
    $cols = ['state = ?']; $args = [$state];
    foreach ($set as $c => $v) {
        if (!in_array($c, $allowedCols, true)) continue;
        if ($v === '@now') $cols[] = "$c = NOW()";
        elseif ($v === null) $cols[] = "$c = NULL";
        else { $cols[] = "$c = ?"; $args[] = $v; }
    }
    $args[] = (int) $pay['id'];
    $where = 'WHERE id = ?';
    if ($expectedStates !== null && $expectedStates !== []) {
        $where .= ' AND state IN (' . implode(',', array_fill(0, count($expectedStates), '?')) . ')';
        foreach ($expectedStates as $es) $args[] = $es;
    }
    $st = mk_db()->prepare('UPDATE payments SET ' . implode(', ', $cols) . ' ' . $where);
    $st->execute($args);
    if ($expectedStates !== null && $st->rowCount() !== 1) {
        return false;
    }
    mk_db()->prepare('UPDATE tasks SET payment_status = ? WHERE id = ?')->execute([$state, (int) $pay['task_id']]);
    return true;
}

/** Create or refresh the (unauthorised) payment row for a task at the given pre-tax subtotal. */
function mk_payment_prepare($taskId, $clientId, $contractorId, $subtotal, $tax, $commissionPct = null) {
    $subtotal = mk_money($subtotal); $tax = mk_money($tax);
    if ($commissionPct === null) {
        $tRow = mk_task($taskId);
        $commissionPct = ($tRow && ($tRow['mode'] ?? '') === 'seasonal') ? MK_PREMIUM_COMMISSION_PCT : MK_COMMISSION_PCT;
    }
    $sp = mk_split($subtotal, (float) $commissionPct);
    $provider = mk_pay_mode();
    $cur = mk_payment($taskId);
    if ($cur && in_array($cur['state'], ['authorized', 'captured', 'released', 'partially_refunded', 'disputed'], true)) {
        throw new MkError('This job already has funds held.', 409);
    }
    // Cancel any orphaned unpaid Stripe PaymentIntent before replacing processor_ref
    if ($cur && $cur['provider'] === 'stripe' && !empty($cur['processor_ref'])) {
        try { mk_pay_provider('stripe')->void($cur['processor_ref'], 'void-' . $cur['processor_ref']); } catch (Throwable $e) { error_log('cancel superseded PI: ' . $e->getMessage()); }
    }
    $total = (mk_cents($subtotal) + mk_cents($tax)) / 100;
    if ($cur) {
        mk_db()->prepare("UPDATE payments SET contractor_id = ?, provider = ?, state = 'unpaid', subtotal = ?, tax = ?, total = ?, commission_pct = ?, commission = ?, payout_amount = ?, processor_ref = NULL, authorized_at = NULL, refunded_amount = 0, refunded_at = NULL, payout_status = 'none' WHERE id = ?")
            ->execute([$contractorId, $provider, $subtotal, $tax, $total, $sp['pct'], $sp['commission'], $sp['payout'], $cur['id']]);
        mk_db()->prepare("UPDATE tasks SET payment_status = 'unpaid' WHERE id = ?")->execute([(int) $taskId]);
    } else {
        mk_db()->prepare("INSERT INTO payments (task_id, client_id, contractor_id, provider, state, subtotal, tax, total, commission_pct, commission, payout_amount) VALUES (?,?,?,?, 'unpaid', ?,?,?,?,?,?)")
            ->execute([(int) $taskId, (int) $clientId, $contractorId, $provider, $subtotal, $tax, $total, $sp['pct'], $sp['commission'], $sp['payout']]);
    }
    return mk_payment($taskId);
}

/**
 * Ask the provider to hold the funds. Sandbox: immediate. Stripe: returns requires_action + client_secret, and the
 * client finishes on public/pay.php; mk_payment_confirm() (return URL or webhook) then marks it authorized.
 * @return array [status, client_secret?, message?]
 */
function mk_payment_authorize($taskId, array $opts = []) {
    $pay = mk_payment($taskId);
    if (!$pay) throw new MkError('No payment is prepared for this job.', 409);
    $prov = mk_pay_provider($pay['provider']);
    $offerSeed = (int) ($opts['offer_id'] ?? 0);
    $idem = 'auth-' . $pay['id'] . '-' . $offerSeed . '-' . mk_cents($pay['total']);
    $r = $prov->authorize(['amount_cents' => mk_cents($pay['total']), 'currency' => $pay['currency'], 'task_id' => $taskId, 'idem' => $idem, 'test_card' => $opts['test_card'] ?? '', 'description' => 'Nuahn job ' . $taskId]);
    if ($r['status'] === 'authorized') {
        mk_payment_set($pay, 'authorized', ['processor_ref' => $r['ref'], 'authorized_at' => '@now']);
        mk_payment_event($pay['id'], 'authorized', $pay['total'], $r['ref'], $idem, $prov->name() . ' hold placed');
        mk_audit('payment.authorized', 'payment', $pay['id'], $prov->name() . ' ' . number_format((float) $pay['total'], 2));
    } elseif ($r['status'] === 'requires_action') {
        mk_db()->prepare('UPDATE payments SET processor_ref = ? WHERE id = ?')->execute([$r['ref'], $pay['id']]);
        mk_payment_event($pay['id'], 'intent_created', $pay['total'], $r['ref'], $idem, 'awaiting card entry');
    } else {
        mk_payment_set($pay, 'failed');
        mk_payment_event($pay['id'], 'authorize_failed', $pay['total'], null, $idem, $r['message'] ?? 'failed');
        mk_audit('payment.failed', 'payment', $pay['id'], $r['message'] ?? 'failed');
    }
    return $r;
}

/** Stripe only: after the client confirms the card (return URL) or the webhook fires, check the PaymentIntent and mark the hold atomically. */
function mk_payment_confirm($taskId) {
    $pay = mk_payment($taskId);
    if (!$pay || !$pay['processor_ref']) return false;
    if ($pay['state'] === 'authorized') return true;
    if ($pay['state'] !== 'unpaid' && $pay['state'] !== 'failed') return false;
    $s = mk_pay_provider($pay['provider'])->status($pay['processor_ref']);
    if (($s['status'] ?? '') === 'authorized') {
        // Verify Stripe's capturable amount and currency match our DB record
        if ($pay['provider'] === 'stripe') {
            if (isset($s['amount_capturable']) && $s['amount_capturable'] !== null && (int) $s['amount_capturable'] !== mk_cents($pay['total'])) {
                error_log('mk_payment_confirm amount mismatch on task ' . $taskId . ': expected ' . mk_cents($pay['total']) . ', got ' . $s['amount_capturable']);
                return false;
            }
            if (!empty($s['currency']) && strtolower((string) $s['currency']) !== strtolower((string) $pay['currency'])) {
                error_log('mk_payment_confirm currency mismatch on task ' . $taskId);
                return false;
            }
        }
        $moved = mk_payment_set($pay, 'authorized', ['authorized_at' => '@now'], ['unpaid', 'failed']);
        if ($moved) {
            mk_payment_event($pay['id'], 'authorized', $pay['total'], $pay['processor_ref'], 'conf-' . $pay['processor_ref'], 'confirmed');
            mk_audit('payment.authorized', 'payment', $pay['id'], 'stripe hold confirmed', null, 'system');
        }
        return true;
    }
    return false;
}

/**
 * Capture the held funds. $shareSubtotal = the pre-tax amount the contractor is paid for (default: everything).
 * Uses integer cents to eliminate float rounding drift and processor_ref-scoped idempotency keys.
 */
function mk_payment_capture($taskId, $shareSubtotal = null, $why = 'approved') {
    $pay = mk_payment($taskId);
    if (!$pay) throw new MkError('No payment exists for this job.', 409);
    if (!in_array($pay['state'], ['authorized', 'disputed'], true)) throw new MkError('Funds are not held for this job.', 409);
    $subCents = mk_cents($pay['subtotal']);
    $taxTotalCents = mk_cents($pay['tax']);
    $totalCents = mk_cents($pay['total']);
    $shareCents = $shareSubtotal === null ? $subCents : max(0, min($subCents, mk_cents($shareSubtotal)));
    $taxCents = $subCents > 0 ? (int) round($taxTotalCents * $shareCents / $subCents) : 0;
    $captureCents = min($totalCents, $shareCents + $taxCents);
    $share = $shareCents / 100;
    $capture = $captureCents / 100;
    $prov = mk_pay_provider($pay['provider']);
    $refKey = $pay['processor_ref'] ?: ('p' . $pay['id']);
    $idem = 'cap-' . $refKey . '-' . $captureCents;
    if ($captureCents <= 0) { return mk_payment_void($taskId, $why); }
    $r = $prov->capture($pay['processor_ref'], $captureCents, $idem);
    if (empty($r['ok'])) throw new MkError('The payment could not be captured: ' . ($r['message'] ?? 'processor error') . ' Ops has been notified.', 409);
    $sp = mk_split($share, (float) $pay['commission_pct']);
    $refundedCents = max(0, $totalCents - $captureCents);
    $refunded = $refundedCents / 100;
    $partial = $refundedCents > 0;
    $sandbox = $prov->isSandbox();
    mk_payment_set($pay, $sandbox ? ($partial ? 'partially_refunded' : 'released') : ($partial ? 'partially_refunded' : 'captured'), [
        'captured_amount' => $capture, 'refunded_amount' => $refunded, 'commission' => $sp['commission'], 'payout_amount' => $sp['payout'],
        'captured_at' => '@now', 'payout_status' => $sandbox ? 'paid' : 'pending', 'payout_ref' => $sandbox ? 'sbx_po_' . bin2hex(random_bytes(6)) : null,
    ] + ($sandbox ? ['released_at' => '@now'] : []) + ($partial ? ['refunded_at' => '@now'] : []));
    mk_payment_event($pay['id'], 'captured', $capture, $r['ref'] ?? null, $idem, $why . ': commission ' . number_format($sp['commission'], 2) . ', payout ' . number_format($sp['payout'], 2));
    if ($partial) mk_payment_event($pay['id'], 'released_back', $refunded, null, $idem . '-rem', 'uncaptured remainder returned to the client');
    mk_audit('payment.captured', 'payment', $pay['id'], $why . ' captured ' . number_format($capture, 2) . ', commission ' . number_format($sp['commission'], 2));
    // Automated Stripe Connect transfer: if contractor has an active Express bank account, pay them straight from Stripe now.
    if (!$sandbox && $sp['payout'] > 0) {
        try {
            mk_payout_execute_transfer($taskId, is_string($r['ref'] ?? null) ? $r['ref'] : null);
        } catch (Throwable $e) {
            error_log('auto payout transfer task ' . $taskId . ': ' . $e->getMessage());
        }
    }
    return mk_payment($taskId);
}

/** Cancel an unused hold; the client is not charged. Idempotency key is tied to processor_ref so reopened jobs never collide. */
function mk_payment_void($taskId, $why = 'cancelled') {
    $pay = mk_payment($taskId);
    if (!$pay) return null;
    if (!in_array($pay['state'], ['authorized', 'disputed', 'unpaid', 'failed'], true)) return $pay;
    $refKey = $pay['processor_ref'] ?: ('p' . $pay['id']);
    $idem = 'void-' . $refKey;
    if (in_array($pay['state'], ['authorized', 'disputed'], true) && $pay['processor_ref']) {
        $r = mk_pay_provider($pay['provider'])->void($pay['processor_ref'], $idem);
        if (empty($r['ok'])) throw new MkError('The hold could not be released: ' . ($r['message'] ?? 'processor error'), 409);
    } elseif ($pay['processor_ref'] && $pay['provider'] === 'stripe') {
        try { mk_pay_provider('stripe')->void($pay['processor_ref'], $idem); } catch (Throwable $e) {}
    }
    mk_payment_set($pay, 'refunded', ['refunded_amount' => $pay['state'] === 'authorized' || $pay['state'] === 'disputed' ? $pay['total'] : 0, 'refunded_at' => '@now', 'payout_status' => 'none', 'payout_amount' => 0, 'commission' => 0]);
    mk_payment_event($pay['id'], 'voided', $pay['total'], null, $idem, $why);
    mk_audit('payment.voided', 'payment', $pay['id'], $why);
    return mk_payment($taskId);
}

/** Re-size the hold when approved extra work is added (revised quote). $deltaSubtotal is pre-tax. */
function mk_payment_adjust($taskId, $deltaSubtotal) {
    $pay = mk_payment($taskId);
    if (!$pay || $pay['state'] !== 'authorized') throw new MkError('There is no active hold to adjust.', 409);
    $subCents = mk_cents($pay['subtotal']) + mk_cents($deltaSubtotal);
    $sub = $subCents / 100;
    if ($sub <= 0 || $sub > (MK_MAX_PRICE * 2)) throw new MkError('Adjusted total is out of allowed bounds.', 400);
    [$gst, $pst] = mk_tax($sub); $tax = (mk_cents($gst) + mk_cents($pst)) / 100;
    $total = (mk_cents($sub) + mk_cents($tax)) / 100;
    $refKey = $pay['processor_ref'] ?: ('p' . $pay['id']);
    $idem = 'adj-' . $refKey . '-' . mk_cents($total);
    $r = mk_pay_provider($pay['provider'])->adjust($pay['processor_ref'], mk_cents($total), $idem);
    if (empty($r['ok'])) throw new MkError('The held amount could not be increased: ' . ($r['message'] ?? 'processor error') . ' Ask the client to pay the extra separately, or decline the extra work.', 409);
    $sp = mk_split($sub, (float) $pay['commission_pct']);
    mk_db()->prepare('UPDATE payments SET subtotal = ?, tax = ?, total = ?, commission = ?, payout_amount = ? WHERE id = ?')->execute([$sub, $tax, $total, $sp['commission'], $sp['payout'], $pay['id']]);
    mk_db()->prepare('UPDATE tasks SET agreed_amount = ?, tax_amount = ? WHERE id = ?')->execute([$sub, $tax, (int) $taskId]);
    mk_payment_event($pay['id'], 'adjusted', $total, null, $idem, 'hold re-sized for approved extra work');
    mk_audit('payment.adjusted', 'payment', $pay['id'], 'new total ' . number_format($total, 2));
}

function mk_payout_mark_paid($taskId, $ref = '') {
    if (!mk_is_staff()) throw new MkError('Operations access is for Nuahn staff.', 403);
    $db = mk_db();
    $db->beginTransaction();
    try {
        $st = $db->prepare("SELECT * FROM payments WHERE task_id = ? FOR UPDATE");
        $st->execute([(int) $taskId]);
        $pay = $st->fetch();
        if (!$pay || $pay['payout_status'] !== 'pending') {
            $db->rollBack();
            throw new MkError('There is no pending payout for this job.', 409);
        }
        $newState = $pay['state'] === 'captured' ? 'released' : $pay['state'];
        $cleanRef = mk_clean($ref, 100) ?: 'manual';
        $upd = $db->prepare("UPDATE payments SET state = ?, payout_status = 'paid', payout_ref = ?, released_at = NOW() WHERE id = ? AND payout_status = 'pending'");
        $upd->execute([$newState, $cleanRef, (int) $pay['id']]);
        if ($upd->rowCount() !== 1) {
            $db->rollBack();
            throw new MkError('This payout was already updated.', 409);
        }
        $db->prepare('UPDATE tasks SET payment_status = ? WHERE id = ?')->execute([$newState, (int) $pay['task_id']]);
        mk_payment_event($pay['id'], 'payout_paid', $pay['payout_amount'], $cleanRef, 'po-' . $pay['id'], 'marked paid by ops');
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    mk_audit('payout.paid', 'payment', $pay['id'], 'job ' . $taskId);
    try {
        $db->prepare("INSERT INTO provider_payouts (provider_id, payment_id, amount, payout_method, payout_reference, status, paid_at) VALUES (?,?,?, 'manual', ?, 'paid', NOW())")
            ->execute([(int) $pay['contractor_id'], (int) $pay['id'], (float) $pay['payout_amount'], $cleanRef]);
    } catch (Throwable $e) {}
    if (!empty($pay['contractor_id']) && function_exists('mk_notify')) {
        mk_notify(
            (int) $pay['contractor_id'],
            (int) $pay['task_id'],
            'payout',
            'Payout sent',
            'Your payout of $' . number_format((float) $pay['payout_amount'], 2) . ' was marked paid' . ($cleanRef !== 'manual' ? ' (ref ' . $cleanRef . ')' : '') . '.',
            nu_url('public/track.php') . '?id=' . (int) $pay['task_id']
        );
    }
}

/**
 * Automatically transfer a pending Stripe job payout to the contractor's connected Stripe Express bank account.
 * Safe and idempotent: uses deterministic Idempotency-Key and row-level locking.
 * @return array{ok:bool, status:string, transfer_id?:string, message?:string}
 */
function mk_payout_execute_transfer($taskId, ?string $sourceChargeRef = null) {
    require_once __DIR__ . '/../../services/StripeConnectService.php';
    $db = mk_db();
    StripeConnectService::ensureSchema($db);

    $pay = mk_payment($taskId);
    if (!$pay) return ['ok' => false, 'status' => 'missing', 'message' => 'No payment record found.'];
    if ($pay['payout_status'] === 'paid') return ['ok' => true, 'status' => 'already_paid', 'transfer_id' => (string) ($pay['payout_ref'] ?? '')];
    if ($pay['payout_status'] !== 'pending') return ['ok' => false, 'status' => 'not_pending', 'message' => 'Payout is not pending.'];
    if ($pay['provider'] !== 'stripe') return ['ok' => false, 'status' => 'not_stripe', 'message' => 'Only live Stripe payments transfer automatically.'];

    $payoutCents = mk_cents($pay['payout_amount']);
    if ($payoutCents <= 0 || empty($pay['contractor_id'])) {
        return ['ok' => false, 'status' => 'zero', 'message' => 'No positive payout amount to transfer.'];
    }

    $cpStmt = $db->prepare('SELECT stripe_account_id, stripe_payouts_enabled FROM contractor_profiles WHERE user_id = ? LIMIT 1');
    $cpStmt->execute([(int) $pay['contractor_id']]);
    $cp = $cpStmt->fetch();
    $acctId = trim((string) ($cp['stripe_account_id'] ?? ''));
    if ($acctId === '' || empty($cp['stripe_payouts_enabled'])) {
        return ['ok' => false, 'status' => 'not_connected', 'message' => 'Contractor has not finished connecting their Stripe bank account yet.'];
    }

    $svc = new StripeConnectService();
    if (!$svc->isConfigured()) {
        return ['ok' => false, 'status' => 'unconfigured', 'message' => 'Stripe Connect is not configured.'];
    }

    // Look up the captured charge ID (ch_...) from payment_events if not passed directly
    if ($sourceChargeRef === null || !preg_match('/^ch_[A-Za-z0-9]+$/', $sourceChargeRef)) {
        $evStmt = $db->prepare("SELECT ref FROM payment_events WHERE payment_id = ? AND event = 'captured' AND ref LIKE 'ch_%' ORDER BY id DESC LIMIT 1");
        $evStmt->execute([(int) $pay['id']]);
        $foundCh = (string) ($evStmt->fetchColumn() ?: '');
        $sourceChargeRef = $foundCh !== '' ? $foundCh : null;
    }

    $idem = 'tr-pay-' . (int) $pay['id'] . '-' . $payoutCents;
    $res = $svc->createTransfer(
        $acctId,
        $payoutCents,
        (string) ($pay['currency'] ?? 'cad'),
        ['task_id' => (string) $pay['task_id'], 'payment_id' => (string) $pay['id'], 'contractor_id' => (string) $pay['contractor_id']],
        $idem,
        $sourceChargeRef
    );

    if (empty($res['ok']) || empty($res['transfer_id'])) {
        $err = (string) ($res['message'] ?? 'Stripe transfer failed');
        mk_payment_event($pay['id'], 'transfer_failed', $pay['payout_amount'], null, $idem, $err);
        mk_audit('payout.transfer_failed', 'payment', $pay['id'], 'job ' . $taskId . ': ' . $err, null, 'system');
        if (function_exists('mk_notify_staff')) {
            mk_notify_staff((int) $pay['task_id'], 'payout_failed', 'Auto-payout failed on job #' . (int) $pay['task_id'], $err, nu_url('public/operations.php') . '?view=payouts');
        }
        return ['ok' => false, 'status' => 'failed', 'message' => $err];
    }

    $transferId = (string) $res['transfer_id'];
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT * FROM payments WHERE id = ? FOR UPDATE');
        $lock->execute([(int) $pay['id']]);
        $cur = $lock->fetch();
        if (!$cur || $cur['payout_status'] !== 'pending') {
            $db->rollBack();
            return ['ok' => true, 'status' => 'already_paid', 'transfer_id' => $transferId];
        }
        $newState = $cur['state'] === 'captured' ? 'released' : $cur['state'];
        $db->prepare("UPDATE payments SET state = ?, payout_status = 'paid', payout_ref = ?, released_at = NOW() WHERE id = ? AND payout_status = 'pending'")
            ->execute([$newState, $transferId, (int) $cur['id']]);
        $db->prepare('UPDATE tasks SET payment_status = ? WHERE id = ?')->execute([$newState, (int) $cur['task_id']]);
        mk_payment_event($cur['id'], 'stripe_transfer', $cur['payout_amount'], $transferId, $idem, 'auto-transferred to ' . $acctId);
        try {
            $db->prepare("INSERT INTO provider_payouts (provider_id, payment_id, amount, payout_method, payout_reference, stripe_transfer_id, status, paid_at) VALUES (?,?,?, 'stripe_connect', ?, ?, 'paid', NOW())")
                ->execute([(int) $cur['contractor_id'], (int) $cur['id'], (float) $cur['payout_amount'], $transferId, $transferId]);
        } catch (Throwable $e) {}
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }

    mk_audit('payout.auto_transferred', 'payment', $pay['id'], 'job ' . $taskId . ' -> ' . $transferId, null, 'system');
    if (function_exists('mk_notify')) {
        mk_notify(
            (int) $pay['contractor_id'],
            (int) $pay['task_id'],
            'payout',
            'Payout transferred to your bank',
            '$' . number_format((float) $pay['payout_amount'], 2) . ' was transferred automatically via Stripe (' . $transferId . ').',
            nu_url('public/track.php') . '?id=' . (int) $pay['task_id']
        );
    }
    return ['ok' => true, 'status' => 'paid', 'transfer_id' => $transferId];
}

/** Sweep any pending Stripe payouts for a contractor whose Stripe Connect bank account is active. @return int transferred */
function mk_payout_sweep_contractor($contractorId) {
    $db = mk_db();
    $st = $db->prepare("SELECT task_id FROM payments WHERE contractor_id = ? AND provider = 'stripe' AND payout_status = 'pending' AND payout_amount > 0 ORDER BY id ASC LIMIT 50");
    $st->execute([(int) $contractorId]);
    $count = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tid) {
        $r = mk_payout_execute_transfer((int) $tid);
        if (!empty($r['ok']) && ($r['status'] ?? '') === 'paid') $count++;
    }
    return $count;
}
