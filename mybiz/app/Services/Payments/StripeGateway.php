<?php
declare(strict_types=1);

namespace App\Services\Payments;

use RuntimeException;

/**
 * Stripe driver: Checkout Sessions in subscription mode with inline price_data, signed webhooks.
 * Env: STRIPE_SECRET_KEY, STRIPE_WEBHOOK_SECRET. Webhook URL: {APP_URL}/webhooks/stripe
 * Events used: checkout.session.completed, invoice.paid, invoice.payment_failed, customer.subscription.deleted.
 */
final class StripeGateway implements Gateway
{
    private const API = 'https://api.stripe.com/v1';
    private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
    private const TOLERANCE = 300;

    public function key(): string { return 'stripe'; }

    public static function configured(): bool
    {
        return (bool)env('STRIPE_SECRET_KEY') && (bool)env('STRIPE_WEBHOOK_SECRET');
    }

    public static function toMinor(float $amount, string $currency): int
    {
        return in_array(strtoupper($currency), self::ZERO_DECIMAL, true) ? (int)round($amount) : (int)round($amount * 100);
    }

    public static function fromMinor(int $amount, string $currency): float
    {
        return in_array(strtoupper($currency), self::ZERO_DECIMAL, true) ? (float)$amount : $amount / 100;
    }

    public function createCheckout(array $checkout, array $plan, array $user, string $successUrl, string $cancelUrl): array
    {
        $cur = strtolower($checkout['currency']);
        $params = [
            'mode' => 'subscription',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => $checkout['ref'],
            'customer_email' => $user['email'],
            'metadata[ref]' => $checkout['ref'],
            'subscription_data[metadata][ref]' => $checkout['ref'],
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => $cur,
            'line_items[0][price_data][unit_amount]' => self::toMinor((float)$checkout['list_amount'], $cur),
            'line_items[0][price_data][recurring][interval]' => $checkout['interval'],
            'line_items[0][price_data][product_data][name]' => 'BizPage ' . $plan['name'],
        ];
        $off = round((float)$checkout['list_amount'] - (float)$checkout['amount'], 2);
        if ($off > 0) {
            // One-time discount for coupon + proration credit; renewals bill the full price.
            $coupon = $this->request('POST', '/coupons', [
                'amount_off' => self::toMinor($off, $cur), 'currency' => $cur, 'duration' => 'once',
                'name' => 'BizPage first-payment adjustment', 'max_redemptions' => 1,
            ]);
            $params['discounts[0][coupon]'] = $coupon['id'];
        }
        $s = $this->request('POST', '/checkout/sessions', $params);
        return ['url' => $s['url'], 'session_id' => $s['id']];
    }

    /** Verify Stripe-Signature (t=..., v1=...) over "t.payload" with the endpoint secret. */
    public static function verifySignature(string $payload, string $header, string $secret, ?int $now = null): bool
    {
        $parts = [];
        foreach (explode(',', $header) as $kv) {
            [$k, $v] = array_pad(explode('=', trim($kv), 2), 2, '');
            $parts[$k][] = $v;
        }
        $t = (int)($parts['t'][0] ?? 0);
        if (!$t || abs(($now ?? time()) - $t) > self::TOLERANCE) {
            return false;
        }
        $expected = hash_hmac('sha256', $t . '.' . $payload, $secret);
        foreach ($parts['v1'] ?? [] as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }
        return false;
    }

    public function parseWebhook(string $rawBody, array $headers): array
    {
        if (!self::verifySignature($rawBody, (string)($headers['stripe-signature'] ?? ''), (string)env('STRIPE_WEBHOOK_SECRET', ''))) {
            throw new RuntimeException('Invalid Stripe signature');
        }
        $e = json_decode($rawBody, true);
        $o = $e['data']['object'] ?? [];
        $id = (string)($e['id'] ?? '');
        switch ($e['type'] ?? '') {
            case 'checkout.session.completed':
                return ['id' => $id, 'type' => 'checkout.completed', 'checkout_ref' => $o['client_reference_id'] ?? ($o['metadata']['ref'] ?? ''),
                    'sub_id' => $o['subscription'] ?? null, 'customer_id' => $o['customer'] ?? null, 'payment_ref' => $o['payment_intent'] ?? ($o['invoice'] ?? null)];
            case 'invoice.paid':
                if (($o['billing_reason'] ?? '') === 'subscription_create') {
                    return ['id' => $id, 'type' => 'ignored', 'raw_type' => 'invoice.paid(create)']; // handled by checkout.completed
                }
                $line = $o['lines']['data'][0]['period'] ?? [];
                return ['id' => $id, 'type' => 'invoice.paid', 'sub_id' => $o['subscription'] ?? null,
                    'amount' => self::fromMinor((int)($o['amount_paid'] ?? 0), (string)($o['currency'] ?? 'usd')),
                    'period_start' => isset($line['start']) ? gmdate('Y-m-d H:i:s', (int)$line['start']) : null,
                    'period_end' => isset($line['end']) ? gmdate('Y-m-d H:i:s', (int)$line['end']) : null,
                    'payment_ref' => $o['payment_intent'] ?? ($o['id'] ?? null)];
            case 'invoice.payment_failed':
                return ['id' => $id, 'type' => 'invoice.failed', 'sub_id' => $o['subscription'] ?? null,
                    'amount' => self::fromMinor((int)($o['amount_due'] ?? 0), (string)($o['currency'] ?? 'usd')),
                    'next_attempt_at' => !empty($o['next_payment_attempt']) ? gmdate('Y-m-d H:i:s', (int)$o['next_payment_attempt']) : null];
            case 'customer.subscription.deleted':
                return ['id' => $id, 'type' => 'subscription.cancelled', 'sub_id' => $o['id'] ?? null];
            default:
                return ['id' => $id, 'type' => 'ignored', 'raw_type' => (string)($e['type'] ?? '')];
        }
    }

    public function cancelAtPeriodEnd(array $subscription, bool $cancel): void
    {
        if ($subscription['gateway_sub_id']) {
            $this->request('POST', '/subscriptions/' . rawurlencode($subscription['gateway_sub_id']), ['cancel_at_period_end' => $cancel ? 'true' : 'false']);
        }
    }

    public function cancelNow(array $subscription): void
    {
        if ($subscription['gateway_sub_id']) {
            $this->request('DELETE', '/subscriptions/' . rawurlencode($subscription['gateway_sub_id']), []);
        }
    }

    public function refund(array $invoice): void
    {
        if (!$invoice['gateway_ref'] || !str_starts_with((string)$invoice['gateway_ref'], 'pi_')) {
            throw new RuntimeException('This invoice has no Stripe payment to refund.');
        }
        $this->request('POST', '/refunds', ['payment_intent' => $invoice['gateway_ref']]);
    }

    private function request(string $method, string $path, array $params): array
    {
        $ch = curl_init(self::API . $path . ($method === 'GET' && $params ? '?' . http_build_query($params) : ''));
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERPWD => env('STRIPE_SECRET_KEY') . ':',
            CURLOPT_HTTPHEADER => ['Stripe-Version: 2024-06-20'],
        ]);
        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($code >= 300 || !is_array($data)) {
            throw new RuntimeException('Stripe error: ' . ($data['error']['message'] ?? "HTTP $code"));
        }
        return $data;
    }
}
