<?php
declare(strict_types=1);

use App\Core\DB;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['locations'] ?? 1);
    $rows = DB::all(
        'SELECT * FROM locations WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)),
        [$site['id']]
    );
    $rows = array_values(array_filter($rows, fn($r) => $r['address'] || $r['phone'] || $r['email'] || $r['whatsapp']));
    if (!$rows) {
        return null;
    }
    foreach ($rows as &$r) {
        $q = ($r['lat'] !== null && $r['lng'] !== null) ? $r['lat'] . ',' . $r['lng'] : $r['address'];
        $r['map_embed'] = $q ? 'https://www.google.com/maps?q=' . rawurlencode($q) . '&output=embed' : '';
        $r['directions'] = $q ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($q) : '';
        $r['wa'] = preg_replace('/\D+/', '', $r['whatsapp']);
        $r['tel'] = preg_replace('/[^\d+]/', '', $r['phone']);
    }
    return ['locations' => $rows];
};
