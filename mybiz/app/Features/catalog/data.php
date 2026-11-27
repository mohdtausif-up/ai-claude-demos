<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\Media;

return function (array $site, array $ent, array $ctx): ?array {
    $itemLimit = (int)($ent['limits']['items'] ?? 10);
    $catLimit = (int)($ent['limits']['categories'] ?? 3);
    $lim = fn(int $n) => $n === -1 ? '' : ' LIMIT ' . max(0, $n);

    $cats = DB::all('SELECT id, name FROM catalog_categories WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . $lim($catLimit), [$site['id']]);
    $items = DB::all('SELECT * FROM catalog_items WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . $lim($itemLimit), [$site['id']]);
    $cats = \App\Services\Translator::rows('catalog_categories', $cats);
    $items = \App\Services\Translator::rows('catalog_items', $items);
    if (!$items) {
        return null;
    }
    $media = Media::pathsFor(array_column($items, 'media_id'));
    $srcsets = Media::srcsets(array_column($items, 'media_id'));
    $likes = $ctx['likes'] ? $ctx['likeCounts']('catalog_item') : [];

    $groups = [];
    foreach ($cats as $c) {
        $groups[(int)$c['id']] = ['name' => $c['name'], 'items' => []];
    }
    $other = ['name' => count($cats) ? 'More' : '', 'items' => []];
    foreach ($items as $it) {
        $it['image'] = media_url($media[(int)$it['media_id']] ?? null);
        $it['srcset'] = $srcsets[(int)$it['media_id']] ?? '';
        $it['tags'] = jdecode($it['tags']);
        $it['extra'] = \App\Services\CategoryPack::describeAttrs($ctx['pack'], 'catalog_items', jdecode($it['attrs'] ?? null));
        $it['likes'] = $likes[(int)$it['id']] ?? 0;
        if ($it['category_id'] && isset($groups[(int)$it['category_id']])) {
            $groups[(int)$it['category_id']]['items'][] = $it;
        } else {
            $other['items'][] = $it;
        }
    }
    $groups = array_values(array_filter($groups, fn($g) => $g['items']));
    if ($other['items']) {
        $groups[] = $other;
    }
    return ['groups' => $groups, 'whatsapp' => $ctx['whatsapp'] ?? ''];
};
