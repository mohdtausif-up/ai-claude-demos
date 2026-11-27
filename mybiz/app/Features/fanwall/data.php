<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Media;

/** Fanwall always renders when enabled (it hosts the posting form). */
return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all(
        "SELECT id, author_name, body, media_id, is_pinned, verified, created_at FROM fanwall_posts
          WHERE site_id = ? AND status = 'approved' ORDER BY is_pinned DESC, created_at DESC LIMIT 30",
        [$site['id']]
    );
    $media = Media::pathsFor(array_column($rows, 'media_id'));
    $likes = $ctx['likes'] ? $ctx['likeCounts']('fanwall_post') : [];
    foreach ($rows as &$r) {
        $r['image'] = media_url($media[(int)$r['media_id']] ?? null);
        $r['likes'] = $likes[(int)$r['id']] ?? 0;
    }
    return ['posts' => $rows, 'interactive' => !$ctx['preview'], 'slug' => $site['slug']];
};
