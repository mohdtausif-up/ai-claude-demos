<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryModules;

return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all('SELECT label, code FROM menu_tables WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 200', [$site['id']]);
    if (!$rows) {
        return null;
    }
    return ['tables' => array_map(fn($r) => [
        'label' => (string)$r['label'],
        'code' => CategoryModules::tableCode((string)($r['code'] !== '' ? $r['code'] : $r['label'])),
    ], $rows)];
};
