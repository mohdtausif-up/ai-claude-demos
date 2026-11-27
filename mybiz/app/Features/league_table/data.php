<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\CategoryModules;

return function (array $site, array $ent, array $ctx): ?array {
    $rows = DB::all('SELECT team, season, played, won, drawn, lost, points FROM league_rows WHERE site_id = ? AND is_active = 1 ORDER BY season, id LIMIT 500', [$site['id']]);
    if (!$rows) {
        return null;
    }
    $seasons = CategoryModules::seasons($rows); // newest first
    $tables = [];
    foreach ($seasons as $season) {
        $inSeason = array_values(array_filter($rows, fn($r) => $r['season'] === $season));
        $tables[] = ['season' => $season, 'rows' => CategoryModules::league(array_map(fn($r) => [
            'team' => (string)$r['team'], 'played' => (int)$r['played'], 'won' => (int)$r['won'],
            'drawn' => (int)$r['drawn'], 'lost' => (int)$r['lost'], 'points' => (int)$r['points'],
        ], $inSeason))];
    }
    return ['tables' => $tables];
};
