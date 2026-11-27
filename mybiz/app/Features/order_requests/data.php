<?php
declare(strict_types=1);

use App\Services\Orders;

return function (array $site, array $ent, array $ctx): ?array {
    $s = Orders::settings($site);
    $max = $ctx['now']->modify('+14 days')->format('Y-m-d\TH:i');
    return [
        's' => $s,
        'items' => $s['use_catalog'] ? Orders::catalogOptions($site) : [],
        'min_pickup' => $ctx['now']->modify('+' . $s['notice_hours'] . ' hours')->format('Y-m-d\TH:i'),
        'max_pickup' => $max,
        'track_url' => '/' . $site['slug'] . '/order-status',
        'interactive' => !$ctx['preview'],
    ];
};
