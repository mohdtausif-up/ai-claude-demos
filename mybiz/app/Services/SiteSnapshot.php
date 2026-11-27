<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Whole-page snapshots: revision history & restore (M07) and duplicate site (M06).
 * Visitor-generated data (reviews, leads, bookings, fanwall, analytics) is never part of a snapshot.
 */
final class SiteSnapshot
{
    /** Owner content tables, in insert order (parents before children). */
    public const TABLES = [
        'catalog_categories', 'catalog_items', 'gallery_items', 'events', 'locations', 'links', 'offers', 'faqs',
        'announcements', 'team_members', 'videos', 'downloads', 'pricing_plans', 'countdowns', 'opening_hours', 'special_days', 'site_features',
    ];
    /** Site columns captured/restored (never slug, status, owner or timestamps). */
    public const SITE_FIELDS = [
        'name', 'tagline', 'description', 'established_year', 'logo_media_id', 'cover_media_id', 'template_id', 'theme_id',
        'timezone', 'currency', 'currency_symbol', 'symbol_position', 'seo', 'social', 'settings',
    ];
    private const AUTO_EVERY_SECONDS = 600;

    public static function capture(array $site): array
    {
        $snap = ['site' => array_intersect_key($site, array_flip(self::SITE_FIELDS)), 'tables' => []];
        foreach (self::TABLES as $t) {
            $snap['tables'][$t] = DB::all("SELECT * FROM `$t` WHERE site_id = ?", [$site['id']]);
        }
        return $snap;
    }

    public static function save(array $site, string $label, ?int $userId): int
    {
        $json = jencode(self::capture($site));
        $id = DB::insert('revisions', ['site_id' => $site['id'], 'label' => mb_substr($label, 0, 120), 'snapshot' => $json, 'size' => strlen($json), 'created_by' => $userId]);
        $keep = (int)Entitlements::limit($site, 'revisions', 'keep', 10) ?: 10;
        if ($keep > 0) {
            DB::query('DELETE FROM revisions WHERE site_id = ? AND id NOT IN (SELECT id FROM (SELECT id FROM revisions WHERE site_id = ? ORDER BY id DESC LIMIT ' . $keep . ') k)', [$site['id'], $site['id']]);
        }
        return $id;
    }

    /** Throttled automatic restore point, called on CMS saves for entitled sites. */
    public static function auto(array $site): void
    {
        if (!Entitlements::can($site, 'revisions')) {
            return;
        }
        $last = DB::value('SELECT UNIX_TIMESTAMP(MAX(created_at)) FROM revisions WHERE site_id = ?', [$site['id']]);
        if (!$last || time() - (int)$last >= self::AUTO_EVERY_SECONDS) {
            self::save($site, 'Auto-save', null);
        }
    }

    /** Restore a revision in place. A safety snapshot of the current state is taken first. */
    public static function restore(array $site, int $revisionId, ?int $userId): void
    {
        $rev = DB::one('SELECT * FROM revisions WHERE id = ? AND site_id = ?', [$revisionId, $site['id']]);
        if (!$rev) {
            throw new \RuntimeException('Restore point not found.');
        }
        $snap = json_decode($rev['snapshot'], true);
        self::save($site, 'Before restoring “' . $rev['label'] . '” (' . substr($rev['created_at'], 0, 16) . ')', $userId);
        DB::transaction(function () use ($site, $snap) {
            DB::update('sites', array_intersect_key($snap['site'], array_flip(self::SITE_FIELDS)), ['id' => $site['id']]);
            foreach (array_reverse(self::TABLES) as $t) {
                DB::query("DELETE FROM `$t` WHERE site_id = ?", [$site['id']]);
            }
            foreach (self::TABLES as $t) {
                foreach ($snap['tables'][$t] ?? [] as $row) {
                    DB::insert($t, self::onlyColumns($t, $row)); // original ids kept → references stay valid
                }
            }
        });
        Sites::touch($site);
    }

    /** Duplicate a site for the same owner (new slug, draft). Returns new site id. */
    public static function duplicate(array $site, string $newSlug, string $newName): int
    {
        $snap = self::capture($site);
        return DB::transaction(function () use ($site, $snap, $newSlug, $newName) {
            $row = $snap['site'] + ['user_id' => $site['user_id'], 'category_id' => $site['category_id'], 'slug' => $newSlug, 'status' => 'draft'];
            $row['name'] = $newName;
            $newId = DB::insert('sites', $row);
            $map = []; // old catalog category id → new id
            foreach (self::TABLES as $t) {
                foreach ($snap['tables'][$t] ?? [] as $r) {
                    $oldId = $r['id'] ?? null;
                    unset($r['id']);
                    $r['site_id'] = $newId;
                    if ($t === 'catalog_items' && $r['category_id']) {
                        $r['category_id'] = $map[(int)$r['category_id']] ?? null;
                    }
                    $nid = DB::insert($t, self::onlyColumns($t, $r));
                    if ($t === 'catalog_categories') {
                        $map[(int)$oldId] = $nid;
                    }
                }
            }
            return $newId;
        });
    }

    /** Guard against snapshots from older schema versions: keep only existing columns. */
    private static function onlyColumns(string $table, array $row): array
    {
        static $cols = [];
        $cols[$table] ??= array_column(DB::all("SHOW COLUMNS FROM `$table`"), 'Field');
        return array_intersect_key($row, array_flip($cols[$table]));
    }
}
