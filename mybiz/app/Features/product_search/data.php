<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryPack;
use App\Services\Money;

return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all(
        'SELECT ci.id, ci.title, ci.description, ci.price, ci.tags, ci.is_available, cc.name AS category
           FROM catalog_items ci LEFT JOIN catalog_categories cc ON cc.id = ci.category_id
          WHERE ci.site_id = ? AND ci.is_active = 1 ORDER BY ci.sort_order, ci.id LIMIT 500',
        [$site['id']]
    );
    if (!$rows) {
        return null;
    }
    $labels = \App\Services\CategoryPack::tagLabels($ctx['pack'], 'catalog_items');
    $items = [];
    foreach ($rows as $r) {
        $tags = array_map(fn($t) => $labels[$t] ?? $t, (array)jdecode($r['tags']));
        $items[] = [
            'title' => (string)$r['title'],
            'category' => (string)($r['category'] ?? ''),
            'price' => $r['price'] !== null ? Money::format((float)$r['price'], (string)$site['currency']) : '',
            'available' => (bool)$r['is_available'],
            'tags' => $tags,
            // Searched text: title, category, description and tag labels (matched in PHP tests and in JS).
            'haystack' => implode(' ', array_filter([(string)$r['title'], (string)($r['category'] ?? ''), (string)$r['description'], implode(' ', $tags)])),
        ];
    }
    return ['items' => $items];
};
