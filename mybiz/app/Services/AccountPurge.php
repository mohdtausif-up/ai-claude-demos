<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Hard purge of an owner account's content (FR-S2 "delete", same steps as the 30-day cron purge):
 * sites (cascades to their items), every media row and file, then the user row is soft-deleted.
 * Returns counts only — never file paths or personal data.
 */
final class AccountPurge
{
    /** @return array{sites:int,media:int} */
    public static function purgeUser(int $userId): array
    {
        $sites = (int)DB::value('SELECT COUNT(*) FROM sites WHERE user_id = ?', [$userId]);
        $mediaRows = DB::all('SELECT id, path, variants FROM media WHERE user_id = ?', [$userId]);

        DB::transaction(function () use ($userId) {
            DB::query('DELETE FROM sites WHERE user_id = ?', [$userId]);
            DB::query('DELETE FROM media WHERE user_id = ?', [$userId]);
            DB::query("UPDATE users SET deleted_at = UTC_TIMESTAMP(), status = 'suspended' WHERE id = ?", [$userId]);
        });

        // Files go after the rows are gone, so a failed transaction never leaves dangling rows pointing at deleted files.
        $base = PUBLIC_PATH . '/uploads/';
        foreach ($mediaRows as $m) {
            self::unlinkUpload($base, (string)$m['path']);
            foreach ((array)jdecode($m['variants'] ?? null, []) as $vp) {
                self::unlinkUpload($base, (string)$vp);
            }
        }
        PageCache::forgetUser($userId);
        Entitlements::flush();

        return ['sites' => $sites, 'media' => count($mediaRows)];
    }

    /** Only delete files that resolve inside the uploads directory (defence against odd stored paths). */
    private static function unlinkUpload(string $base, string $rel): void
    {
        $abs = self::uploadPath($base, $rel);
        if ($abs !== null && is_file($abs)) {
            @unlink($abs);
        }
    }

    /** Absolute path for a stored upload, or null for empty / traversal / absolute / scheme-bearing values. Pure. */
    public static function uploadPath(string $base, string $rel): ?string
    {
        $rel = ltrim($rel, '/');
        if ($rel === '' || str_contains($rel, '..') || str_contains($rel, '\\') || str_contains($rel, ':') || str_contains($rel, "\0")) {
            return null;
        }
        return rtrim($base, '/') . '/' . $rel;
    }
}
