<?php
declare(strict_types=1);

use App\Core\DB;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['embeds'] ?? 0);
    $rows = DB::all('SELECT id, title, height FROM embeds WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)), [$site['id']]);
    foreach ($rows as &$r) {
        $r['height'] = max(150, min(2000, (int)$r['height'] ?: 500));
        $r['src'] = '/embed/' . $r['id'];
        if ($ctx['preview']) {
            $exp = time() + 3600;
            $r['src'] .= '?exp=' . $exp . '&sig=' . sign('embed|' . $r['id'] . '|' . $exp);
        }
    }
    return $rows ? ['embeds' => $rows] : null;
};
