<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use DateTimeImmutable;

/**
 * Single source of truth for "can this site use feature X, and with which limits?" (PRD §4.8, §18).
 * Feature code must never check tiers ad hoc — always go through can()/limit().
 *
 * Resolution order (first match wins):
 *   1. feature globally disabled            -> off
 *   2. core feature                         -> on
 *   3. site-level override (not expired)    -> on/off + limits
 *   4. user-level override (not expired)    -> on/off + limits
 *   5. plan includes feature                -> on with plan limits
 *   6. otherwise                            -> locked (upgrade CTA in CMS, hidden publicly)
 * Limits: -1 = unlimited.
 */
final class Entitlements
{
    public const UNLIMITED = -1;

    /** @var array<int,array<string,array>> per-request cache keyed by site id */
    private static array $cache = [];
    private static array $planCache = [];

    /**
     * Pure decision function (unit tested).
     * @param array $feature   features row (is_active, is_core, default_limits array, key, default_tier)
     * @param ?array $siteOv   override row (is_enabled, limits array|null, expires_at ?string)
     * @param ?array $userOv   override row
     * @param ?array $planFeature plan_features row (is_included, limits array|null) or null
     */
    public static function decide(array $feature, ?array $siteOv, ?array $userOv, ?array $planFeature, DateTimeImmutable $now): array
    {
        $defaults = is_array($feature['default_limits'] ?? null) ? $feature['default_limits'] : [];
        $planIncluded = $planFeature !== null && !empty($planFeature['is_included']);
        $planLimits = array_replace($defaults, $planIncluded && is_array($planFeature['limits'] ?? null) ? $planFeature['limits'] : []);
        $base = ['key' => $feature['key'] ?? '', 'tier' => $feature['default_tier'] ?? 'free', 'expires_at' => null];

        if (empty($feature['is_active'])) {
            return $base + ['status' => 'off', 'limits' => $planLimits, 'source' => 'global'];
        }
        if (!empty($feature['is_core'])) {
            return $base + ['status' => 'on', 'limits' => $planLimits, 'source' => 'core'];
        }
        foreach (['site_override' => $siteOv, 'user_override' => $userOv] as $source => $ov) {
            if ($ov === null || self::expired($ov['expires_at'] ?? null, $now)) {
                continue;
            }
            $limits = array_replace($planLimits, is_array($ov['limits'] ?? null) ? $ov['limits'] : []);
            return ['key' => $base['key'], 'tier' => $base['tier'],
                'status' => !empty($ov['is_enabled']) ? 'on' : 'off',
                'limits' => $limits, 'source' => $source, 'expires_at' => $ov['expires_at'] ?? null];
        }
        if ($planIncluded) {
            return $base + ['status' => 'on', 'limits' => $planLimits, 'source' => 'plan'];
        }
        return $base + ['status' => 'locked', 'limits' => $defaults, 'source' => 'none'];
    }

    public static function expired(?string $expiresAt, DateTimeImmutable $now): bool
    {
        return $expiresAt !== null && $expiresAt !== '' && new DateTimeImmutable($expiresAt, new \DateTimeZone('UTC')) <= $now;
    }

    /** True when $current more items may be added under $limit (-1 = unlimited). */
    public static function withinLimit(int $current, mixed $limit): bool
    {
        if ($limit === null || $limit === true) {
            return true;
        }
        if ($limit === false) {
            return false;
        }
        $limit = (int)$limit;
        return $limit === self::UNLIMITED || $current < $limit;
    }

    // ---------------------------------------------------------------- DB-backed API

    /** Active plan for a user (falls back to the default plan). Includes 7-day grace after expiry. */
    public static function planFor(int $userId): array
    {
        if (isset(self::$planCache[$userId])) {
            return self::$planCache[$userId];
        }
        $row = DB::one(
            "SELECT p.*, up.ends_at AS plan_ends_at, up.source AS plan_source
               FROM user_plans up JOIN plans p ON p.id = up.plan_id
              WHERE up.user_id = ? AND up.status = 'active'
                AND (up.ends_at IS NULL OR up.ends_at > (UTC_TIMESTAMP() - INTERVAL 7 DAY))
              ORDER BY up.id DESC LIMIT 1",
            [$userId]
        );
        if ($row) {
            $row['in_grace'] = $row['plan_ends_at'] !== null && $row['plan_ends_at'] <= now_sql();
        } else {
            $row = DB::one('SELECT * FROM plans WHERE is_default = 1 ORDER BY sort LIMIT 1')
                ?? DB::one('SELECT * FROM plans ORDER BY sort LIMIT 1');
            $row['plan_ends_at'] = null;
            $row['in_grace'] = false;
            $row['plan_source'] = 'default';
        }
        $row['limits'] = jdecode($row['limits']);
        return self::$planCache[$userId] = $row;
    }

    public static function planLimit(int $userId, string $key, mixed $default = 0): mixed
    {
        return self::planFor($userId)['limits'][$key] ?? $default;
    }

    /** Resolve every feature for a site. @return array<string,array> keyed by feature key */
    public static function forSite(array $site): array
    {
        $sid = (int)$site['id'];
        if (isset(self::$cache[$sid])) {
            return self::$cache[$sid];
        }
        $plan = self::planFor((int)$site['user_id']);
        $features = DB::all('SELECT * FROM features ORDER BY sort, id');
        $planRows = [];
        foreach (DB::all('SELECT * FROM plan_features WHERE plan_id = ?', [$plan['id']]) as $r) {
            $r['limits'] = jdecode($r['limits'], null);
            $planRows[(int)$r['feature_id']] = $r;
        }
        $ov = ['site' => [], 'user' => []];
        $rows = DB::all(
            "SELECT * FROM feature_overrides WHERE (scope = 'site' AND scope_id = ?) OR (scope = 'user' AND scope_id = ?)",
            [$sid, (int)$site['user_id']]
        );
        foreach ($rows as $r) {
            $r['limits'] = jdecode($r['limits'], null);
            $ov[$r['scope']][(int)$r['feature_id']] = $r;
        }
        $now = now();
        $out = [];
        foreach ($features as $f) {
            $fid = (int)$f['id'];
            $f['default_limits'] = jdecode($f['default_limits']);
            $out[$f['key']] = self::decide($f, $ov['site'][$fid] ?? null, $ov['user'][$fid] ?? null, $planRows[$fid] ?? null, $now)
                + ['feature' => $f];
        }
        return self::$cache[$sid] = $out;
    }

    public static function can(array $site, string $key): bool
    {
        return (self::forSite($site)[$key]['status'] ?? 'off') === 'on';
    }

    public static function status(array $site, string $key): string
    {
        return self::forSite($site)[$key]['status'] ?? 'off';
    }

    public static function limit(array $site, string $key, string $limitKey, mixed $default = 0): mixed
    {
        $r = self::forSite($site)[$key] ?? null;
        if (!$r || $r['status'] !== 'on') {
            return 0;
        }
        return $r['limits'][$limitKey] ?? $default;
    }

    public static function flush(): void
    {
        self::$cache = [];
        self::$planCache = [];
    }
}
