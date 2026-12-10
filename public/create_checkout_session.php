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

if (!csrf_validate($_POST['_csrf'] ?? $_POST['csrf_token'] ?? null)) {
    $_SESSION['flash_error'] = 'Invalid security token. Please try again.';
    header("Location: " . nu_url("public/plans.php"));
    exit;
}

$userId = (int) $_SESSION['user_id'];
$planId = (int) ($_POST['plan_id'] ?? 0);
if ($planId <= 0) {
    $_SESSION['flash_error'] = 'Invalid subscription plan.';
    header("Location: " . nu_url("public/plans.php"));
    exit;
}

$cfg = mk_pay_config();
if (empty($cfg['secret'])) {
    $_SESSION['flash_error'] = 'Stripe is not configured yet. Supply STRIPE_SECRET_KEY in environment or config/payments.local.php.';
    header("Location: " . nu_url("public/plans.php"));
    exit;
}

$uStmt = $pdo->prepare("
    SELECT id, firstname, lastname, name, email
    FROM users WHERE id = ? LIMIT 1
");
$uStmt->execute([$userId]);
$user = $uStmt->fetch(PDO::FETCH_ASSOC);

$pStmt = $pdo->prepare("SELECT * FROM subscription_plans WHERE id = ? LIMIT 1");
$pStmt->execute([$planId]);
$plan = $pStmt->fetch(PDO::FETCH_ASSOC);

if (!$user || !$plan || empty($plan['stripe_price_id'])) {
    $_SESSION['flash_error'] = 'Subscription plan is not ready for Stripe checkout.';
    header("Location: " . nu_url("public/plans.php"));
    exit;
}

$stripePost = function (string $path, array $params) use ($cfg): array {
    $ch = curl_init('https://api.stripe.com/v1' . $path);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_USERPWD        => $cfg['secret'] . ':',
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
    ]);
    if ($cCode >= 200 && $cCode < 300 && !empty($cData['id'])) {
        $customerId = (string) $cData['id'];
    }
}

$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseUrl = $scheme . '://' . $host;

$sessionParams = [
    'mode'                       => 'subscription',
    'line_items[0][price]'       => $plan['stripe_price_id'],
    'line_items[0][quantity]'    => '1',
    'success_url'                => $baseUrl . nu_url('public/plans.php') . '?checkout=success',
    'cancel_url'                 => $baseUrl . nu_url('public/plans.php') . '?checkout=cancelled',
    'metadata[user_id]'          => (string) $userId,
    'metadata[plan_id]'          => (string) $planId,
];
if ($customerId !== '') {
    $sessionParams['customer'] = $customerId;
} else {
    $sessionParams['customer_email'] = $user['email'];
}

[$code, $session] = $stripePost('/checkout/sessions', $sessionParams);
if ($code >= 200 && $code < 300 && !empty($session['url'])) {
    header('Location: ' . $session['url']);
    exit;
}

$_SESSION['flash_error'] = $session['error']['message'] ?? 'Unable to start Stripe checkout session.';
header("Location: " . nu_url("public/plans.php"));
exit;
