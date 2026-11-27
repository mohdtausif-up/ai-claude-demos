<?php
declare(strict_types=1);

use App\Core\DB;

return function (array $site, array $ent, array $ctx): ?array {
    $r = DB::one('SELECT checkin, checkout, house_rules FROM stay_info WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 1', [$site['id']]);
    if (!$r || ($r['checkin'] === '' && $r['checkout'] === '' && trim((string)$r['house_rules']) === '')) {
        return null;
    }
    return [
        'checkin' => (string)$r['checkin'],
        'checkout' => (string)$r['checkout'],
        'rules' => array_values(array_filter(array_map('trim', explode("\n", (string)$r['house_rules'])), fn($l) => $l !== '')),
    ];
};
