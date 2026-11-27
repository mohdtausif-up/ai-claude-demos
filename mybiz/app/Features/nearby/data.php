<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryModules;

return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all('SELECT name, kind, distance, travel_time, note FROM nearby_places WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 100', [$site['id']]);
    if (!$rows) {
        return null;
    }
    $groups = [];
    foreach ($rows as $r) {
        $kind = array_key_exists((string)$r['kind'], CategoryModules::NEARBY_KINDS) ? (string)$r['kind'] : 'other';
        $groups[$kind][] = [
            'name' => (string)$r['name'],
            'distance' => (string)$r['distance'],
            'travel_time' => (string)$r['travel_time'],
            'note' => (string)$r['note'],
        ];
    }
    $out = [];
    foreach (CategoryModules::NEARBY_KINDS as $k => $label) {
        if (!empty($groups[$k])) {
            $out[] = ['label' => $label, 'places' => $groups[$k]];
        }
    }
    return ['groups' => $out];
};
