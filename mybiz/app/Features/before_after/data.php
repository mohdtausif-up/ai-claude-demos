<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Media;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['items'] ?? 0);
    $rows = DB::all(
        'SELECT * FROM before_after_items WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)),
        [$site['id']]
    );
    if (!$rows) {
        return null;
    }
    $paths = Media::pathsFor(array_map('intval', array_merge(array_column($rows, 'before_media_id'), array_column($rows, 'after_media_id'))));
    $pairs = [];
    foreach ($rows as $r) {
        $before = media_url($paths[(int)$r['before_media_id']] ?? null);
        $after = media_url($paths[(int)$r['after_media_id']] ?? null);
        if ($before === '' || $after === '') {
            continue;
        }
        $pairs[] = ['id' => (int)$r['id'], 'label' => (string)$r['label'], 'note' => (string)$r['note'], 'before' => $before, 'after' => $after];
    }
    return $pairs ? ['pairs' => $pairs] : null;
};
