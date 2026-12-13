<?php
// public/create_checkout_session.php — Create a Stripe Checkout Session for a subscription plan.
// Uses mk_pay_config() (env vars or config/payments.local.php) and direct cURL (no extra Composer SDK needed).
require_once("../config/init.php");
require_once("../config/csrf.php");
require_once("../includes/marketplace/payments.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . nu_url("public/plans.php"));
    exit;
}

if (!mk_csrf_ok() && !csrf_validate($_POST['_csrf'] ?? $_POST['csrf_token'] ?? null)) {
    flashError('Invalid security token. Please try again.');
    header("Location: " . nu_url("public/plans.php"));
    exit;
}

$userId = (int) $_SESSION['user_id'];
$userRole = (string) ($_SESSION['role'] ?? '');
$planId = (int) ($_POST['plan_id'] ?? 0);
if ($planId <= 0) {
    flashError('Invalid subscription plan.');
    header("Location: " . nu_url("public/plans.php"));
    exit;
}

try {
    $payMode = mk_pay_mode();
} catch (Throwable $e) {
    flashError('Card payments are temporarily unavailable.');
    header("Location: " . nu_url("public/plans.php"));
    exit;
}
$cfg = mk_pay_config();
if ($payMode !== 'stripe' || empty($cfg['secret'])) {
    flashError('Live Stripe checkout is not enabled right now.');
    header("Location: " . nu_url("public/plans.php"));
    exit;
}

$uStmt = $pdo->prepare("SELECT id, firstname, lastname, name, email, role FROM users WHERE id = ? LIMIT 1");
$uStmt->execute([$userId]);
$user = $uStmt->fetch(PDO::FETCH_ASSOC);

$pStmt = $pdo->prepare("SELECT * FROM subscription_plans WHERE id = ? LIMIT 1");
$pStmt->execute([$planId]);
$plan = $pStmt->fetch(PDO::FETCH_ASSOC);

if (!$user || !$plan || empty($plan['stripe_price_id'])) {
    flashError('Subscription plan is not ready for Stripe checkout.');
    header("Location: " . nu_url("public/plans.php"));
    exit;
}
if (!empty($plan['role']) && $plan['role'] !== $userRole && !in_array($userRole, STAFF_ROLES, true)) {
    flashError('That subscription plan is not available for your account role.');
    header("Location: " . nu_url("public/plans.php"));
    exit;
}
// Block duplicate active subscriptions for the same user
try {
    $dupSub = $pdo->prepare("SELECT id FROM user_subscriptions WHERE user_id = ? AND status = 'active' LIMIT 1");
    $dupSub->execute([$userId]);
    if ($dupSub->fetchColumn()) {
        flashError('You already have an active subscription.');
        header("Location: " . nu_url("public/plans.php"));
        exit;
    }
} catch (Throwable $e) {}

$stripePost = function (string $path, array $params, string $idemKey) use ($cfg): array {
    $ch = curl_init('https://api.stripe.com/v1' . $path);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $cfg['secret'],
            'Stripe-Version: 2024-06-20',
            'Idempotency-Key: ' . $idemKey,
        ],
    ]);
    $raw  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = $raw ? (json_decode((string) $raw, true) ?: []) : [];
    return [$code, $data];
};

// Reuse existing Stripe customer if present
$customerId = '';
try {
    $sStmt = $pdo->prepare("
        SELECT stripe_customer_id FROM user_subscriptions
        WHERE user_id = ? AND stripe_customer_id IS NOT NULL AND stripe_customer_id <> ''
        ORDER BY id DESC LIMIT 1
    ");
    $sStmt->execute([$userId]);
    $customerId = (string) ($sStmt->fetchColumn() ?: '');
} catch (Throwable $e) {
}

if ($customerId === '') {
    $fullName = trim(($user['firstname'] ?? '') . ' ' . ($user['lastname'] ?? '')) ?: ($user['name'] ?? '');
    [$cCode, $cData] = $stripePost('/customers', [
        'email'                  => $user['email'],
        'name'                   => $fullName,
        'metadata[user_id]'      => (string) $userId,
    ], 'cust-' . $userId);
    if ($cCode >= 200 && $cCode < 300 && !empty($cData['id'])) {
        $customerId = (string) $cData['id'];
    }
}

$sessionParams = [
    'mode'                       => 'subscription',
    'line_items[0][price]'       => $plan['stripe_price_id'],
    'line_items[0][quantity]'    => '1',
    'success_url'                => nu_app_url('public/plans.php') . '?checkout=success',
    'cancel_url'                 => nu_app_url('public/plans.php') . '?checkout=cancelled',
    'metadata[user_id]'          => (string) $userId,
    'metadata[plan_id]'          => (string) $planId,
];
if ($customerId !== '') {
    $sessionParams['customer'] = $customerId;
} else {
    $sessionParams['customer_email'] = $user['email'];
}

$bucket = (int) floor(time() / 300);
[$code, $session] = $stripePost('/checkout/sessions', $sessionParams, 'cs-' . $userId . '-' . $planId . '-' . $bucket);
if ($code >= 200 && $code < 300 && !empty($session['url'])) {
    header('Location: ' . $session['url']);
    exit;
}

flashError($session['error']['message'] ?? 'Unable to start Stripe checkout session.');
header("Location: " . nu_url("public/plans.php"));
exit;
