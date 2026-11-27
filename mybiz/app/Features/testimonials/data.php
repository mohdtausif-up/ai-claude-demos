<?php
declare(strict_types=1);

use App\Core\DB;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['items'] ?? 0);
    $rows = DB::all(
        "SELECT author_name, rating, comment, verified FROM reviews WHERE site_id = ? AND status = 'approved' AND is_featured = 1 AND comment <> ''
          ORDER BY created_at DESC" . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)),
        [$site['id']]
    );
    return $rows ? ['items' => $rows] : null;
};
