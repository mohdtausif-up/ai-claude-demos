<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Media;

/** Scheduled content honours starts_at/ends_at in the query itself (§8.10) — no cron needed. */
return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['offers'] ?? 1);
    $now = $ctx['now']->format('Y-m-d H:i:s');
    $rows = DB::all(
        'SELECT * FROM offers WHERE site_id = ? AND is_active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at > ?)
          ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)),
        [$site['id'], $now, $now]
    );
    $rows = \App\Services\Translator::rows('offers', $rows);
    if (!$rows) {
        return null;
    }
    $media = Media::pathsFor(array_column($rows, 'media_id'));
    $tz = $ctx['now']->getTimezone();
    foreach ($rows as &$r) {
        $r['image'] = media_url($media[(int)$r['media_id']] ?? null);
        // Countdown target as an absolute timestamp so the visitor's own clock/timezone doesn't matter.
        $r['ends_ts'] = $r['ends_at'] ? (new DateTimeImmutable($r['ends_at'], $tz))->getTimestamp() : null;
    }
    return ['offers' => $rows, 'slug' => $site['slug'], 'preview' => $ctx['preview']];
};
