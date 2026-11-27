<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryModules;

return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all('SELECT title, icon FROM amenities WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 100', [$site['id']]);
    if (!$rows) {
        return null;
    }
    return ['items' => array_map(fn($r) => [
        'title' => (string)$r['title'],
        'icon' => CategoryModules::AMENITY_ICONS[(string)$r['icon']] ?? '✓',
    ], $rows)];
};
