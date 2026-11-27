<?php
declare(strict_types=1);

use App\Core\DB;

/** Shows the next countdown; an ended one keeps showing its "after" message for 24 hours. */
return function (array $site, array $ent, array $ctx): ?array {
    $now = $ctx['now']->format('Y-m-d H:i:s');
    $c = DB::one(
        "SELECT * FROM countdowns WHERE site_id = ? AND is_active = 1 AND target_at > ? - INTERVAL 1 DAY ORDER BY target_at LIMIT 1",
        [$site['id'], $now]
    );
    if (!$c) {
        return null;
    }
    $c['target_ts'] = (new DateTimeImmutable($c['target_at'], $ctx['now']->getTimezone()))->getTimestamp();
    $c['ended'] = $c['target_at'] <= $now;
    return $c['ended'] && $c['message_after'] === '' ? null : ['c' => $c];
};
