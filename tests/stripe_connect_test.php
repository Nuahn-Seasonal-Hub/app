<?php
// Run: php tests/stripe_connect_test.php
// Verifies StripeConnectService (Express onboarding, AccountLink, LoginLink, Transfers) and automated payout wiring with mock transport.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../services/StripeConnectService.php';

$pass = 0; $fail = 0;
function sc_check($name, $cond, $detail = '') {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  PASS $name\n"; }
    else { $fail++; echo "  FAIL $name" . ($detail !== '' ? " ($detail)" : '') . "\n"; }
}

echo "== StripeConnectService Guards\n";
putenv('APP_ENV=local');
sc_check('accepts sk_test_ in local env', (new StripeConnectService('sk_test_1234567890'))->isConfigured() === true);
putenv('APP_ENV=production');
sc_check('rejects sk_test_ in production env', (new StripeConnectService('sk_test_1234567890'))->isConfigured() === false);
sc_check('accepts sk_live_ in production env', (new StripeConnectService('sk_live_1234567890'))->isConfigured() === true);
putenv('APP_ENV=local');
sc_check('rejects empty key', (new StripeConnectService(''))->isConfigured() === false);

sc_check('isValidAccountId accepts acct_12345678', StripeConnectService::isValidAccountId('acct_12345678') === true);
sc_check('isValidAccountId rejects path traversal', StripeConnectService::isValidAccountId('acct_123/../x') === false);
sc_check('isSafeStripeUrl accepts connect.stripe.com', StripeConnectService::isSafeStripeUrl('https://connect.stripe.com/setup/e/acct_123/abc') === true);
sc_check('isSafeStripeUrl accepts dashboard.stripe.com', StripeConnectService::isSafeStripeUrl('https://dashboard.stripe.com/express/acct_123') === true);
sc_check('isSafeStripeUrl rejects evil domain', StripeConnectService::isSafeStripeUrl('https://evil.example/setup') === false);
sc_check('isSafeStripeUrl rejects http scheme', StripeConnectService::isSafeStripeUrl('http://connect.stripe.com/setup') === false);

echo "== Express Account, Links & Transfer (Mock Transport)\n";
$calls = [];
$mock = function (string $method, string $path, array $params, ?string $idem) use (&$calls) {
    $calls[] = [$method, $path, $params, $idem];
    if ($method === 'POST' && $path === '/accounts') {
        return [200, ['id' => 'acct_1NuahnTest01', 'payouts_enabled' => false, 'details_submitted' => false]];
    }
    if ($method === 'POST' && $path === '/account_links') {
        return [200, ['url' => 'https://connect.stripe.com/setup/e/acct_1NuahnTest01/xyz']];
    }
    if ($method === 'POST' && $path === '/accounts/acct_1NuahnTest01/login_links') {
        return [200, ['url' => 'https://dashboard.stripe.com/express/acct_1NuahnTest01']];
    }
    if ($method === 'GET' && $path === '/accounts/acct_1NuahnTest01') {
        return [200, ['id' => 'acct_1NuahnTest01', 'payouts_enabled' => true, 'details_submitted' => true]];
    }
    if ($method === 'POST' && $path === '/transfers') {
        return [200, ['id' => 'tr_1NuahnPayout01', 'amount' => $params['amount'], 'destination' => $params['destination']]];
    }
    return [400, ['error' => ['message' => 'Unexpected mock call']]];
};

$svc = new StripeConnectService('sk_test_mock_key', $mock);

$acct = $svc->createExpressAccount(42, ['email' => 'pro@nuahn.ca'], 'connect-acct-u42');
sc_check('createExpressAccount returns valid acct_ id', !empty($acct['ok']) && $acct['account_id'] === 'acct_1NuahnTest01');
sc_check('createExpressAccount sets country CA + express + transfers capability',
    $calls[0][2]['type'] === 'express' && $calls[0][2]['country'] === 'CA' && ($calls[0][2]['capabilities']['transfers']['requested'] ?? '') === 'true' && $calls[0][3] === 'connect-acct-u42');

$svc->createExpressAccount(43, ['email' => '5551234@phone.nuahn.local'], 'connect-acct-u43');
sc_check('createExpressAccount omits placeholder @phone.nuahn.local email', !isset($calls[1][2]['email']));

$lnk = $svc->createAccountLink('acct_1NuahnTest01', 'https://nuahnseasonalhub.com/r', 'https://nuahnseasonalhub.com/ok');
sc_check('createAccountLink returns hosted connect.stripe.com URL', !empty($lnk['ok']) && strpos($lnk['url'], 'https://connect.stripe.com/') === 0);

$dash = $svc->createLoginLink('acct_1NuahnTest01');
sc_check('createLoginLink returns dashboard.stripe.com URL', !empty($dash['ok']) && strpos($dash['url'], 'https://dashboard.stripe.com/') === 0);

$ret = $svc->retrieveAccount('acct_1NuahnTest01');
sc_check('retrieveAccount returns payouts_enabled=true', !empty($ret['ok']) && !empty($ret['account']['payouts_enabled']));

$tr = $svc->createTransfer('acct_1NuahnTest01', 8800, 'CAD', ['task_id' => '101', 'payment_id' => '55'], 'tr-pay-55-8800', 'ch_3NuahnCharge01');
sc_check('createTransfer returns tr_ id and links source_transaction',
    !empty($tr['ok']) && $tr['transfer_id'] === 'tr_1NuahnPayout01'
    && $calls[5][2]['amount'] === 8800 && $calls[5][2]['currency'] === 'cad'
    && $calls[5][2]['source_transaction'] === 'ch_3NuahnCharge01'
    && $calls[5][2]['transfer_group'] === 'task_101'
    && $calls[5][3] === 'tr-pay-55-8800');

$badTr = $svc->createTransfer('acct_1NuahnTest01', 0, 'CAD', [], 'k0');
sc_check('createTransfer rejects zero amount', empty($badTr['ok']));

echo "== Wiring & Static Invariants\n";
$paySrc = file_get_contents(__DIR__ . '/../includes/marketplace/payments.php');
$whSrc  = file_get_contents(__DIR__ . '/../public/stripe_webhook.php');
$jobSrc = file_get_contents(__DIR__ . '/../includes/marketplace/jobs.php');

sc_check('mk_payment_capture triggers mk_payout_execute_transfer automatically', strpos($paySrc, 'mk_payout_execute_transfer($taskId') !== false);
sc_check('stripe_webhook handles account.updated + sweeps pending payouts', strpos($whSrc, "case 'account.updated':") !== false && strpos($whSrc, 'mk_payout_sweep_contractor') !== false);
sc_check('stripe_webhook handles transfer.reversed and payout.failed', strpos($whSrc, "case 'transfer.reversed':") !== false && strpos($whSrc, "case 'payout.failed':") !== false);
sc_check('mk_cron_run includes automated pending Stripe payout sweep', strpos($jobSrc, 'mk_payout_execute_transfer') !== false);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
