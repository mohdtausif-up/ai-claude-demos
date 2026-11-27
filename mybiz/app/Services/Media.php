<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Image uploads: validated, re-encoded with GD (strips EXIF), resized, quota-checked (FR-C6). */
final class Media
{
    private const MAX_DIM = 1600;
    private const MAX_SOURCE_DIM = 8000;
    private const ALLOWED = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    public const VARIANT_WIDTHS = [480, 960];

    /** @param int[] $ids @return array<int,string> id => srcset string (empty when no variants) */
    public static function srcsets(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach (DB::all('SELECT id, path, w, variants FROM media WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $m) {
            $v = (array)jdecode($m['variants'], []);
            if (!$v) {
                continue;
            }
            $parts = [];
            foreach ($v as $w => $p) {
                $parts[] = media_url($p) . " {$w}w";
            }
            $parts[] = media_url($m['path']) . " {$m['w']}w";
            $out[(int)$m['id']] = implode(', ', $parts);
        }
        return $out;
    }

    /** Max upload size in MB: Super Admin setting (AppSettings) → UPLOAD_MAX_MB → 5. Clamped to 1–50. */
    public static function maxUploadMb(): int
    {
        return max(1, min(50, (int)AppSettings::get('upload_max_mb', 'UPLOAD_MAX_MB', '5')));
    }

    /** @return array{0:?array,1:?string} [media row, error] */
    public static function upload(array $user, ?int $siteId, array $file, string $alt = ''): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return [null, 'Upload failed. Please try again.'];
        }
        $maxMb = self::maxUploadMb();
        if ($file['size'] > $maxMb * 1024 * 1024) {
            return [null, "Image is too large (max {$maxMb} MB)."];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, self::ALLOWED, true)) {
            return [null, 'Only JPG, PNG, WebP or GIF images are allowed.'];
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || $info[0] < 16 || $info[1] < 16 || $info[0] > self::MAX_SOURCE_DIM || $info[1] > self::MAX_SOURCE_DIM) {
            return [null, 'Image dimensions are not supported.'];
        }
        $src = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
        if (!$src) {
            return [null, 'Could not read the image.'];
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, self::MAX_DIM / max($w, $h));
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        $useWebp = function_exists('imagewebp');
        $ext = $useWebp ? 'webp' : 'jpg';
        $rel = gmdate('Y/m') . '/' . bin2hex(random_bytes(12)) . '.' . $ext;
        $abs = PUBLIC_PATH . '/uploads/' . $rel;
        if (!is_dir(dirname($abs))) {
            mkdir(dirname($abs), 0775, true);
        }
        $ok = $useWebp ? imagewebp($dst, $abs, 82) : imagejpeg($dst, $abs, 85);
        // Responsive variants for srcset (Phase 4 performance): smaller widths only.
        $variants = [];
        foreach (self::VARIANT_WIDTHS as $vw) {
            if ($nw <= $vw * 1.15) {
                continue;
            }
            $vh = (int)round($nh * $vw / $nw);
            $v = imagecreatetruecolor($vw, $vh);
            imagealphablending($v, false);
            imagesavealpha($v, true);
            imagecopyresampled($v, $dst, 0, 0, 0, 0, $vw, $vh, $nw, $nh);
            $vrel = preg_replace('/\.(\w+)$/', "-{$vw}.$1", $rel);
            if ($useWebp ? imagewebp($v, PUBLIC_PATH . '/uploads/' . $vrel, 80) : imagejpeg($v, PUBLIC_PATH . '/uploads/' . $vrel, 82)) {
                $variants[$vw] = $vrel;
            }
            imagedestroy($v);
        }
        imagedestroy($dst);
        if (!$ok) {
            return [null, 'Could not save the image.'];
        }
        $size = (int)filesize($abs);
        foreach ($variants as $vrel) {
            $size += (int)filesize(PUBLIC_PATH . '/uploads/' . $vrel);
        }

        $quotaMb = (int)Entitlements::planLimit((int)$user['id'], 'storage_mb', 50);
        if ($quotaMb !== Entitlements::UNLIMITED && self::usedBytes((int)$user['id']) + $size > $quotaMb * 1024 * 1024) {
            @unlink($abs);
            return [null, "Storage quota reached ({$quotaMb} MB). Delete images or contact us about a larger plan."];
        }
        $id = DB::insert('media', [
            'user_id' => $user['id'], 'site_id' => $siteId, 'path' => $rel,
            'mime' => $useWebp ? 'image/webp' : 'image/jpeg', 'size' => $size, 'w' => $nw, 'h' => $nh,
            'variants' => $variants ? jencode($variants) : null,
            'alt' => mb_substr($alt, 0, 255),
        ]);
        return [DB::one('SELECT * FROM media WHERE id = ?', [$id]), null];
    }

    /** Documents for the Downloads section (C22): PDF only, stored as-is, always served as an attachment. */
    public static function uploadFile(array $user, ?int $siteId, array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return [null, 'Upload failed. Please try again.'];
        }
        if ($file['size'] > 10 * 1024 * 1024) {
            return [null, 'File is too large (max 10 MB).'];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $head = (string)file_get_contents($file['tmp_name'], false, null, 0, 5);
        if ($mime !== 'application/pdf' || $head !== '%PDF-') {
            return [null, 'Only PDF documents are allowed.'];
        }
        $quotaMb = (int)Entitlements::planLimit((int)$user['id'], 'storage_mb', 50);
        if ($quotaMb !== Entitlements::UNLIMITED && self::usedBytes((int)$user['id']) + (int)$file['size'] > $quotaMb * 1024 * 1024) {
            return [null, "Storage quota reached ({$quotaMb} MB). Delete files or contact us about a larger plan."];
        }
        $rel = 'docs/' . gmdate('Y/m') . '/' . bin2hex(random_bytes(12)) . '.pdf';
        $abs = PUBLIC_PATH . '/uploads/' . $rel;
        if (!is_dir(dirname($abs))) {
            mkdir(dirname($abs), 0775, true);
        }
        if (!move_uploaded_file($file['tmp_name'], $abs)) {
            return [null, 'Could not save the file.'];
        }
        $name = preg_replace('/[^\w .()-]+/u', '_', basename((string)$file['name'])) ?: 'document.pdf';
        $id = DB::insert('media', [
            'user_id' => $user['id'], 'site_id' => $siteId, 'kind' => 'file', 'path' => $rel,
            'filename' => mb_substr($name, 0, 190), 'mime' => 'application/pdf', 'size' => (int)filesize($abs), 'w' => 0, 'h' => 0,
        ]);
        return [DB::one('SELECT * FROM media WHERE id = ?', [$id]), null];
    }

    public static function usedBytes(int $userId): int
    {
        return (int)DB::value('SELECT COALESCE(SUM(size), 0) FROM media WHERE user_id = ?', [$userId]);
    }

    /** @param int[] $ids @return array<int,string> id => path */
    public static function pathsFor(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $rows = DB::all('SELECT id, path FROM media WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
        return array_column($rows, 'path', 'id');
    }

    public static function url(?int $id): string
    {
        return $id ? media_url(self::pathsFor([$id])[$id] ?? null) : '';
    }

    public static function delete(array $user, int $id): bool
    {
        $m = DB::one('SELECT * FROM media WHERE id = ? AND user_id = ?', [$id, $user['id']]);
        if (!$m) {
            return false;
        }
        @unlink(PUBLIC_PATH . '/uploads/' . $m['path']);
        foreach ((array)jdecode($m['variants'] ?? null, []) as $vp) {
            @unlink(PUBLIC_PATH . '/uploads/' . $vp);
        }
        DB::delete('media', ['id' => $id]);
        return true;
    }
}
