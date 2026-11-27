<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Services\Social\Vault;

/**
 * Runtime settings editable from the Super Admin (FR-S10).
 *
 * Resolution order for every key: database (`settings` table) → environment variable → default.
 * Secrets are stored encrypted with Vault (AES-256-GCM, keyed from APP_KEY) and are never returned
 * in full by the admin UI (use `mask()`).
 *
 * Keys in use (see .env.example for the env names):
 *   upload_max_mb            ← UPLOAD_MAX_MB
 *   smtp_host / smtp_port / smtp_user / smtp_from  ← SMTP_HOST / SMTP_PORT / SMTP_USER / MAIL_FROM
 *   smtp_password (secret)   ← SMTP_PASS
 *   google_client_id         ← GOOGLE_CLIENT_ID
 *   google_client_secret (secret) ← GOOGLE_CLIENT_SECRET
 */
final class AppSettings
{
    /** @var array<string, string|null> per-request cache of resolved raw values */
    private static array $cache = [];

    /** Non-secret setting with env fallback. */
    public static function get(string $key, string $envVar = '', string $default = ''): string
    {
        $raw = self::row($key);
        if ($raw !== null && is_string($raw) && $raw !== '') {
            return $raw;
        }
        if ($envVar !== '') {
            $env = (string)env($envVar, '');
            if ($env !== '') {
                return $env;
            }
        }
        return $default;
    }

    /** Secret setting with env fallback. Returns the plain text; callers must never echo it back in full. */
    public static function secret(string $key, string $envVar = ''): string
    {
        $raw = self::row($key);
        if ($raw !== null && is_string($raw) && $raw !== '') {
            $plain = Vault::decrypt($raw);
            if ($plain !== null && $plain !== '') {
                return $plain;
            }
        }
        if ($envVar !== '') {
            return (string)env($envVar, '');
        }
        return '';
    }

    /** True when a value (DB or env) is present, without revealing it. */
    public static function isSet(string $key, string $envVar = '', bool $secret = false): bool
    {
        return $secret
            ? self::secret($key, $envVar) !== ''
            : self::get($key, $envVar) !== '';
    }

    /**
     * Store a value in the database. Empty string removes the DB override (falls back to env again).
     * Secrets are encrypted; a missing APP_KEY raises an exception from Vault.
     */
    public static function set(string $key, string $value, bool $secret = false): void
    {
        if (!preg_match('/^[a-z0-9_]{1,60}$/', $key)) {
            throw new \InvalidArgumentException('Invalid setting key.');
        }
        if ($value === '') {
            DB::query('DELETE FROM settings WHERE `key` = ?', [$key]);
            self::$cache[$key] = null;
            return;
        }
        $stored = $secret ? Vault::encrypt($value) : $value;
        DB::query(
            'INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$key, jencode($stored)]
        );
        self::$cache[$key] = $stored;
    }

    /** Where the effective value comes from: 'admin' (database), 'env' or 'unset'. Never reveals the value. */
    public static function source(string $key, string $envVar = '', bool $secret = false): string
    {
        $raw = self::row($key);
        if ($raw !== null && $raw !== '') {
            return 'admin';
        }
        return $envVar !== '' && (string)env($envVar, '') !== '' ? 'env' : 'unset';
    }

    /** Masked representation for the admin UI: "••••abcd" (last 4 chars), or "" when unset. */
    public static function mask(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        return str_repeat('•', max(4, strlen($plain) - 4)) . substr($plain, -4);
    }

    /** Forget cached values (used after writes in long-running CLI jobs and tests). */
    public static function flush(): void
    {
        self::$cache = [];
    }

    /** Raw stored value (decoded JSON), or null when no DB row exists. Cached per request. */
    private static function row(string $key): ?string
    {
        if (!array_key_exists($key, self::$cache)) {
            $json = DB::value('SELECT value FROM settings WHERE `key` = ?', [$key]);
            $v = $json === null ? null : jdecode((string)$json, null);
            self::$cache[$key] = is_string($v) ? $v : null;
        }
        return self::$cache[$key];
    }
}
