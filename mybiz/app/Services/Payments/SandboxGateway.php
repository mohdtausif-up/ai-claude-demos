<?php
declare(strict_types=1);

namespace App\Services\Payments;

use RuntimeException;

/**
 * Local simulated gateway for development and QA: a hosted "checkout" page inside BizPage where the tester
 * chooses success or decline. Webhooks are HMAC-signed with APP_KEY exactly like a real gateway would sign them.
 */
final class SandboxGateway implements Gateway
{
    public function key(): string { return 'sandbox'; }

    public function createCheckout(array $checkout, array $plan, array $user, string $successUrl, string $cancelUrl): array
    {
        return ['url' => '/billing/sandbox/' . $checkout['ref'], 'session_id' => 'sbx_' . $checkout['ref']];
    }

    public static function sign(string $body): string
    {
        return hash_hmac('sha256', $body, 'sandbox|' . env('APP_KEY', ''));
    }

    public function parseWebhook(string $rawBody, array $headers): array
    {
        $sig = $headers['x-sandbox-signature'] ?? '';
        if (!is_string($sig) || !hash_equals(self::sign($rawBody), $sig)) {
            throw new RuntimeException('Invalid sandbox signature');
        }
        $e = json_decode($rawBody, true);
        if (!is_array($e) || empty($e['id']) || empty($e['type'])) {
            throw new RuntimeException('Malformed event');
        }
        return $e;
    }

    public function cancelAtPeriodEnd(array $subscription, bool $cancel): void {}
    public function cancelNow(array $subscription): void {}
    public function refund(array $invoice): void {}
}
