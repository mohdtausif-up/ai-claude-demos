<?php
declare(strict_types=1);

namespace App\Services;

/** WCAG 2.1 contrast ratio helpers (auto-contrast check for custom colours, §17.4). */
final class Contrast
{
    public static function ratio(string $hexA, string $hexB): float
    {
        $la = self::luminance($hexA);
        $lb = self::luminance($hexB);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    public static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $c = array_map(function ($i) use ($hex) {
            $v = hexdec(substr($hex, $i, 2)) / 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, [0, 2, 4]);
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    /** Best text colour (#fff or #111) for a background, and whether it reaches AA (4.5:1). */
    public static function inkFor(string $bg): array
    {
        $white = self::ratio($bg, '#ffffff');
        $black = self::ratio($bg, '#111111');
        return $white >= $black ? ['#ffffff', $white >= 4.5] : ['#111111', $black >= 4.5];
    }
}
