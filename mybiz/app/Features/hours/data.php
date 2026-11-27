<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Hours;

return function (array $site, array $ent, array $ctx): ?array {
    $week = [];
    foreach (DB::all('SELECT weekday, opens, closes, is_closed FROM opening_hours WHERE site_id = ? ORDER BY weekday', [$site['id']]) as $r) {
        $week[(int)$r['weekday']] = $r;
    }
    if (!$week) {
        return null;
    }
    $special = [];
    $upcoming = [];
    if (!empty($ent['limits']['special_days'])) {
        $today = $ctx['now']->format('Y-m-d');
        foreach (DB::all('SELECT * FROM special_days WHERE site_id = ? AND day >= ? - INTERVAL 1 DAY ORDER BY day LIMIT 30', [$site['id'], $today]) as $r) {
            $special[$r['day']] = $r;
            if ($r['day'] >= $today) {
                $upcoming[] = $r;
            }
        }
    }
    return [
        'week' => $week,
        'special' => array_slice($upcoming, 0, 5),
        'status' => Hours::status($week, $special, $ctx['now']),
        'today' => (int)$ctx['now']->format('N'),
    ];
};
