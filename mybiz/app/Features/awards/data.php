<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Media;

/** C26 — awards and press mentions. Each collection is limited by the plan (awards / press). */
return function (array $site, array $ent, array $ctx): ?array {
    $out = [];
    foreach (['awards' => ['award_items', 'awards'], 'press' => ['press_items', 'press']] as $key => [$table, $limitKey]) {
        $limit = (int)($ent['limits'][$limitKey] ?? 0);
        if ($limit === 0) {
            continue;
        }
        $order = $key === 'awards' ? 'year DESC, sort_order, id' : 'published_on DESC, sort_order, id';
        $rows = DB::all(
            "SELECT * FROM `$table` WHERE site_id = ? AND is_active = 1 ORDER BY $order" . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)),
            [$site['id']]
        );
        if (!$rows) {
            continue;
        }
        $media = Media::pathsFor(array_values(array_filter(array_map(fn($r) => (int)($r['media_id'] ?? 0), $rows))));
        $out[$key] = array_map(fn($r) => [
            'title' => $r['title'] ?? $r['headline'] ?? '',
            'subtitle' => $r['issuer'] ?? $r['outlet'] ?? '',
            'year' => $r['year'] ?? null,
            'date' => !empty($r['published_on']) ? substr((string)$r['published_on'], 0, 10) : null,
            'link' => $r['link'] ?? '',
            'image' => media_url($media[(int)($r['media_id'] ?? 0)] ?? null),
        ], $rows);
    }
    return $out ?: null;
};
