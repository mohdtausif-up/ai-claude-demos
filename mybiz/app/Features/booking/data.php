<?php
declare(strict_types=1);

use App\Services\Booking;

return function (array $site, array $ent, array $ctx): ?array {
    $s = Booking::settings($site, $ctx['category']['key'] ?? null);
    return [
        's' => $s,
        'min' => $ctx['now']->format('Y-m-d'),
        'max' => $ctx['now']->modify('+' . $s['max_days_ahead'] . ' days')->format('Y-m-d'),
        'interactive' => !$ctx['preview'],
    ];
};
