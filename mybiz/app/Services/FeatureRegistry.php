<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Discovers self-contained feature modules in app/Features/{key}/:
 *   feature.json  — metadata, default tier/limits, editable collections (field specs)
 *   data.php      — returns fn(array $site, array $ent, array $ctx): ?array   (public data loader; null/empty = not rendered)
 *   render.php    — public section partial
 *   admin.php     — optional custom CMS editor (otherwise generic collection editor is used)
 * Adding a feature = adding a folder + running seed; core code is untouched.
 */
final class FeatureRegistry
{
    private static ?array $defs = null;

    /** Compiled registry cache. Scanning 85+ feature.json files on every request is slow on bind mounts (Docker on Windows). */
    private static function cacheFile(): string
    {
        return STORAGE_PATH . '/cache/feature-registry.php';
    }

    /** @return array<string,array> */
    public static function all(): array
    {
        if (self::$defs !== null) {
            return self::$defs;
        }
        $cache = self::cacheFile();
        // Local dev edits feature.json by hand, so skip the compiled cache there; production uses it (rebuilt by bin/seed.php).
        if (!is_local() && is_file($cache)) {
            $cached = @include $cache;
            if (is_array($cached)) {
                return self::$defs = $cached;
            }
        }
        return self::$defs = self::scan(true);
    }

    /** Re-scan app/Features and rewrite the cache. Called by bin/seed.php and after a feature is created. */
    public static function rebuild(): array
    {
        self::$defs = null;
        return self::$defs = self::scan(true);
    }

    /** @return array<string,array> */
    private static function scan(bool $writeCache): array
    {
        $defs = [];
        foreach (glob(APP_PATH . '/Features/*/feature.json') ?: [] as $file) {
            $def = json_decode((string)file_get_contents($file), true);
            if (!is_array($def) || empty($def['key'])) {
                continue;
            }
            $def['dir'] = dirname($file);
            $def['collections'] ??= [];
            $defs[$def['key']] = $def;
        }
        uasort($defs, fn($a, $b) => ($a['sort'] ?? 100) <=> ($b['sort'] ?? 100));
        if ($writeCache) {
            $dir = dirname(self::cacheFile());
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $tmp = self::cacheFile() . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (@file_put_contents($tmp, "<?php\nreturn " . var_export($defs, true) . ";\n", LOCK_EX) !== false) {
                @rename($tmp, self::cacheFile());
            }
        }
        return $defs;
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function collection(string $featureKey, string $collection): ?array
    {
        $c = self::get($featureKey)['collections'][$collection] ?? null;
        return $c ? $c + ['name' => $collection, 'feature' => $featureKey] : null;
    }

    public static function hasFile(string $key, string $file): bool
    {
        $d = self::get($key);
        return $d !== null && is_file($d['dir'] . '/' . $file);
    }

    public static function path(string $key, string $file): string
    {
        return self::get($key)['dir'] . '/' . $file;
    }
}
