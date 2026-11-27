<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Media;
use App\Services\Money;

return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all('SELECT id, title, description, price, media_id, tags FROM catalog_items WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 300', [$site['id']]);
    $rows = array_values(array_filter($rows, fn($r) => in_array('merch', (array)jdecode($r['tags']), true)));
    if (!$rows) {
        return null;
    }
    $media = Media::pathsFor(array_values(array_filter(array_map(fn($r) => (int)$r['media_id'], $rows))));
    return ['items' => array_map(fn($r) => [
        'title' => (string)$r['title'],
        'description' => (string)$r['description'],
        'price' => $r['price'] !== null ? Money::format((float)$r['price'], (string)$site['currency']) : '',
        'image' => media_url($media[(int)$r['media_id']] ?? null),
    ], $rows)];
};
