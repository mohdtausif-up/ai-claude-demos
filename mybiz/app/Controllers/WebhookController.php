<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\Billing;

/** Payment gateway webhooks: POST /webhooks/{gateway}. No session, no CSRF — authenticity comes from the signature. */
final class WebhookController
{
    public function receive(string $gateway): void
    {
        if (!in_array($gateway, ['stripe', 'razorpay', 'paypal', 'sandbox'], true)) {
            not_found();
        }
        $raw = (string)file_get_contents('php://input');
        $headers = array_change_key_case(function_exists('getallheaders') ? (getallheaders() ?: []) : [], CASE_LOWER);
        try {
            $status = self::process($gateway, $raw, $headers);
        } catch (\RuntimeException $e) {
            error_log("Webhook $gateway rejected: " . $e->getMessage());
            json_response(['error' => 'invalid'], 400);
        }
        json_response(['ok' => true, 'status' => $status]);
    }

    public static function process(string $gateway, string $raw, array $headers): string
    {
        $event = Billing::gateway($gateway)->parseWebhook($raw, $headers);
        return Billing::handleEvent($gateway, $event, $raw);
    }
}
