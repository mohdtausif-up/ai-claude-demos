<?php
declare(strict_types=1);

namespace App\Services;

/** Plain-language rendering of limits for the Plans page and usage widgets (FR-PL1). */
final class LimitText
{
    /** @param array $limits e.g. ['items' => 10] @param array $labels e.g. ['items' => 'catalog items'] */
    public static function describe(array $limits, array $labels): string
    {
        $parts = [];
        foreach ($labels as $key => $label) {
            if (!array_key_exists($key, $limits)) {
                continue;
            }
            $v = $limits[$key];
            if ($v === true) {
                $parts[] = $label;
            } elseif ($v === false || $v === 0 || $v === null) {
                continue;
            } elseif ((int)$v === Entitlements::UNLIMITED) {
                $parts[] = "Unlimited $label";
            } else {
                $parts[] = 'Up to ' . number_format((int)$v) . " $label";
            }
        }
        return implode(' · ', $parts);
    }

    public static function value(mixed $v, string $unit = ''): string
    {
        if ($v === true) {
            return '✓';
        }
        if ($v === false || $v === null || $v === 0) {
            return '—';
        }
        if ((int)$v === Entitlements::UNLIMITED) {
            return 'Unlimited';
        }
        return number_format((int)$v) . ($unit ? " $unit" : '');
    }
}
