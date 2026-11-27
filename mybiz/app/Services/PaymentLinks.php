<?php
declare(strict_types=1);

namespace App\Services;

/** Payment links (C33): UPI deep links / QR, PayPal.me, Stripe Payment Links. No card data, no checkout. */
final class PaymentLinks
{
    public static function validUpi(string $vpa): bool
    {
        return (bool)preg_match('/^[a-zA-Z0-9.\-_]{2,256}@[a-zA-Z][a-zA-Z0-9.\-]{1,63}$/', $vpa);
    }

    public static function validPaypalMe(string $u): bool
    {
        return (bool)preg_match('/^[A-Za-z0-9]{1,20}$/', $u);
    }

    public static function validStripeLink(string $url): bool
    {
        return (bool)preg_match('#^https://(buy\.stripe\.com|checkout\.stripe\.com|pay\.stripe\.com)/[A-Za-z0-9_/\-]+$#', $url);
    }

    /** NPCI UPI linking spec: upi://pay?pa=&pn=&am=&cu=INR&tn= */
    public static function upi(string $vpa, string $payee, ?float $amount, string $note): string
    {
        $q = ['pa' => $vpa, 'pn' => mb_substr($payee, 0, 50), 'cu' => 'INR', 'tn' => mb_substr($note, 0, 80)];
        if ($amount !== null && $amount > 0) {
            $q['am'] = number_format($amount, 2, '.', '');
        }
        return 'upi://pay?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
    }
}
