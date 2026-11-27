<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Media;
use App\Services\Money;

return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all('SELECT id, title, items, price, description, media_id FROM combos WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 100', [$site['id']]);
    if (!$rows) {
        return null;
    }
    $media = Media::pathsFor(array_values(array_filter(array_map(fn($r) => (int)$r['media_id'], $rows))));
    $out = [];
    foreach ($rows as $r) {
        $lines = array_values(array_filter(array_map('trim', explode("\n", (string)$r['items'])), fn($l) => $l !== ''));
        $out[] = [
            'title' => (string)$r['title'],
            'items' => array_slice($lines, 0, 20),
            'price' => $r['price'] !== null ? Money::format((float)$r['price'], (string)$site['currency']) : '',
            'description' => (string)$r['description'],
            'image' => media_url($media[(int)$r['media_id']] ?? null),
        ];
    }
    return ['combos' => $out];
};
