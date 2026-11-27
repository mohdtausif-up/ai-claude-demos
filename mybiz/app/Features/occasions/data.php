<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryModules;
use App\Services\Media;
use App\Services\Money;

return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all('SELECT id, title, price, media_id, tags FROM catalog_items WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 500', [$site['id']]);
    if (!$rows) {
        return null;
    }
    $media = Media::pathsFor(array_values(array_filter(array_map(fn($r) => (int)$r['media_id'], $rows))));
    $items = array_map(fn($r) => [
        'title' => (string)$r['title'],
        'price' => $r['price'] !== null ? Money::format((float)$r['price'], (string)$site['currency']) : '',
        'image' => media_url($media[(int)$r['media_id']] ?? null),
        'tags' => (array)jdecode($r['tags']),
    ], $rows);
    $groups = CategoryModules::occasions($items);
    return $groups ? ['groups' => $groups] : null;
};
