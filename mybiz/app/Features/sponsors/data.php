<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Media;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['sponsors'] ?? 0);
    $rows = DB::all("SELECT * FROM sponsors WHERE site_id = ? AND is_active = 1 ORDER BY FIELD(tier,'gold','silver','bronze','partner'), sort_order, id"
        . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)), [$site['id']]);
    if (!$rows) {
        return null;
    }
    $media = Media::pathsFor(array_column($rows, 'media_id'));
    $tiers = [];
    foreach ($rows as $r) {
        $r['logo'] = media_url($media[(int)$r['media_id']] ?? null);
        $tiers[$r['tier']][] = $r;
    }
    return ['tiers' => $tiers];
};
