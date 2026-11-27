<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Setup checklist / completion score (M10). */
final class Checklist
{
    public static function for(array $site): array
    {
        $sid = $site['id'];
        $has = fn(string $table) => (int)DB::value("SELECT COUNT(*) FROM `$table` WHERE site_id = ?", [$sid]) > 0;
        $base = '/dashboard/sites/' . $sid;
        $items = [
            ['label' => 'Add your logo', 'done' => !empty($site['logo_media_id']), 'href' => "$base?tab=design"],
            ['label' => 'Add a cover image', 'done' => !empty($site['cover_media_id']), 'href' => "$base?tab=design"],
            ['label' => 'Write a description (40+ characters)', 'done' => mb_strlen((string)$site['description']) >= 40, 'href' => "$base?tab=general"],
            ['label' => 'Add contact details', 'done' => $has('locations'), 'href' => "$base?tab=contact"],
            ['label' => 'Set opening hours', 'done' => $has('opening_hours'), 'href' => "$base?tab=hours"],
            ['label' => 'Add your first products / services', 'done' => $has('catalog_items'), 'href' => "$base?tab=catalog"],
            ['label' => 'Upload gallery photos', 'done' => $has('gallery_items'), 'href' => "$base?tab=gallery"],
            ['label' => 'Add social links', 'done' => count(array_filter((array)jdecode($site['social']))) > 0, 'href' => "$base?tab=settings"],
            ['label' => 'Publish your page', 'done' => $site['status'] === 'published', 'href' => "$base?tab=settings"],
        ];
        $done = count(array_filter($items, fn($i) => $i['done']));
        return ['items' => $items, 'percent' => (int)round($done / count($items) * 100)];
    }
}
