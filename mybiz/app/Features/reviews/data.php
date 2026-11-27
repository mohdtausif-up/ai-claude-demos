<?php
declare(strict_types=1);

use App\Core\DB;

/** Reviews section always renders (it hosts the "leave a review" form) even with no approved reviews yet. */
return function (array $site, array $ent, array $ctx): ?array {
    $agg = DB::one("SELECT COUNT(*) c, AVG(rating) avg FROM reviews WHERE site_id = ? AND status = 'approved'", [$site['id']]);
    // F8: a review photo is shown only together with its approved review (LEFT JOIN: a missing file just hides the photo).
    $rows = DB::all(
        "SELECT r.author_name, r.rating, r.comment, r.owner_reply, r.verified, r.created_at, m.path AS photo_path
           FROM reviews r LEFT JOIN media m ON m.id = r.media_id
          WHERE r.site_id = ? AND r.status = 'approved' ORDER BY r.created_at DESC LIMIT 20",
        [$site['id']]
    );
    $showReplies = !empty($ent['limits']['reply']);
    foreach ($rows as &$r) {
        $r['photo'] = $r['photo_path'] ? media_url($r['photo_path']) : null;
        unset($r['photo_path']);
        if (!$showReplies) {
            $r['owner_reply'] = null;
        }
    }
    unset($r);
    return [
        'count' => (int)$agg['c'],
        'avg' => $agg['avg'] !== null ? round((float)$agg['avg'], 1) : null,
        'reviews' => $rows,
        'slug' => $site['slug'],
        'interactive' => !$ctx['preview'],
    ];
};
