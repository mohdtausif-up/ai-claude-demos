<?php
declare(strict_types=1);

use App\Core\DB;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['plans'] ?? 0);
    $rows = DB::all('SELECT * FROM pricing_plans WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)), [$site['id']]);
    $rows = \App\Services\Translator::rows('pricing_plans', $rows);
    foreach ($rows as &$r) {
        $r['lines'] = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$r['features']) ?: [])));
        if (!$r['cta_url'] && $ctx['whatsapp']) {
            $r['cta_url'] = 'https://wa.me/' . $ctx['whatsapp'] . '?text=' . rawurlencode("Hi {$site['name']}, I'm interested in the {$r['name']} plan.");
        }
    }
    return $rows ? ['plans' => $rows] : null;
};
