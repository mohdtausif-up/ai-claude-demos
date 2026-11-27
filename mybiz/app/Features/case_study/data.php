<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CaseStudies;
use App\Services\Media;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['case_studies'] ?? 0);
    $rows = DB::all(
        'SELECT * FROM case_studies WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)),
        [$site['id']]
    );
    if (!$rows) {
        return null;
    }
    $paths = Media::pathsFor(array_values(array_filter(array_map('intval', array_column($rows, 'cover_media_id')))));
    $cases = [];
    foreach ($rows as $r) {
        $cases[] = [
            'id' => (int)$r['id'],
            'title' => (string)$r['title'],
            'client_type' => (string)$r['client_type'],
            'summary' => mb_substr(trim(strip_tags((string)($r['result'] ?: $r['challenge']))), 0, 180),
            'cover' => media_url($paths[(int)($r['cover_media_id'] ?? 0)] ?? null),
            'url' => CaseStudies::path($site, (int)$r['id']),
        ];
    }
    return ['cases' => $cases];
};
