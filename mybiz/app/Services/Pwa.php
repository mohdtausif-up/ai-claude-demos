<?php
declare(strict_types=1);

namespace App\Services;

/** Installable business pages (V05): per-site web manifest + PNG icons generated from the logo. */
final class Pwa
{
    public const SIZES = [180, 192, 512];

    public static function manifest(array $site, string $startUrl): array
    {
        $c = Sites::context($site);
        $t = $c['theme']['tokens'] ?? [];
        $base = rtrim($startUrl, '/');
        return [
            'name' => $site['name'],
            'short_name' => mb_substr($site['name'], 0, 12),
            'description' => mb_substr((string)($site['tagline'] ?: $site['description']), 0, 200),
            'start_url' => $startUrl . '?src=pwa',
            'scope' => $startUrl,
            'display' => 'standalone',
            'background_color' => $t['--bg'] ?? '#ffffff',
            'theme_color' => $t['--primary'] ?? '#0b6bcb',
            'icons' => array_map(fn($s) => ['src' => $base . "/icon-$s.png", 'sizes' => "{$s}x{$s}", 'type' => 'image/png', 'purpose' => 'any maskable'], [192, 512]),
        ];
    }

    /** Square PNG icon: the logo on the theme colour, or the first letter when there is no logo. */
    public static function icon(array $site, int $size): string
    {
        $c = Sites::context($site);
        [$r, $g, $b] = sscanf($c['theme']['tokens']['--primary'] ?? '#0b6bcb', '#%02x%02x%02x');
        $im = imagecreatetruecolor($size, $size);
        imagefill($im, 0, 0, imagecolorallocate($im, $r, $g, $b));
        $logo = null;
        if ($site['logo_media_id'] && ($path = Media::pathsFor([(int)$site['logo_media_id']])[(int)$site['logo_media_id']] ?? null)) {
            $logo = @imagecreatefromstring((string)@file_get_contents(PUBLIC_PATH . '/uploads/' . $path));
        }
        if ($logo) {
            // Maskable safe zone: keep the logo inside the central 80%.
            $inner = (int)($size * 0.72);
            $off = (int)(($size - $inner) / 2);
            imagecopyresampled($im, $logo, $off, $off, 0, 0, $inner, $inner, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        } else {
            $ink = Contrast::inkFor(sprintf('#%02x%02x%02x', $r, $g, $b))[0] === '#ffffff' ? imagecolorallocate($im, 255, 255, 255) : imagecolorallocate($im, 17, 17, 17);
            $font = 5;
            $ch = strtoupper(mb_substr(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $site['name']) ?: 'B', 0, 1));
            // Scale the built-in bitmap font up for a crisp letter.
            $tmp = imagecreatetruecolor(imagefontwidth($font), imagefontheight($font));
            imagefill($tmp, 0, 0, imagecolorallocate($tmp, $r, $g, $b));
            imagestring($tmp, $font, 0, 0, $ch, $ink);
            $h = (int)($size * 0.55);
            $w = (int)($h * imagefontwidth($font) / imagefontheight($font));
            imagecopyresized($im, $tmp, (int)(($size - $w) / 2), (int)(($size - $h) / 2), 0, 0, $w, $h, imagesx($tmp), imagesy($tmp));
            imagedestroy($tmp);
        }
        ob_start();
        imagepng($im, null, 6);
        imagedestroy($im);
        return (string)ob_get_clean();
    }
}
