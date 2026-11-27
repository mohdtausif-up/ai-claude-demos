<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryModules;

return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all('SELECT title, days, start_time, end_time, note FROM happy_hours WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 50', [$site['id']]);
    foreach ($rows as &$r) {
        $r['days'] = (array)jdecode($r['days']);
    }
    unset($r);
    $hh = CategoryModules::happyHour($rows, $ctx['now']);
    if (!$hh) {
        return null;
    }
    $target = $hh['state'] === 'on' ? $hh['ends_at'] : $hh['starts_at'];
    return [
        'state' => $hh['state'],
        'title' => $hh['title'],
        'note' => $hh['note'],
        'target_iso' => $target->format(DATE_ATOM),
        'target_text' => $target->format('D g:i A'),
        'seconds' => max(0, (int)$hh['seconds']),
    ];
};
