<?php
declare(strict_types=1);

use App\Core\DB;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['links'] ?? 3);
    $rows = DB::all(
        'SELECT * FROM links WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)),
        [$site['id']]
    );
    return $rows ? ['links' => $rows] : null;
};
