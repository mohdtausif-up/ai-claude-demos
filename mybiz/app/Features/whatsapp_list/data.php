<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryModules;

return function (array $site, array $ent, array $ctx): ?array {
    // The primary location's WhatsApp number receives the list (digits only; validated by CategoryModules).
    $number = (string)DB::value('SELECT whatsapp FROM locations WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 1', [$site['id']]);
    $digits = preg_replace('/\D+/', '', $number) ?? '';
    if (CategoryModules::whatsappLink($digits, [['title' => 'x']]) === null) {
        return null;
    }
    $items = DB::all('SELECT title, is_available FROM catalog_items WHERE site_id = ? AND is_active = 1 AND is_available = 1 ORDER BY sort_order, id LIMIT 300', [$site['id']]);
    if (!$items) {
        return null;
    }
    return [
        'digits' => $digits,
        'fallback' => 'https://wa.me/' . $digits . '?text=' . rawurlencode("Hello, I'd like to order from your list."),
        'items' => array_map(fn($r) => (string)$r['title'], $items),
    ];
};
