<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Fixed-window rate limiter stored in MySQL (login, reviews, reports, tracking). */
final class RateLimit
{
    /**
     * Register a hit; returns false when the limit is exceeded.
     * The window reset and the increment happen in one statement, and LAST_INSERT_ID(expr) hands back
     * the exact count this request produced, so concurrent requests cannot all slip under the limit.
     */
    public static function hit(string $key, int $max, int $windowSeconds): bool
    {
        $expired = 'window_start < UTC_TIMESTAMP() - INTERVAL ? SECOND';
        DB::query(
            "INSERT INTO rate_limits (`key`, hits, window_start) VALUES (?, 1, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE
               hits = LAST_INSERT_ID(IF($expired, 1, hits + 1)),
               window_start = IF($expired, UTC_TIMESTAMP(), window_start),
               locked_until = IF($expired, NULL, locked_until)",
            [$key, $windowSeconds, $windowSeconds, $windowSeconds]
        );
        // 0 means a fresh row was inserted (first hit in the window).
        $hits = (int)DB::pdo()->lastInsertId();
        return ($hits === 0 ? 1 : $hits) <= $max;
    }

    public static function isLocked(string $key): bool
    {
        $until = DB::value('SELECT locked_until FROM rate_limits WHERE `key` = ?', [$key]);
        return $until !== null && strtotime($until . ' UTC') > time();
    }

    public static function lock(string $key, int $seconds): void
    {
        DB::query(
            'INSERT INTO rate_limits (`key`, hits, window_start, locked_until) VALUES (?, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL ? SECOND)
             ON DUPLICATE KEY UPDATE locked_until = UTC_TIMESTAMP() + INTERVAL ? SECOND',
            [$key, $seconds, $seconds]
        );
    }

    public static function clear(string $key): void
    {
        DB::delete('rate_limits', ['key' => $key]);
    }
}
