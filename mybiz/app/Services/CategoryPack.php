<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Category packs: category-specific fields, tags, booking mode and presets layered over the shared schema. */
final class CategoryPack
{
    private static array $cache = [];

    public static function defaults(): array
    {
        static $d = null;
        return $d ??= require APP_PATH . '/Data/category_packs.php';
    }

    /** Pack for a category key: admin-edited DB config first, file defaults as fallback. */
    public static function for(string $categoryKey): array
    {
        if (!isset(self::$cache[$categoryKey])) {
            $db = DB::value('SELECT config FROM categories WHERE `key` = ?', [$categoryKey]);
            self::$cache[$categoryKey] = (array)jdecode($db, null) ?: (self::defaults()[$categoryKey] ?? []);
        }
        return self::$cache[$categoryKey];
    }

    /** Pure: apply a pack to a collection spec (tag vocabulary + extra `attr` fields). */
    public static function applySpec(array $spec, array $pack): array
    {
        $over = $pack['fields'][$spec['name']] ?? null;
        if (!$over) {
            return $spec;
        }
        foreach ($spec['fields'] as &$f) {
            if ($f['type'] === 'tags' && !empty($over['tags'])) {
                $f['options'] = $over['tags'];
            }
        }
        unset($f);
        $existing = array_column($spec['fields'], 'name');
        foreach ($over['extra'] ?? [] as $x) {
            if (!in_array($x['name'], $existing, true)) {
                $spec['fields'][] = $x + ['attr' => true];
            }
        }
        return $spec;
    }

    /** Human-readable attrs for public rendering: [label => value]. */
    public static function describeAttrs(array $pack, string $collection, ?array $attrs): array
    {
        $out = [];
        foreach ($pack['fields'][$collection]['extra'] ?? [] as $x) {
            $v = $attrs[$x['name']] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            if ($x['type'] === 'select') {
                foreach ($x['options'] ?? [] as $o) {
                    if ((string)$o['value'] === (string)$v) {
                        $v = $o['label'];
                    }
                }
            }
            $out[preg_replace('/\s*\(.*\)$/', '', $x['label'])] = (string)$v;
        }
        return $out;
    }

    public static function tagLabels(array $pack, string $collection): array
    {
        $out = [];
        foreach ($pack['fields'][$collection]['tags'] ?? [] as $t) {
            $out[$t['value']] = $t['label'];
        }
        return $out;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
