<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Rendered public pages cached to disk per slug (FR-P7). Invalidated on any CMS/admin save.
 * Short TTL so time-based state (open-now badge, event status, override expiry) stays fresh.
 * Variants (language, custom-domain host) share the slug prefix so one forget() clears them all.
 */
final class PageCache
{
    public const TTL = 60;

    private static function dir(): string
    {
        return STORAGE_PATH . '/cache/pages';
    }

    /** $key is a slug, or "slug@host" for custom domains. */
    private static function file(string $key, string $variant = ''): string
    {
        $slug = explode('@', $key)[0];
        return self::dir() . '/' . sha1($slug) . '-' . substr(sha1($key . '|' . $variant), 0, 16) . '.html';
    }

    public static function get(string $key, string $variant = ''): ?array
    {
        $f = self::file($key, $variant);
        if (!is_file($f) || filemtime($f) + self::TTL < time()) {
            return null;
        }
        return ['html' => (string)file_get_contents($f), 'mtime' => filemtime($f)];
    }

    public static function put(string $key, string $html, string $variant = ''): void
    {
        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0775, true);
        }
        @file_put_contents(self::file($key, $variant), $html, LOCK_EX);
    }

    public static function forgetSlug(string $slug): void
    {
        foreach (glob(self::dir() . '/' . sha1($slug) . '-*.html') ?: [] as $f) {
            @unlink($f);
        }
    }

    public static function forgetSite(int $siteId): void
    {
        $slug = DB::value('SELECT slug FROM sites WHERE id = ?', [$siteId]);
        if ($slug) {
            self::forgetSlug((string)$slug);
        }
    }

    public static function forgetUser(int $userId): void
    {
        foreach (DB::all('SELECT slug FROM sites WHERE user_id = ?', [$userId]) as $s) {
            self::forgetSlug($s['slug']);
        }
    }

    public static function flushAll(): void
    {
        foreach (glob(self::dir() . '/*.html') ?: [] as $f) {
            @unlink($f);
        }
    }
}
