<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\EventStatus;
use App\Services\Media;

return function (array $site, array $ent, array $ctx): ?array {
    $now = $ctx['now'];
    $archive = !empty($ent['limits']['archive']);
    $activeLimit = (int)($ent['limits']['active'] ?? 3);
    $rows = DB::all('SELECT * FROM events WHERE site_id = ? AND is_active = 1 ORDER BY starts_at', [$site['id']]);
    $rows = \App\Services\Translator::rows('events', $rows);
    $media = Media::pathsFor(array_column($rows, 'banner_media_id'));
    $likes = $ctx['likes'] ? $ctx['likeCounts']('event') : [];

    $buckets = ['live' => [], 'upcoming' => [], 'past' => []];
    $active = 0;
    foreach ($rows as $r) {
        $status = EventStatus::compute($r['starts_at'], $r['ends_at'], $r['status_override'], $now);
        if (!EventStatus::isVisible($status, $archive, $r['expires_at'], $now)) {
            continue;
        }
        if ($status !== 'past') {
            // Downgrade trimming: only the first N active events render.
            if ($activeLimit !== -1 && $active >= $activeLimit) {
                continue;
            }
            $active++;
        }
        $r['status'] = $status;
        $r['banner'] = media_url($media[(int)$r['banner_media_id']] ?? null);
        $r['likes'] = $likes[(int)$r['id']] ?? 0;
        $bucket = $status === 'cancelled' ? 'upcoming' : $status;
        $buckets[$bucket][] = $r;
    }
    $buckets['past'] = array_reverse($buckets['past']);
    if (!array_filter($buckets)) {
        return null;
    }
    return $buckets;
};
