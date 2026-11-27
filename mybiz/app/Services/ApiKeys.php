<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Per-site API keys for the public REST API (M15).
 * Token format: bzk_<8 hex prefix>_<40 hex secret>. The prefix is the lookup id; only sha256(token) is stored,
 * so a database leak does not reveal usable keys. The full token is shown exactly once, at creation.
 */
final class ApiKeys
{
    public const SCOPES = [
        'read:site' => 'Business details and opening hours',
        'read:catalog' => 'Catalog / menu items',
        'read:events' => 'Upcoming events',
        'read:reviews' => 'Approved reviews',
        'write:leads' => 'Create enquiries (leads)',
        'webhooks:manage' => 'Create and remove webhook subscriptions (Zapier / Make)',
    ];

    public const MAX_KEYS_PER_SITE = 10;

    /** @return array{id:int,token:string,prefix:string} */
    public static function create(int $siteId, string $name, array $scopes, ?int $userId): array
    {
        $scopes = self::normalizeScopes($scopes);
        if (!$scopes) {
            throw new \InvalidArgumentException('Choose at least one permission.');
        }
        $token = self::generate();
        $prefix = self::parse($token)['prefix'];
        $id = DB::insert('api_keys', [
            'site_id' => $siteId,
            'name' => mb_substr(trim($name) ?: 'API key', 0, 80),
            'key_prefix' => $prefix,
            'key_hash' => self::hash($token),
            'scopes' => jencode($scopes),
            'created_by' => $userId,
        ]);
        return ['id' => $id, 'token' => $token, 'prefix' => $prefix];
    }

    public static function generate(): string
    {
        return 'bzk_' . bin2hex(random_bytes(4)) . '_' . bin2hex(random_bytes(20));
    }

    /** @return array{prefix:string,secret:string}|null */
    public static function parse(string $token): ?array
    {
        if (!preg_match('/^bzk_([0-9a-f]{8})_([0-9a-f]{40})$/', $token, $m)) {
            return null;
        }
        return ['prefix' => $m[1], 'secret' => $m[2]];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Constant-time comparison of a presented token against the stored hash. */
    public static function verify(string $token, string $storedHash): bool
    {
        return $storedHash !== '' && hash_equals($storedHash, self::hash($token));
    }

    /** Scope check: `read:site` etc. Exact match only; no wildcards. */
    public static function allows(array $scopes, string $needed): bool
    {
        return in_array($needed, $scopes, true);
    }

    /**
     * Resolve a presented bearer token to its key row (not revoked, hash verified). Null otherwise.
     * last_used_at is written at most once a minute per key.
     */
    public static function authenticate(string $token): ?array
    {
        $parsed = self::parse($token);
        if (!$parsed) {
            return null;
        }
        $row = DB::one('SELECT * FROM api_keys WHERE key_prefix = ? AND revoked_at IS NULL', [$parsed['prefix']]);
        if (!$row || !self::verify($token, (string)$row['key_hash'])) {
            return null;
        }
        $row['scopes'] = (array)jdecode($row['scopes'], []);
        if (!$row['last_used_at'] || strtotime($row['last_used_at'] . ' UTC') < time() - 60) {
            DB::update('api_keys', ['last_used_at' => now_sql()], ['id' => $row['id']]);
        }
        return $row;
    }

    /** @return string[] Only known scope names, de-duplicated, in catalogue order. */
    public static function normalizeScopes(array $in): array
    {
        $picked = array_values(array_unique(array_filter(array_map('strval', $in), 'is_string')));
        return array_values(array_filter(array_keys(self::SCOPES), fn($s) => in_array($s, $picked, true)));
    }

    public static function forSite(int $siteId): array
    {
        $rows = DB::all('SELECT id, name, key_prefix, scopes, created_at, last_used_at, revoked_at FROM api_keys WHERE site_id = ? ORDER BY id DESC', [$siteId]);
        foreach ($rows as &$r) {
            $r['scopes'] = (array)jdecode($r['scopes'], []);
        }
        return $rows;
    }

    public static function activeCount(int $siteId): int
    {
        return (int)DB::value('SELECT COUNT(*) FROM api_keys WHERE site_id = ? AND revoked_at IS NULL', [$siteId]);
    }

    public static function revoke(int $siteId, int $keyId): bool
    {
        $n = DB::update('api_keys', ['revoked_at' => now_sql()], ['id' => $keyId, 'site_id' => $siteId]);
        if ($n) {
            // Zapier/Make subscriptions created with this key stop with it.
            DB::query("UPDATE webhook_endpoints SET status = 'disabled' WHERE api_key_id = ? AND site_id = ?", [$keyId, $siteId]);
        }
        return $n > 0;
    }
}
