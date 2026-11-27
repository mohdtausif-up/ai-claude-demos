<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Slug rules (FR-B1, FR-B2). */
final class Slug
{
    public const RESERVED = [
        'admin', 'login', 'logout', 'signup', 'register', 'api', 'plans', 'pricing', 'contact', 'assets', 'uploads', 'www',
        'dashboard', 'auth', 'preview', 'sitemap', 'robots', 'help', 'support', 'about', 'terms', 'privacy',
        'static', 'app', 'mail', 'blog', 'directory', 'settings', 'account', 'billing', 'home', 'index', 'cdn',
        'media', 'docs', 'status', 'bizpage', 'report', 'contact', 'legal', 'new', 'edit', 'favicon',
        'saved', 'invite', 'follow', 'embed', 'internal', 'webhooks', 'sw', 'manifest', 'support', 'tickets', 'me', 'search',
    ];

    public static function slugify(string $name): string
    {
        $s = strtolower(trim($name));
        $s = (string)preg_replace('/[^a-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s);
        $s = trim($s, '-');
        return substr($s, 0, 40);
    }

    /** @return ?string error message, or null when the format is valid */
    public static function validate(string $slug, array $extraReserved = []): ?string
    {
        if (strlen($slug) < 3 || strlen($slug) > 40) {
            return 'The link must be 3–40 characters long.';
        }
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            return 'Use only lowercase letters, numbers and single dashes (no dash at the start or end).';
        }
        if (in_array($slug, array_merge(self::RESERVED, $extraReserved), true)) {
            return 'This link is reserved. Please choose another.';
        }
        return null;
    }

    public static function extraReserved(): array
    {
        $v = DB::value("SELECT value FROM settings WHERE `key` = 'reserved_slugs'");
        return $v ? (array)jdecode($v) : [];
    }

    /** @return ?string error, or null when available */
    public static function check(string $slug, ?int $exceptSiteId = null): ?string
    {
        if ($err = self::validate($slug, self::extraReserved())) {
            return $err;
        }
        $owner = DB::value('SELECT id FROM sites WHERE slug = ?', [$slug]);
        if ($owner && (int)$owner !== $exceptSiteId) {
            return 'This link is already taken.';
        }
        $hist = DB::one('SELECT site_id FROM slug_history WHERE old_slug = ? AND expires_at > UTC_TIMESTAMP()', [$slug]);
        if ($hist && (int)$hist['site_id'] !== $exceptSiteId) {
            return 'This link is already taken.';
        }
        return null;
    }

    /** Suggest an available slug based on a name. */
    public static function suggest(string $name): string
    {
        $base = self::slugify($name);
        if (strlen($base) < 3) {
            $base = trim($base . '-biz', '-');
        }
        $candidate = $base;
        for ($i = 2; $i < 50 && self::check($candidate) !== null; $i++) {
            $candidate = substr($base, 0, 36) . '-' . $i;
        }
        return $candidate;
    }
}
