<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Media;

return function (array $site, array $ent, array $ctx): ?array {
    $now = $ctx['now']->format('Y-m-d H:i:s');
    $rows = DB::all('SELECT * FROM posts WHERE site_id = ? AND is_active = 1 AND (published_at IS NULL OR published_at <= ?)
                      ORDER BY is_pinned DESC, COALESCE(published_at, created_at) DESC LIMIT 6', [$site['id'], $now]);
    if (!$rows) {
        return null;
    }
    $rows = \App\Services\Translator::rows('posts', $rows);
    $media = Media::pathsFor(array_column($rows, 'media_id'));
    foreach ($rows as &$r) {
        $r['image'] = media_url($media[(int)$r['media_id']] ?? null);
        $r['date'] = (new DateTimeImmutable($r['published_at'] ?? $r['created_at']))->format('j M Y');
    }
    return ['posts' => $rows];
};
