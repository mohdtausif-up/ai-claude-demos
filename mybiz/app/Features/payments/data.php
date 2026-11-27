<?php
declare(strict_types=1);

use App\Services\PaymentLinks;
use App\Services\Sites;

return function (array $site, array $ent, array $ctx): ?array {
    $cfg = Sites::featureConfig($site, 'payments');
    $upi = $cfg['upi_id'] ?? '';
    $links = [];
    if ($upi !== '') {
        $links[] = ['type' => 'upi', 'label' => 'Pay with UPI', 'url' => PaymentLinks::upi($upi, $cfg['payee'] ?? $site['name'], null, 'Payment to ' . $site['name'])];
    }
    if (!empty($cfg['paypal'])) {
        $links[] = ['type' => 'paypal', 'label' => 'Pay with PayPal', 'url' => 'https://www.paypal.me/' . rawurlencode($cfg['paypal'])];
    }
    if (!empty($cfg['stripe_link'])) {
        $links[] = ['type' => 'card', 'label' => 'Pay by card', 'url' => $cfg['stripe_link']];
    }
    $gifts = [];
    foreach ((array)($cfg['gift_amounts'] ?? []) as $amt) {
        $gifts[] = ['amount' => $amt, 'label' => money((string)$amt, $site),
            'url' => $upi !== '' ? PaymentLinks::upi($upi, $cfg['payee'] ?? $site['name'], (float)$amt, 'Gift card ' . $site['name']) : ($cfg['stripe_link'] ?? '')];
    }
    if (!$links && !$gifts) {
        return null;
    }
    return ['links' => $links, 'gifts' => array_filter($gifts, fn($g) => $g['url'] !== ''), 'upi' => $upi,
        'upiQr' => $upi !== '' ? PaymentLinks::upi($upi, $cfg['payee'] ?? $site['name'], null, 'Payment to ' . $site['name']) : '',
        'note' => $cfg['note'] ?? ''];
};
