<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Feature flags / staged rollout (A16): off | all | percent (stable per-user bucket) | explicit user list. */
final class Flags
{
    private static ?array $flags = null;

    /** Pure: deterministic 0–99 bucket for a user and flag. */
    public static function bucket(string $key, int $userId): int
    {
        return hexdec(substr(hash('sha256', $key . ':' . $userId), 0, 8)) % 100;
    }

    public static function decide(?array $flag, ?int $userId): bool
    {
        if (!$flag) {
            return false;
        }
        return match ($flag['mode']) {
            'all' => true,
            'percent' => $userId !== null && self::bucket($flag['key'], $userId) < (int)$flag['percent'],
            'users' => $userId !== null && in_array($userId, array_map('intval', (array)jdecode($flag['user_ids'] ?? null)), true),
            default => false,
        };
    }

    public static function on(string $key, ?int $userId = null): bool
    {
        if (self::$flags === null) {
            self::$flags = [];
            foreach (DB::all('SELECT * FROM feature_flags') as $f) {
                self::$flags[$f['key']] = $f;
            }
        }
        return self::decide(self::$flags[$key] ?? null, $userId);
    }
}
