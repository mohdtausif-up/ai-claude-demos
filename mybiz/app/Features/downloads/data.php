<?php
declare(strict_types=1);

use App\Core\DB;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['files'] ?? 1);
    $rows = DB::all(
        "SELECT d.title, d.description, m.path, m.size FROM downloads d JOIN media m ON m.id = d.media_id AND m.kind = 'file'
          WHERE d.site_id = ? AND d.is_active = 1 ORDER BY d.sort_order, d.id" . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)),
        [$site['id']]
    );
    return $rows ? ['files' => $rows] : null;
};
