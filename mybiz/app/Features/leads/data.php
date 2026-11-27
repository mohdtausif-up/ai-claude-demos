<?php
declare(strict_types=1);

use App\Services\Sites;

return function (array $site, array $ent, array $ctx): ?array {
    $cfg = Sites::featureConfig($site, 'leads');
    return [
        'title' => $cfg['intro'] ?? '',
        'button' => ($cfg['button'] ?? '') ?: 'Send enquiry',
        'fields' => !empty($ent['limits']['custom_fields']) ? array_slice((array)($cfg['fields'] ?? []), 0, 8) : [],
        'interactive' => !$ctx['preview'],
    ];
};
