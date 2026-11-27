<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Media;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['images'] ?? 6);
    $sql = 'SELECT * FROM gallery_items WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit));
    $rows = DB::all($sql, [$site['id']]);
    if (!$rows) {
        return null;
    }
    $media = Media::pathsFor(array_column($rows, 'media_id'));
    $srcsets = Media::srcsets(array_column($rows, 'media_id'));
    $likes = $ctx['likes'] ? $ctx['likeCounts']('gallery_item') : [];
    $useAlbums = !empty($ent['limits']['albums']);
    $albums = [];
    foreach ($rows as $r) {
        $url = media_url($media[(int)$r['media_id']] ?? null);
        if (!$url) {
            continue;
        }
        $album = $useAlbums && $r['album'] ? $r['album'] : '';
        $albums[$album][] = ['id' => (int)$r['id'], 'url' => $url, 'srcset' => $srcsets[(int)$r['media_id']] ?? '', 'caption' => $r['caption'], 'likes' => $likes[(int)$r['id']] ?? 0];
    }
    return $albums ? ['albums' => $albums] : null;
};
