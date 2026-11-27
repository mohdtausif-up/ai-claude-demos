<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Public business directory (G19): search by category, city and keywords; featured listings first. */
final class Directory
{
    public const PER_PAGE = 24;

    public static function citySlug(string $city): string
    {
        return Slug::slugify($city);
    }

    /** Pure: build a boolean-mode FULLTEXT query from free text (prefix match on each word ≥ 3 chars). */
    public static function ftQuery(string $q): string
    {
        // \p{M} keeps combining marks (Devanagari, Tamil… vowel signs) inside words.
        $words = array_filter(preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($q)) ?: [], fn($w) => mb_strlen($w) >= 3);
        return implode(' ', array_map(fn($w) => '+' . $w . '*', array_slice(array_values($words), 0, 6)));
    }

    public static function search(string $q, string $category, string $city, int $page): array
    {
        $where = ["s.status = 'published'", 's.deleted_at IS NULL', "u.status = 'active'", 'u.deleted_at IS NULL',
            // Listed unless the owner opted out. (JSON true ≠ integer 1 in MySQL, so compare the unquoted text.)
            "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.settings, '$.directory')), 'true') <> 'false'"];
        $p = [];
        if ($category !== '') {
            $where[] = 'c.`key` = ?';
            $p[] = $category;
        }
        if ($city !== '') {
            // City match on the slugified form, so /directory/restaurant/new-delhi matches "New Delhi".
            $where[] = "LOWER(REPLACE(TRIM(s.city), ' ', '-')) = ?";
            $p[] = self::citySlug($city);
        }
        // G20: approved Sponsored windows rank first, then the owner-paid "featured" boost (G19).
        $order = Sponsorships::activeSql('s') . ' DESC, (s.featured_until IS NOT NULL AND s.featured_until > UTC_TIMESTAMP()) DESC';
        $select = '0 AS relevance';
        if (($ft = self::ftQuery($q)) !== '') {
            $where[] = 'MATCH(s.name, s.tagline, s.description, s.city) AGAINST (? IN BOOLEAN MODE)';
            $select = 'MATCH(s.name, s.tagline, s.description, s.city) AGAINST (? IN BOOLEAN MODE) AS relevance';
            array_unshift($p, $ft);
            $p[] = $ft;
        } elseif (trim($q) !== '') {
            $where[] = '(s.name LIKE ? OR s.city LIKE ?)';
            array_push($p, '%' . trim($q) . '%', '%' . trim($q) . '%');
        }
        $w = implode(' AND ', $where);
        $base = "FROM sites s JOIN users u ON u.id = s.user_id JOIN categories c ON c.id = s.category_id
                 LEFT JOIN (SELECT site_id, AVG(rating) avg_rating, COUNT(*) n_reviews FROM reviews WHERE status = 'approved' GROUP BY site_id) r ON r.site_id = s.id
                 WHERE $w";
        $countParams = $select === '0 AS relevance' ? $p : array_slice($p, 1);
        $total = (int)DB::readValue("SELECT COUNT(*) $base", $countParams);
        $rows = DB::readAll(
            "SELECT s.id, s.name, s.slug, s.tagline, s.city, s.logo_media_id, s.cover_media_id, s.featured_until, c.name AS category, c.`key` AS category_key,
                    r.avg_rating, r.n_reviews, $select, " . Sponsorships::activeSql('s') . " AS sponsored
             $base ORDER BY $order, relevance DESC, COALESCE(r.avg_rating, 0) DESC, s.published_at DESC
             LIMIT " . self::PER_PAGE . ' OFFSET ' . (max(1, $page) - 1) * self::PER_PAGE,
            $p
        );
        $media = Media::pathsFor(array_merge(array_column($rows, 'logo_media_id'), array_column($rows, 'cover_media_id')));
        foreach ($rows as &$r) {
            $r['logo'] = media_url($media[(int)$r['logo_media_id']] ?? null);
            $r['cover'] = media_url($media[(int)$r['cover_media_id']] ?? null);
            $r['featured'] = $r['featured_until'] && $r['featured_until'] > now_sql();
        }
        return ['rows' => $rows, 'total' => $total, 'pages' => (int)ceil($total / self::PER_PAGE)];
    }

    public static function cities(?string $category = null): array
    {
        return DB::readAll(
            "SELECT TRIM(s.city) city, COUNT(*) n FROM sites s JOIN categories c ON c.id = s.category_id
              WHERE s.status = 'published' AND s.deleted_at IS NULL AND TRIM(s.city) <> '' " . ($category ? 'AND c.`key` = ? ' : '') .
            "GROUP BY TRIM(s.city) ORDER BY n DESC LIMIT 30", $category ? [$category] : []
        );
    }
}
