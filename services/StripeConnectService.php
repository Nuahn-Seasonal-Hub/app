<?php
// services/StripeConnectService.php — Stripe Connect Express onboarding & automated provider payout transfers.
// Zero raw bank details ever touch Nuahn servers: providers enter banking/KYC directly on connect.stripe.com,
// and Nuahn stores only the Connect account ID (acct_*) and payouts_enabled status.

require_once __DIR__ . '/../includes/marketplace/payments.php';

class StripeConnectService
{
    private string $secretKey;
    private $transport;

    /** @param ?callable $transport Optional mock transport fn(string $method, string $path, array $params, ?string $idem): array{0:int,1:array} */
    public function __construct(?string $secretKey = null, ?callable $transport = null)
    {
        if ($secretKey === null) {
            $cfg = mk_pay_config();
            $secretKey = trim((string) ($cfg['secret'] ?? ''));
        }
        $this->secretKey = $secretKey;
        $this->transport = $transport;
    }

    public function isConfigured(): bool
    {
        if ($this->secretKey === '') return false;
        $isProd = strtolower(trim((string) getenv('APP_ENV'))) === 'production';
        if ($isProd) {
            return (bool) preg_match('/^(sk|rk)_live_/', $this->secretKey);
        }
        return (bool) preg_match('/^(sk|rk)_(test|live)_/', $this->secretKey);
    }

    public static function isValidAccountId(string $id): bool
    {
        return (bool) preg_match('/^acct_[A-Za-z0-9]{8,64}$/', $id);
    }

    public static function isSafeStripeUrl(string $url): bool
    {
        if ($url === '') return false;
        $p = parse_url($url);
        if (!$p || strtolower((string) ($p['scheme'] ?? '')) !== 'https') return false;
        $host = strtolower((string) ($p['host'] ?? ''));
        return $host === 'connect.stripe.com' || $host === 'dashboard.stripe.com';
    }

    /** Idempotently ensure Stripe Connect columns exist on contractor_profiles. */
    public static function ensureSchema(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM `contractor_profiles`")->fetchAll(PDO::FETCH_COLUMN);
            if (!$cols) return;
            $add = [
                'stripe_account_id'         => "ALTER TABLE `contractor_profiles` ADD COLUMN `stripe_account_id` varchar(120) DEFAULT NULL",
                'stripe_payouts_enabled'    => "ALTER TABLE `contractor_profiles` ADD COLUMN `stripe_payouts_enabled` tinyint(1) NOT NULL DEFAULT 0",
                'stripe_details_submitted'  => "ALTER TABLE `contractor_profiles` ADD COLUMN `stripe_details_submitted` tinyint(1) NOT NULL DEFAULT 0",
                'stripe_connect_status'     => "ALTER TABLE `contractor_profiles` ADD COLUMN `stripe_connect_status` varchar(32) NOT NULL DEFAULT 'not_started'",
                'payout_email'              => "ALTER TABLE `contractor_profiles` ADD COLUMN `payout_email` varchar(190) DEFAULT NULL",
                'stripe_connect_updated_at' => "ALTER TABLE `contractor_profiles` ADD COLUMN `stripe_connect_updated_at` datetime DEFAULT NULL",
            ];
            foreach ($add as $col => $sql) {
                if (!in_array($col, $cols, true)) {
                    try { $pdo->exec($sql); } catch (Throwable $e) { error_log('connect schema ' . $col . ': ' . $e->getMessage()); }
                }
            }
        } catch (Throwable $e) {
            error_log('StripeConnectService::ensureSchema: ' . $e->getMessage());
        }
    }

    private function call(string $method, string $path, array $params = [], ?string $idem = null): array
    {
        if ($this->transport !== null) {
            return ($this->transport)($method, $path, $params, $idem);
        }
        $ch = curl_init('https://api.stripe.com/v1' . $path);
        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Stripe-Version: 2024-06-20',
        ];
        if ($idem !== null && $idem !== '') {
            $headers[] = 'Idempotency-Key: ' . $idem;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $j = is_string($raw) ? json_decode($raw, true) : null;
        return [$code, is_array($j) ? $j : []];
    }

    private function errMsg(array $body, string $fallback = 'Stripe Connect could not complete the request.'): string
    {
        $msg = trim((string) ($body['error']['message'] ?? ''));
        return $msg !== '' ? strip_tags(substr($msg, 0, 240)) : $fallback;
    }

    /** Create a Stripe Connect Express account for a Canadian independent contractor. */
    public function createExpressAccount(int $userId, array $user, string $idemKey): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'Stripe Connect is not configured yet.'];
        }
        $params = [
            'type'         => 'express',
            'country'      => 'CA',
            'business_type'=> 'individual',
            'capabilities' => [
                'transfers' => ['requested' => 'true'],
            ],
            'metadata'     => [
                'user_id'  => (string) $userId,
                'platform' => 'nuahn_seasonal_hub',
            ],
        ];
        $email = trim((string) ($user['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !str_ends_with(strtolower($email), '@phone.nuahn.local')) {
            $params['email'] = $email;
        }
        [$code, $body] = $this->call('POST', '/accounts', $params, $idemKey);
        if ($code >= 200 && $code < 300 && !empty($body['id']) && self::isValidAccountId((string) $body['id'])) {
            return ['ok' => true, 'account_id' => (string) $body['id'], 'account' => $body];
        }
        return ['ok' => false, 'message' => $this->errMsg($body, 'Could not create your Stripe payout account.')];
    }

    /** Create a one-time hosted onboarding link on connect.stripe.com for bank account & KYC setup. */
    public function createAccountLink(string $accountId, string $refreshUrl, string $returnUrl): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'Stripe Connect is not configured yet.'];
        }
        if (!self::isValidAccountId($accountId)) {
            return ['ok' => false, 'message' => 'Invalid Stripe account ID.'];
        }
        [$code, $body] = $this->call('POST', '/account_links', [
            'account'     => $accountId,
            'refresh_url' => $refreshUrl,
            'return_url'  => $returnUrl,
            'type'        => 'account_onboarding',
        ]);
        $url = trim((string) ($body['url'] ?? ''));
        if ($code >= 200 && $code < 300 && self::isSafeStripeUrl($url)) {
            return ['ok' => true, 'url' => $url];
        }
        return ['ok' => false, 'message' => $this->errMsg($body, 'Could not generate Stripe bank setup link.')];
    }

    /** Create an Express Dashboard login link so a connected provider can manage their bank account & payouts. */
    public function createLoginLink(string $accountId): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'Stripe Connect is not configured yet.'];
        }
        if (!self::isValidAccountId($accountId)) {
            return ['ok' => false, 'message' => 'Invalid Stripe account ID.'];
        }
        [$code, $body] = $this->call('POST', '/accounts/' . rawurlencode($accountId) . '/login_links', []);
        $url = trim((string) ($body['url'] ?? ''));
        if ($code >= 200 && $code < 300 && self::isSafeStripeUrl($url)) {
            return ['ok' => true, 'url' => $url];
        }
        return ['ok' => false, 'message' => $this->errMsg($body, 'Could not open your Stripe payout dashboard.')];
    }

    /** Retrieve latest Connect account state from Stripe. */
    public function retrieveAccount(string $accountId): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'Stripe Connect is not configured yet.'];
        }
        if (!self::isValidAccountId($accountId)) {
            return ['ok' => false, 'message' => 'Invalid Stripe account ID.'];
        }
        [$code, $body] = $this->call('GET', '/accounts/' . rawurlencode($accountId));
        if ($code === 200 && !empty($body['id'])) {
            return ['ok' => true, 'account' => $body];
        }
        return ['ok' => false, 'message' => $this->errMsg($body, 'Could not refresh Stripe payout account status.')];
    }

    /**
     * Transfer a provider's net job payout from Nuahn's Stripe balance to their connected Express account.
     * Passing $sourceTransaction (charge id ch_*) links the transfer directly to the captured job charge.
     */
    public function createTransfer(
        string $destinationAccountId,
        int $amountCents,
        string $currency,
        array $metadata,
        string $idemKey,
        ?string $sourceTransaction = null
    ): array {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'Stripe Connect is not configured yet.'];
        }
        if (!self::isValidAccountId($destinationAccountId)) {
            return ['ok' => false, 'message' => 'Contractor does not have a valid Stripe Connect account.'];
        }
        if ($amountCents <= 0) {
            return ['ok' => false, 'message' => 'Transfer amount must be positive.'];
        }
        $params = [
            'amount'      => $amountCents,
            'currency'    => strtolower($currency ?: 'cad'),
            'destination' => $destinationAccountId,
            'metadata'    => $metadata,
        ];
        if (!empty($metadata['task_id'])) {
            $params['transfer_group'] = 'task_' . (int) $metadata['task_id'];
        }
        if ($sourceTransaction !== null && preg_match('/^ch_[A-Za-z0-9]+$/', $sourceTransaction)) {
            $params['source_transaction'] = $sourceTransaction;
        }
        [$code, $body] = $this->call('POST', '/transfers', $params, $idemKey);
        if ($code >= 200 && $code < 300 && !empty($body['id'])) {
            return ['ok' => true, 'transfer_id' => (string) $body['id'], 'transfer' => $body];
        }
        return ['ok' => false, 'message' => $this->errMsg($body, 'Stripe transfer could not be created.')];
    }

    /**
     * Persist latest Stripe Connect account status onto contractor_profiles.
     * @return array{applied:bool, became_active:bool, status:string, payouts_enabled:bool, details_submitted:bool}
     */
    public static function applyAccountState(PDO $pdo, int $userId, array $account, string $source = 'return'): array
    {
        self::ensureSchema($pdo);
        $acctId = trim((string) ($account['id'] ?? ''));
        if ($userId <= 0 || !self::isValidAccountId($acctId)) {
            return ['applied' => false, 'became_active' => false, 'status' => 'not_started', 'payouts_enabled' => false, 'details_submitted' => false];
        }

        $payoutsEnabled   = !empty($account['payouts_enabled']);
        $detailsSubmitted = !empty($account['details_submitted']);
        $disabledReason   = trim((string) ($account['requirements']['disabled_reason'] ?? ''));
        $pastDue          = is_array($account['requirements']['past_due'] ?? null) ? $account['requirements']['past_due'] : [];

        if ($payoutsEnabled) {
            $status = 'active';
        } elseif ($disabledReason !== '' || count($pastDue) > 0) {
            $status = 'restricted';
        } elseif ($detailsSubmitted) {
            $status = 'pending';
        } else {
            $status = 'pending';
        }

        $prevSt = $pdo->prepare('SELECT stripe_payouts_enabled, stripe_connect_status FROM contractor_profiles WHERE user_id = ? LIMIT 1');
        $prevSt->execute([$userId]);
        $prev = $prevSt->fetch(PDO::FETCH_ASSOC);
        if (!$prev) {
            $pdo->prepare('INSERT IGNORE INTO contractor_profiles (user_id) VALUES (?)')->execute([$userId]);
            $wasActive = false;
        } else {
            $wasActive = !empty($prev['stripe_payouts_enabled']);
        }

        $pdo->prepare('UPDATE contractor_profiles SET stripe_account_id = ?, stripe_payouts_enabled = ?, stripe_details_submitted = ?, stripe_connect_status = ?, stripe_connect_updated_at = NOW() WHERE user_id = ?')
            ->execute([$acctId, $payoutsEnabled ? 1 : 0, $detailsSubmitted ? 1 : 0, $status, $userId]);

        $becameActive = $payoutsEnabled && !$wasActive;
        if (function_exists('mk_audit')) {
            mk_audit('connect.' . $status, 'contractor', $userId, $acctId . ' via ' . $source, $userId, $source === 'webhook' ? 'system' : 'provider');
        }
        if ($becameActive && function_exists('mk_notify')) {
            mk_notify(
                $userId,
                null,
                'payout',
                'Bank account connected for auto-payouts',
                'Your Stripe payout account is active. Approved jobs will now transfer directly to your bank account.',
                nu_url('public/provider_dashboard.php') . '#earnings'
            );
        }

        return [
            'applied'           => true,
            'became_active'     => $becameActive,
            'status'            => $status,
            'payouts_enabled'   => $payoutsEnabled,
            'details_submitted' => $detailsSubmitted,
        ];
    }
}
