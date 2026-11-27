<?php
declare(strict_types=1);

use App\Services\CatModules;
use App\Services\Sites;

return function (array $site, array $ent, array $ctx): ?array {
    $cfg = Sites::featureConfig($site, 'trial_booking');
    return [
        'intro' => (string)($cfg['intro'] ?? ''),
        'button' => (string)(($cfg['button'] ?? '') ?: 'Book my free trial'),
        'levels' => CatModules::TRIAL_LEVELS,
        'interactive' => !$ctx['preview'],
    ];
};
