<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryModules;
use App\Services\Entitlements;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)Entitlements::limit($site, 'bouquet_request', 'per_month', 0);
    $used = (int)DB::value("SELECT COUNT(*) FROM leads WHERE site_id = ? AND source = 'bouquet_request' AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')", [$site['id']]);
    return [
        'full' => !Entitlements::withinLimit($used, $limit),
        'interactive' => !$ctx['preview'],
        'min' => $ctx['now']->format('Y-m-d'),
        'occasions' => CategoryModules::OCCASIONS,
    ];
};
