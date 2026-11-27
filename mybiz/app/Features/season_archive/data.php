<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryModules;

return function (array $site, array $ent, array $ctx): ?array {
    // Past fixtures from the Fixtures & Results list (events); score fields live in the events' attrs JSON.
    $now = $ctx['now']->format('Y-m-d H:i:s');
    $rows = DB::all('SELECT title, starts_at, attrs FROM events WHERE site_id = ? AND is_active = 1 AND starts_at < ? ORDER BY starts_at DESC LIMIT 300', [$site['id'], $now]);
    if (!$rows) {
        return null;
    }
    $groups = [];
    foreach ($rows as $r) {
        $a = (array)jdecode($r['attrs']);
        $when = new \DateTimeImmutable((string)$r['starts_at'], new \DateTimeZone('UTC'));
        $label = CategoryModules::seasonLabel($when);
        $home = trim((string)($a['home_team'] ?? ''));
        $away = trim((string)($a['away_team'] ?? ''));
        $fixture = $home !== '' && $away !== '' ? $home . ' v ' . $away : (string)$r['title'];
        $score = isset($a['home_score'], $a['away_score']) && $a['home_score'] !== '' && $a['away_score'] !== ''
            ? $a['home_score'] . '–' . $a['away_score'] : '';
        $groups[$label]['label'] = 'Season ' . $label;
        $groups[$label]['matches'][] = [
            'date' => $when->format('j M Y'),
            'fixture' => $fixture,
            'competition' => trim((string)($a['competition'] ?? '')),
            'score' => $score,
        ];
    }
    return ['seasons' => array_values($groups)];
};
