<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryPack;
use App\Services\Media;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['members'] ?? 5);
    $rows = DB::all('SELECT * FROM team_members WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)), [$site['id']]);
    $rows = \App\Services\Translator::rows('team_members', $rows);
    if (!$rows) {
        return null;
    }
    $media = Media::pathsFor(array_column($rows, 'media_id'));
    foreach ($rows as &$r) {
        $r['photo'] = media_url($media[(int)$r['media_id']] ?? null);
        $r['extra'] = CategoryPack::describeAttrs($ctx['pack'], 'team_members', jdecode($r['attrs']));
    }
    return ['people' => $rows];
};
