<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** SEO toolkit checklist & score (G05). */
final class SeoAudit
{
    /** Pure scoring over collected facts. @return array{score:int,checks:array} */
    public static function score(array $f): array
    {
        $tl = mb_strlen($f['title']);
        $dl = mb_strlen($f['description']);
        $checks = [
            ['Page title is 20–60 characters', $tl >= 20 && $tl <= 60, "Currently $tl characters.", 12],
            ['Meta description is 70–160 characters', $dl >= 70 && $dl <= 160, "Currently $dl characters.", 12],
            ['Share image set (cover, logo or custom)', $f['has_image'], 'Pages with an image get far more clicks on WhatsApp & Facebook.', 10],
            ['About text has 150+ characters', $f['about_len'] >= 150, 'Describe what you do, where, and what makes you special.', 10],
            ['Address added', $f['has_address'], 'Needed for Google Maps and local search.', 12],
            ['Phone number added', $f['has_phone'], 'Shown in Google results as a call button.', 8],
            ['Opening hours set', $f['has_hours'], 'Google shows “Open now” from your structured data.', 8],
            ['At least 3 approved reviews', $f['reviews'] >= 3, "You have {$f['reviews']}. Reviews add star ratings to search results.", 10],
            ['Photos have captions (alt text)', $f['photos'] === 0 || $f['captioned'] / max(1, $f['photos']) >= 0.8, "{$f['captioned']} of {$f['photos']} photos have captions.", 6],
            ['Social profiles linked', $f['social'] > 0, 'Linked profiles help Google connect your business identity.', 6],
            ['Page is published', $f['published'], 'Unpublished pages cannot be indexed.', 6],
        ];
        $total = array_sum(array_column($checks, 3));
        $got = array_sum(array_map(fn($c) => $c[1] ? $c[3] : 0, $checks));
        return [
            'score' => (int)round($got / $total * 100),
            'checks' => array_map(fn($c) => ['label' => $c[0], 'ok' => (bool)$c[1], 'hint' => $c[2]], $checks),
        ];
    }

    public static function forSite(array $site): array
    {
        $c = Sites::context($site);
        $seoOn = Entitlements::can($site, 'seo_tools');
        $title = ($seoOn && !empty($c['seo']['title'])) ? $c['seo']['title'] : trim($site['name'] . ($site['tagline'] ? ' – ' . $site['tagline'] : ''));
        $desc = ($seoOn && !empty($c['seo']['description'])) ? $c['seo']['description'] : mb_substr(trim((string)($site['description'] ?: $site['tagline'])), 0, 160);
        $loc = DB::one("SELECT address, phone FROM locations WHERE site_id = ? AND is_active = 1 ORDER BY sort_order LIMIT 1", [$site['id']]);
        $photos = DB::one("SELECT COUNT(*) n, SUM(caption <> '') c FROM gallery_items WHERE site_id = ? AND is_active = 1", [$site['id']]);
        return self::score([
            'title' => $title, 'description' => $desc,
            'has_image' => !empty($site['cover_media_id']) || !empty($site['logo_media_id']) || ($seoOn && !empty($c['seo']['og_media_id'])),
            'about_len' => mb_strlen((string)$site['description']),
            'has_address' => !empty($loc['address']), 'has_phone' => !empty($loc['phone']),
            'has_hours' => (bool)DB::value('SELECT 1 FROM opening_hours WHERE site_id = ? AND is_closed = 0 LIMIT 1', [$site['id']]),
            'reviews' => (int)DB::value("SELECT COUNT(*) FROM reviews WHERE site_id = ? AND status = 'approved'", [$site['id']]),
            'photos' => (int)$photos['n'], 'captioned' => (int)$photos['c'],
            'social' => count(array_filter((array)$c['social'])), 'published' => $site['status'] === 'published',
        ]) + ['title' => $title, 'description' => $desc];
    }
}
