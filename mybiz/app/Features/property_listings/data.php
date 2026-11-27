<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CatModules;
use App\Services\Media;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['listings'] ?? 0);
    $rows = DB::all(
        'SELECT * FROM property_listings WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)),
        [$site['id']]
    );
    if (!$rows) {
        return null;
    }
    $ids = array_map('intval', array_column($rows, 'id'));
    $photos = DB::all(
        'SELECT * FROM property_photos WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id',
        [$site['id']]
    );
    $photos = array_values(array_filter($photos, fn($p) => in_array((int)$p['property_id'], $ids, true)));
    $mediaIds = array_map('intval', array_merge(array_column($rows, 'cover_media_id'), array_column($photos, 'media_id')));
    $paths = Media::pathsFor(array_values(array_filter(array_unique($mediaIds))));

    $byProperty = [];
    foreach ($photos as $p) {
        $url = media_url($paths[(int)$p['media_id']] ?? null);
        if ($url !== '') {
            $byProperty[(int)$p['property_id']][] = ['url' => $url, 'caption' => (string)$p['caption']];
        }
    }
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id' => (int)$r['id'],
            'title' => (string)$r['title'],
            'cover' => media_url($paths[(int)($r['cover_media_id'] ?? 0)] ?? null),
            'type_label' => CatModules::LISTING_TYPES[$r['listing_type']] ?? '',
            'price_label' => CatModules::listingPrice($r['price'] !== null ? (float)$r['price'] : null, (string)$site['currency'], (string)$r['listing_type'], (string)$r['price_note']),
            'status' => (string)$r['status'],
            'status_label' => CatModules::PROPERTY_STATUS[$r['status']] ?? '',
            'area' => (string)$r['area'],
            'bedrooms' => $r['bedrooms'] !== null ? (int)$r['bedrooms'] : null,
            'location' => (string)$r['location'],
            'description' => (string)$r['description'],
            'photos' => $byProperty[(int)$r['id']] ?? [],
        ];
    }
    return ['listings' => $out, 'interactive' => !$ctx['preview']];
};
