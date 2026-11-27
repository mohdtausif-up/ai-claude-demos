<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CatModules;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['items'] ?? 3);
    $rows = DB::all(
        'SELECT * FROM batches WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)),
        [$site['id']]
    );
    $upcoming = CatModules::batches($rows, $ctx['now']->format('Y-m-d H:i:s'));
    return $upcoming ? ['batches' => $upcoming] : null;
};
