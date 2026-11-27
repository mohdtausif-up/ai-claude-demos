<?php
declare(strict_types=1);

use App\Services\CatModules;
use App\Services\Sites;

return function (array $site, array $ent, array $ctx): ?array {
    $keys = CatModules::cleanBadges(Sites::featureConfig($site, 'health_badges')['badges'] ?? []);
    if (!$keys) {
        return null;
    }
    return ['badges' => array_map(fn(string $k) => ['key' => $k, 'label' => CatModules::HEALTH_BADGES[$k]], $keys)];
};
