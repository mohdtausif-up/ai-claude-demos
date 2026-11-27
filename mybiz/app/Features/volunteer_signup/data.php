<?php
declare(strict_types=1);

use App\Services\CatModules;
use App\Services\Sites;

return function (array $site, array $ent, array $ctx): ?array {
    $cfg = Sites::featureConfig($site, 'volunteer_signup');
    return [
        'intro' => (string)($cfg['intro'] ?? ''),
        'button' => (string)(($cfg['button'] ?? '') ?: 'Sign me up'),
        'skills' => array_values(array_map('strval', (array)($cfg['skills'] ?? []))),
        'availability' => CatModules::AVAILABILITY,
        'interactive' => !$ctx['preview'],
    ];
};
