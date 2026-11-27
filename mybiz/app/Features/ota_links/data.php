<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryModules;

return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all('SELECT provider, label, url FROM ota_links WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 20', [$site['id']]);
    $links = [];
    foreach ($rows as $r) {
        if (!CategoryModules::isHttps((string)$r['url'])) {
            continue; // only https listings are shown
        }
        $links[] = [
            'url' => (string)$r['url'],
            'label' => trim((string)$r['label']) ?: 'View on ' . (CategoryModules::OTA_PROVIDERS[(string)$r['provider']] ?? 'the web'),
        ];
    }
    return $links ? ['links' => $links] : null;
};
