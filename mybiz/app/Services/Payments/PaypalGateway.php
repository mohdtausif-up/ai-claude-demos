<?php
declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\DB;
use App\Services\Money;
use RuntimeException;

/**
 * PayPal driver (Phase 2 leftover, PRD §16): Subscriptions v1 with hosted approval (approve link) and
 * webhook verification via PayPal's verify-webhook-signature API.
 * Env: PAYPAL_CLIENT_ID, PAYPAL_CLIENT_SECRET, PAYPAL_WEBHOOK_ID, PAYPAL_PRODUCT_ID,
 *      PAYPAL_API_BASE (default https://api-m.paypal.com; use https://api-m.sandbox.paypal.com for tests).
 * Webhook URL: {APP_URL}/webhooks/paypal. Events: BILLING.SUBSCRIPTION.ACTIVATED / CANCELLED / SUSPENDED / EXPIRED /
 * PAYMENT.FAILED, PAYMENT.SALE.COMPLETED.
 *
 * Limitations (documented, not silently ignored):
 *  - PayPal cancels subscriptions immediately; cancel-at-period-end is refused rather than left billing.
 *  - Coupons and plan-change credits are not supported on this driver yet.
 *  - Refunds are issued from the PayPal dashboard for now.
 *
 * Status: implemented against PayPal's documented REST API; NOT exercised against a live or sandbox PayPal account.
 */
final class PaypalGateway implements Gateway
{
    private static ?string $token = null;
    private static int $tokenExpires = 0;

    public function key(): string { return 'paypal'; }

    public static function configured(): bool
    {
        return (bool)env('PAYPAL_CLIENT_ID') && (bool)env('PAYPAL_CLIENT_SECRET') && (bool)env('PAYPAL_WEBHOOK_ID') && (bool)env('PAYPAL_PRODUCT_ID');
    }

    public static function apiBase(): string
    {
        return rtrim((string)env('PAYPAL_API_BASE', 'https://api-m.paypal.com'), '/');
    }

    /** Pure: PayPal sends the signing certificate URL in a header; only PayPal-hosted https URLs are fetched. */
    public static function certUrlAllowed(string $url): bool
    {
        $p = parse_url($url);
        return is_array($p) && ($p['scheme'] ?? '') === 'https' && (bool)preg_match('/(^|\.)paypal\.com$/i', (string)($p['host'] ?? ''));
    }

    /**
     * Pure: build the verify-webhook-signature request body from delivery headers. Throws when a required header is absent.
     * @param array<string,string> $headers lower-cased header names
     */
    public static function verificationBody(array $headers, array $event, string $webhookId): array
    {
        $need = ['paypal-auth-algo', 'paypal-cert-url', 'paypal-transmission-id', 'paypal-transmission-sig', 'paypal-transmission-time'];
        foreach ($need as $n) {
            if (empty($headers[$n])) {
                throw new RuntimeException("Missing PayPal header $n");
            }
        }
        if (!self::certUrlAllowed((string)$headers['paypal-cert-url'])) {
            throw new RuntimeException('PayPal certificate URL is not trusted');
        }
        return [
            'auth_algo' => (string)$headers['paypal-auth-algo'],
            'cert_url' => (string)$headers['paypal-cert-url'],
            'transmission_id' => (string)$headers['paypal-transmission-id'],
            'transmission_sig' => (string)$headers['paypal-transmission-sig'],
            'transmission_time' => (string)$headers['paypal-transmission-time'],
            'webhook_id' => $webhookId,
            'webhook_event' => $event,
        ];
    }

    /**
     * Pure: a PAYMENT.SALE.COMPLETED for the first cycle is the activation payment (already recorded by the checkout).
     * A sale made close to the start of the current period is treated as that first payment.
     */
    public static function isActivationSale(string $saleTime, ?string $periodStart, int $graceSeconds = 86400): bool
    {
        if ($periodStart === null) {
            return true;
        }
        $t = strtotime($saleTime);
        $s = strtotime($periodStart . ' UTC');
        return $t === false || $s === false || $t < $s + $graceSeconds;
    }

    public function createCheckout(array $checkout, array $plan, array $user, string $successUrl, string $cancelUrl): array
    {
        $off = round((float)$checkout['list_amount'] - (float)$checkout['amount'], 2);
        if ($off > 0) {
            throw new RuntimeException('Coupons and plan-change credits are not available with PayPal yet. Remove the code or choose another payment method.');
        }
        $cur = strtoupper((string)$checkout['currency']);
        $planId = $this->planId($cur, (string)$checkout['interval'], Money::toMinor((float)$checkout['list_amount'], $cur), (string)$plan['name']);
        $sub = $this->request('POST', '/v1/billing/subscriptions', [
            'plan_id' => $planId,
            'custom_id' => (string)$checkout['ref'],
            'application_context' => [
                'brand_name' => 'BizPage',
                'user_action' => 'SUBSCRIBE_NOW',
                'shipping_preference' => 'NO_SHIPPING',
                'return_url' => $successUrl,
                'cancel_url' => $cancelUrl,
            ],
        ], 'checkout-' . $checkout['ref']);
        foreach ($sub['links'] ?? [] as $link) {
            if (($link['rel'] ?? '') === 'approve' && !empty($link['href'])) {
                return ['url' => (string)$link['href'], 'session_id' => (string)$sub['id']];
            }
        }
        throw new RuntimeException('PayPal did not return an approval link.');
    }

    /** Find or create the PayPal billing plan for one price point (cached in gateway_plans). */
    private function planId(string $currency, string $interval, int $minor, string $name): string
    {
        $key = $currency . ':' . $interval . ':' . $minor;
        $cached = DB::value('SELECT gateway_plan_id FROM gateway_plans WHERE gateway = ? AND price_key = ?', ['paypal', $key]);
        if ($cached) {
            return (string)$cached;
        }
        $unit = $interval === 'year' ? 'YEAR' : 'MONTH';
        $value = number_format($minor / (10 ** Money::minorUnits($currency)), Money::minorUnits($currency), '.', '');
        $plan = $this->request('POST', '/v1/billing/plans', [
            'product_id' => (string)env('PAYPAL_PRODUCT_ID'),
            'name' => 'BizPage ' . $name . ' (' . strtolower($unit) . 'ly)',
            'status' => 'ACTIVE',
            'billing_cycles' => [[
                'frequency' => ['interval_unit' => $unit, 'interval_count' => 1],
                'tenure_type' => 'REGULAR',
                'sequence' => 1,
                'total_cycles' => 0,
                'pricing_scheme' => ['fixed_price' => ['value' => $value, 'currency_code' => $currency]],
            ]],
            'payment_preferences' => ['auto_bill_outstanding' => true, 'setup_fee_failure_action' => 'CANCEL', 'payment_failure_threshold' => 3],
        ]);
        DB::query('INSERT IGNORE INTO gateway_plans (gateway, price_key, gateway_plan_id) VALUES (?, ?, ?)', ['paypal', $key, $plan['id']]);
        return (string)$plan['id'];
    }

    public function parseWebhook(string $rawBody, array $headers): array
    {
        $h = array_change_key_case($headers, CASE_LOWER);
        $e = json_decode($rawBody, true);
        if (!is_array($e) || empty($e['id'])) {
            throw new RuntimeException('Malformed PayPal event');
        }
        $body = self::verificationBody($h, $e, (string)env('PAYPAL_WEBHOOK_ID', ''));
        $res = $this->request('POST', '/v1/notifications/verify-webhook-signature', $body);
        if (($res['verification_status'] ?? '') !== 'SUCCESS') {
            throw new RuntimeException('Invalid PayPal signature');
        }
        $id = (string)$e['id'];
        $r = $e['resource'] ?? [];
        switch ($e['event_type'] ?? '') {
            case 'BILLING.SUBSCRIPTION.ACTIVATED':
                return ['id' => $id, 'type' => 'checkout.completed', 'checkout_ref' => (string)($r['custom_id'] ?? ''),
                    'sub_id' => (string)($r['id'] ?? ''), 'customer_id' => (string)($r['subscriber']['payer_id'] ?? '') ?: null, 'payment_ref' => null];
            case 'PAYMENT.SALE.COMPLETED':
                $subId = (string)($r['billing_agreement_id'] ?? '');
                $since = $this->periodStart($subId);
                if (self::isActivationSale((string)($r['create_time'] ?? ''), $since)) {
                    return ['id' => $id, 'type' => 'ignored', 'raw_type' => 'PAYMENT.SALE.COMPLETED(activation)'];
                }
                return ['id' => $id, 'type' => 'invoice.paid', 'sub_id' => $subId,
                    'amount' => (float)($r['amount']['total'] ?? 0), 'period_start' => null, 'period_end' => null,
                    'payment_ref' => (string)($r['id'] ?? '') ?: null];
            case 'BILLING.SUBSCRIPTION.PAYMENT.FAILED':
                $subId = (string)($r['id'] ?? '');
                return ['id' => $id, 'type' => 'invoice.failed', 'sub_id' => $subId,
                    'amount' => (float)DB::value("SELECT amount FROM subscriptions WHERE gateway = 'paypal' AND gateway_sub_id = ?", [$subId]),
                    'next_attempt_at' => null];
            case 'BILLING.SUBSCRIPTION.CANCELLED':
            case 'BILLING.SUBSCRIPTION.SUSPENDED':
            case 'BILLING.SUBSCRIPTION.EXPIRED':
                return ['id' => $id, 'type' => 'subscription.cancelled', 'sub_id' => (string)($r['id'] ?? '')];
            default:
                return ['id' => $id, 'type' => 'ignored', 'raw_type' => (string)($e['event_type'] ?? '')];
        }
    }

    private function periodStart(string $subId): ?string
    {
        if ($subId === '') {
            return null;
        }
        $v = DB::value("SELECT current_period_start FROM subscriptions WHERE gateway = 'paypal' AND gateway_sub_id = ?", [$subId]);
        return $v ? (string)$v : null;
    }

    public function cancelAtPeriodEnd(array $subscription, bool $cancel): void
    {
        if ($cancel) {
            throw new RuntimeException('PayPal subscriptions cannot be cancelled at period end yet. Contact support to cancel.');
        }
        throw new RuntimeException('PayPal cannot withdraw a scheduled cancellation. Start a new subscription from the plans page.');
    }

    public function cancelNow(array $subscription): void
    {
        if ($subscription['gateway_sub_id']) {
            $this->request('POST', '/v1/billing/subscriptions/' . rawurlencode((string)$subscription['gateway_sub_id']) . '/cancel',
                ['reason' => 'Cancelled by the account owner']);
        }
    }

    public function refund(array $invoice): void
    {
        throw new RuntimeException('Refunds for PayPal payments are issued from the PayPal dashboard for now.');
    }

    private function accessToken(): string
    {
        if (self::$token !== null && time() < self::$tokenExpires - 60) {
            return self::$token;
        }
        $ch = curl_init(self::apiBase() . '/v1/oauth2/token');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERPWD => env('PAYPAL_CLIENT_ID') . ':' . env('PAYPAL_CLIENT_SECRET'),
            CURLOPT_POSTFIELDS => 'grant_type=client_credentials',
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if ($code >= 300 || empty($data['access_token'])) {
            throw new RuntimeException('PayPal authentication failed (HTTP ' . $code . ')');
        }
        self::$token = (string)$data['access_token'];
        self::$tokenExpires = time() + (int)($data['expires_in'] ?? 300);
        return self::$token;
    }

    private function request(string $method, string $path, array $body, ?string $requestId = null): array
    {
        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $this->accessToken()];
        if ($requestId) {
            $headers[] = 'PayPal-Request-Id: ' . substr(hash('sha256', $requestId), 0, 40);
        }
        $ch = curl_init(self::apiBase() . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body ? jencode($body) : '{}',
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if ($code >= 300 || !is_array($data)) {
            throw new RuntimeException('PayPal error: ' . ($data['message'] ?? "HTTP $code"));
        }
        return $data;
    }
}
