<?php
declare(strict_types=1);

use App\Core\DB;

return function (array $site, array $ent, array $ctx): ?array {
    $now = $ctx['now']->format('Y-m-d H:i:s');
    $a = DB::one(
        'SELECT * FROM announcements WHERE site_id = ? AND is_active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at > ?)
          ORDER BY sort_order, id LIMIT 1',
        [$site['id'], $now, $now]
    );
    if ($a) {
        $a = \App\Services\Translator::rows('announcements', [$a])[0];
    }
    return $a ? ['a' => $a] : null;
};
