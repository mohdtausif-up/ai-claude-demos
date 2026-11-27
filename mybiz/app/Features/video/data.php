<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Embeds;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['videos'] ?? 0);
    $rows = DB::all('SELECT * FROM videos WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)), [$site['id']]);
    $out = [];
    foreach ($rows as $r) {
        if ($v = Embeds::video($r['url'])) {
            $out[] = $v + ['title' => $r['title']];
        }
    }
    return $out ? ['videos' => $out] : null;
};
