<?php
declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\DB;
use App\Services\Money;
use RuntimeException;

/**
 * Razorpay driver (Phase 2 leftover, PRD §16): hosted Subscriptions checkout (short_url) and signed webhooks.
 * Env: RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET, RAZORPAY_WEBHOOK_SECRET. Webhook URL: {APP_URL}/webhooks/razorpay
 * Events: subscription.charged, subscription.pending, subscription.halted, subscription.cancelled, subscription.completed.
 *
 * Limitations (documented, not silently ignored):
 *  - Coupons and plan-change credits cannot be expressed as a Razorpay subscription discount here, so such checkouts fail.
 *  - A scheduled cancellation can be set (cancel at cycle end) but not withdrawn; start a new subscription instead.
 *
 * Status: implemented against Razorpay's documented REST API; NOT exercised against a live Razorpay account.
 */
final class RazorpayGateway implements Gateway
{
    private const API = 'https://api.razorpay.com/v1';

    public function key(): string { return 'razorpay'; }

    public static function configured(): bool
    {
        return (bool)env('RAZORPAY_KEY_ID') && (bool)env('RAZORPAY_KEY_SECRET') && (bool)env('RAZORPAY_WEBHOOK_SECRET');
    }

    /** Pure: X-Razorpay-Signature is hex HMAC-SHA256 of the raw body with the webhook secret. */
    public static function verifySignature(string $rawBody, string $signature, string $secret): bool
    {
        if ($signature === '' || $secret === '') {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower(trim($signature)));
    }

    /** Pure: how many billing cycles a subscription is allowed to run (Razorpay requires total_count). */
    public static function totalCount(string $interval): int
    {
        return $interval === 'year' ? 10 : 120;
    }

    public function createCheckout(array $checkout, array $plan, array $user, string $successUrl, string $cancelUrl): array
    {
        $off = round((float)$checkout['list_amount'] - (float)$checkout['amount'], 2);
        if ($off > 0) {
            throw new RuntimeException('Coupons and plan-change credits are not available with Razorpay yet. Remove the code or choose another payment method.');
        }
        $cur = strtoupper((string)$checkout['currency']);
        $planId = $this->planId($cur, (string)$checkout['interval'], Money::toMinor((float)$checkout['list_amount'], $cur), (string)$plan['name']);
        $sub = $this->request('POST', '/subscriptions', [
            'plan_id' => $planId,
            'total_count' => self::totalCount((string)$checkout['interval']),
            'customer_notify' => 1,
            'notes' => ['ref' => $checkout['ref']],
        ]);
        if (empty($sub['short_url'])) {
            throw new RuntimeException('Razorpay did not return a checkout link.');
        }
        return ['url' => $sub['short_url'], 'session_id' => (string)$sub['id']];
    }

    /** Find or create the Razorpay plan for one price point (cached in gateway_plans). */
    private function planId(string $currency, string $interval, int $minor, string $name): string
    {
        $key = $currency . ':' . $interval . ':' . $minor;
        $cached = DB::value('SELECT gateway_plan_id FROM gateway_plans WHERE gateway = ? AND price_key = ?', ['razorpay', $key]);
        if ($cached) {
            return (string)$cached;
        }
        $plan = $this->request('POST', '/plans', [
            'period' => $interval === 'year' ? 'yearly' : 'monthly',
            'interval' => 1,
            'item' => ['name' => 'BizPage ' . $name, 'amount' => $minor, 'currency' => $currency],
        ]);
        DB::query('INSERT IGNORE INTO gateway_plans (gateway, price_key, gateway_plan_id) VALUES (?, ?, ?)', ['razorpay', $key, $plan['id']]);
        return (string)$plan['id'];
    }

    /**
     * Verify X-Razorpay-Signature and normalise. Event id comes from X-Razorpay-Event-Id when present,
     * otherwise a hash of the body (duplicate deliveries are still detected by handleEvent).
     */
    public function parseWebhook(string $rawBody, array $headers): array
    {
        $h = array_change_key_case($headers, CASE_LOWER);
        if (!self::verifySignature($rawBody, (string)($h['x-razorpay-signature'] ?? ''), (string)env('RAZORPAY_WEBHOOK_SECRET', ''))) {
            throw new RuntimeException('Invalid Razorpay signature');
        }
        $e = json_decode($rawBody, true);
        if (!is_array($e)) {
            throw new RuntimeException('Malformed Razorpay event');
        }
        $id = (string)($h['x-razorpay-event-id'] ?? '') ?: 'rzp_' . hash('sha256', $rawBody);
        $sub = $e['payload']['subscription']['entity'] ?? [];
        $pay = $e['payload']['payment']['entity'] ?? [];
        $subId = (string)($sub['id'] ?? '');

        switch ($e['event'] ?? '') {
            case 'subscription.charged':
                // The first charge completes the checkout; later charges are renewals.
                if ((int)($sub['paid_count'] ?? 0) <= 1) {
                    return ['id' => $id, 'type' => 'checkout.completed', 'checkout_ref' => (string)($sub['notes']['ref'] ?? ''),
                        'sub_id' => $subId, 'customer_id' => null, 'payment_ref' => (string)($pay['id'] ?? '') ?: null];
                }
                return ['id' => $id, 'type' => 'invoice.paid', 'sub_id' => $subId,
                    'amount' => Money::fromMinor((int)($pay['amount'] ?? 0), (string)($pay['currency'] ?? 'INR')),
                    'period_start' => isset($sub['current_start']) ? gmdate('Y-m-d H:i:s', (int)$sub['current_start']) : null,
                    'period_end' => isset($sub['current_end']) ? gmdate('Y-m-d H:i:s', (int)$sub['current_end']) : null,
                    'payment_ref' => (string)($pay['id'] ?? '') ?: null];
            case 'subscription.pending':
            case 'subscription.halted':
                return ['id' => $id, 'type' => 'invoice.failed', 'sub_id' => $subId,
                    'amount' => $this->localAmount($subId), 'next_attempt_at' => null];
            case 'subscription.cancelled':
            case 'subscription.completed':
                return ['id' => $id, 'type' => 'subscription.cancelled', 'sub_id' => $subId];
            default:
                return ['id' => $id, 'type' => 'ignored', 'raw_type' => (string)($e['event'] ?? '')];
        }
    }

    /** Failed-payment webhooks carry no amount; use the amount we charge for this subscription. */
    private function localAmount(string $subId): float
    {
        return (float)DB::value("SELECT amount FROM subscriptions WHERE gateway = 'razorpay' AND gateway_sub_id = ?", [$subId]);
    }

    public function cancelAtPeriodEnd(array $subscription, bool $cancel): void
    {
        if (!$cancel) {
            throw new RuntimeException('Razorpay cannot withdraw a scheduled cancellation. Start a new subscription from the plans page.');
        }
        if ($subscription['gateway_sub_id']) {
            $this->request('POST', '/subscriptions/' . rawurlencode((string)$subscription['gateway_sub_id']) . '/cancel', ['cancel_at_cycle_end' => 1]);
        }
    }

    public function cancelNow(array $subscription): void
    {
        if ($subscription['gateway_sub_id']) {
            $this->request('POST', '/subscriptions/' . rawurlencode((string)$subscription['gateway_sub_id']) . '/cancel', ['cancel_at_cycle_end' => 0]);
        }
    }

    public function refund(array $invoice): void
    {
        if (!$invoice['gateway_ref'] || !str_starts_with((string)$invoice['gateway_ref'], 'pay_')) {
            throw new RuntimeException('This invoice has no Razorpay payment to refund.');
        }
        $this->request('POST', '/payments/' . rawurlencode((string)$invoice['gateway_ref']) . '/refund', []);
    }

    private function request(string $method, string $path, array $body): array
    {
        $ch = curl_init(self::API . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERPWD => env('RAZORPAY_KEY_ID') . ':' . env('RAZORPAY_KEY_SECRET'),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);
        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body ? jencode($body) : '{}');
        }
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if ($code >= 300 || !is_array($data)) {
            // Never echo request bodies or credentials; the gateway's own description is safe to show.
            throw new RuntimeException('Razorpay error: ' . ($data['error']['description'] ?? "HTTP $code"));
        }
        return $data;
    }
}
