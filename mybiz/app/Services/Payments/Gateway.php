<?php
declare(strict_types=1);

namespace App\Services\Payments;

/**
 * Payment gateway abstraction (§19.5 "gateway abstraction layer").
 * Card data never touches BizPage: all drivers use hosted checkout pages (PCI SAQ-A).
 *
 * Normalised webhook events returned by parseWebhook():
 *   ['id' => string, 'type' => 'checkout.completed', 'checkout_ref' => ..., 'sub_id' => ..., 'customer_id' => ..., 'payment_ref' => ...]
 *   ['id' => string, 'type' => 'invoice.paid',   'sub_id' => ..., 'amount' => float, 'period_start' => 'Y-m-d H:i:s', 'period_end' => ..., 'payment_ref' => ...]
 *   ['id' => string, 'type' => 'invoice.failed', 'sub_id' => ..., 'amount' => float, 'next_attempt_at' => ?string]
 *   ['id' => string, 'type' => 'subscription.cancelled', 'sub_id' => ...]
 *   ['id' => string, 'type' => 'ignored', 'raw_type' => ...]
 */
interface Gateway
{
    public function key(): string;

    /** Start a hosted checkout; returns the URL to redirect the owner to and the gateway's session id. */
    public function createCheckout(array $checkout, array $plan, array $user, string $successUrl, string $cancelUrl): array;

    /** Verify signature and normalise. Throws on invalid signature. */
    public function parseWebhook(string $rawBody, array $headers): array;

    public function cancelAtPeriodEnd(array $subscription, bool $cancel): void;

    public function cancelNow(array $subscription): void;

    public function refund(array $invoice): void;
}
