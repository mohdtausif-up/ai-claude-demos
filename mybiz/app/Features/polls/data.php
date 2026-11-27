<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Polls;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['polls'] ?? 0);
    $now = $ctx['now']->format('Y-m-d H:i:s');
    // Active polls, plus polls that closed within the last 7 days (to show results).
    $rows = DB::all("SELECT * FROM polls WHERE site_id = ? AND is_active = 1 AND (ends_at IS NULL OR ends_at > ? - INTERVAL 7 DAY)
                      ORDER BY (ends_at IS NOT NULL AND ends_at <= ?), sort_order, id" . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)), [$site['id'], $now, $now]);
    $out = [];
    foreach ($rows as $p) {
        $opts = Polls::options($p['options']);
        if (count($opts) < 2) {
            continue;
        }
        $out[] = ['id' => (int)$p['id'], 'question' => $p['question'], 'options' => $opts,
            'results' => Polls::results((int)$p['id'], count($opts)), 'closed' => $p['ends_at'] !== null && $p['ends_at'] <= $now];
    }
    return $out ? ['polls' => $out, 'interactive' => !$ctx['preview']] : null;
};
