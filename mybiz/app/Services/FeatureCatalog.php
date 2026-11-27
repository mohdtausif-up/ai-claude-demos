<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use InvalidArgumentException;

/**
 * Super Admin feature creation (FR-S4). Writes a capability feature definition to app/Features/{key}/feature.json
 * and registers it in the `features` table, so it appears in the registry and plan manager immediately.
 * Code-level features (render/data) still ship as normal modules; this creates metadata-only capabilities.
 */
final class FeatureCatalog
{
    public const TIERS = ['free', 'premium', 'business'];

    /**
     * @param array{key:string,name:string,description?:string,icon?:string,default_tier?:string,default_limits?:string} $in
     * @return string the new feature key
     */
    public static function create(array $in): string
    {
        $key = strtolower(trim((string)($in['key'] ?? '')));
        if (!preg_match('/^[a-z][a-z0-9_]{2,39}$/', $key)) {
            throw new InvalidArgumentException('Key must be 3–40 characters: lowercase letters, digits and underscores, starting with a letter.');
        }
        $name = trim((string)($in['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            throw new InvalidArgumentException('Name must be 2–100 characters.');
        }
        $description = mb_substr(trim((string)($in['description'] ?? '')), 0, 255);
        $icon = strtolower(trim((string)($in['icon'] ?? 'menu')));
        if (!preg_match('/^[a-z-]{1,40}$/', $icon)) {
            $icon = 'menu';
        }
        $tier = (string)($in['default_tier'] ?? 'free');
        if (!in_array($tier, self::TIERS, true)) {
            throw new InvalidArgumentException('Unknown tier.');
        }
        $limits = self::limits((string)($in['default_limits'] ?? ''));

        $dir = APP_PATH . '/Features/' . $key;
        if (is_dir($dir) || DB::value('SELECT id FROM features WHERE `key` = ?', [$key])) {
            throw new InvalidArgumentException("A feature with key “{$key}” already exists. Keys cannot be overwritten.");
        }

        $def = [
            'key' => $key,
            'name' => $name,
            'icon' => $icon,
            'description' => $description,
            'kind' => 'capability',
            'default_tier' => $tier,
            'default_limits' => (object)$limits,
            'limit_labels' => (object)[],
            'sort' => 500,
        ];
        if (!mkdir($dir, 0775, false) && !is_dir($dir)) {
            throw new InvalidArgumentException('Could not create the feature folder.');
        }
        $json = json_encode($def, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        if (file_put_contents($dir . '/feature.json', $json) === false) {
            @rmdir($dir);
            throw new InvalidArgumentException('Could not write the feature definition.');
        }

        FeatureRegistry::rebuild(); // make the new feature visible to this request and later ones
        DB::insert('features', [
            'key' => $key, 'name' => $name, 'icon' => $icon, 'description' => $description,
            'kind' => 'capability', 'is_core' => 0, 'default_tier' => $tier,
            'default_limits' => jencode((object)$limits), 'limit_labels' => jencode((object)[]),
            'is_active' => 1, 'sort' => 500,
        ]);
        return $key;
    }

    /**
     * Parse a JSON object of limit name → int|bool. Empty input means no limits.
     * @return array<string,int|bool>
     */
    public static function limits(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $v = json_decode($raw, true);
        if (!is_array($v) || array_is_list($v) || count($v) > 20) {
            throw new InvalidArgumentException('Default limits must be a JSON object with at most 20 entries, e.g. {"items": 5}.');
        }
        $out = [];
        foreach ($v as $k => $val) {
            if (!preg_match('/^[a-z_]{1,40}$/', (string)$k) || !(is_int($val) || is_bool($val))) {
                throw new InvalidArgumentException("Limit “{$k}” must be a lowercase name with a whole number or true/false.");
            }
            if (is_int($val) && ($val < -1 || $val > 1000000)) {
                throw new InvalidArgumentException("Limit “{$k}” is out of range (-1 = unlimited).");
            }
            $out[$k] = $val;
        }
        return $out;
    }
}
