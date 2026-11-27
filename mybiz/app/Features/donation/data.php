<?php
declare(strict_types=1);

use App\Services\CatModules;
use App\Services\Sites;

return function (array $site, array $ent, array $ctx): ?array {
    $cfg = Sites::featureConfig($site, 'donation');
    $url = (string)($cfg['url'] ?? '');
    if ($url === '' || CatModules::cleanUrl($url) === null) {
        return null;
    }
    return [
        'label' => (string)(($cfg['label'] ?? '') ?: 'Donate'),
        'intro' => (string)($cfg['intro'] ?? ''),
        'url' => $url,
        'host' => CatModules::urlHost($url),
    ];
};
