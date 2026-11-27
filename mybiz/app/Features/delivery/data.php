<?php
declare(strict_types=1);

use App\Services\Sites;

return function (array $site, array $ent, array $ctx): ?array {
    $cfg = Sites::featureConfig($site, 'delivery');
    $apps = array_filter((array)($cfg['apps'] ?? []));
    if (empty($cfg['areas']) && empty($cfg['fee']) && empty($cfg['min_order']) && empty($cfg['cutoff']) && !$apps && empty($cfg['note'])) {
        return null;
    }
    $cut = null;
    if (!empty($cfg['cutoff']) && preg_match('/^\d{2}:\d{2}$/', $cfg['cutoff'])) {
        // Live same-day cut-off in the site's time zone (Flower shop / grocery pattern).
        [$h, $m] = array_map('intval', explode(':', $cfg['cutoff']));
        $at = $ctx['now']->setTime($h, $m);
        $mins = (int)floor(($at->getTimestamp() - $ctx['now']->getTimestamp()) / 60);
        $label = \App\Services\Hours::fmt($cfg['cutoff']);
        $cut = $mins > 0
            ? ['open' => true, 'text' => $mins <= 90 ? "Order in the next {$mins} min for same-day delivery" : "Order before {$label} for same-day delivery"]
            : ['open' => false, 'text' => "Same-day delivery has closed for today (cut-off {$label}). Orders now arrive tomorrow."];
    }
    return [
        'areas' => array_values(array_filter(array_map('trim', preg_split('/[\n,]+/', (string)($cfg['areas'] ?? '')) ?: []))),
        'fee' => $cfg['fee'] ?? '', 'min_order' => $cfg['min_order'] ?? '', 'free_above' => $cfg['free_above'] ?? '',
        'note' => $cfg['note'] ?? '', 'apps' => $apps, 'cut' => $cut,
    ];
};
