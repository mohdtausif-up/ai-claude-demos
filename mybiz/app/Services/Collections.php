<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use InvalidArgumentException;

/**
 * Generic, spec-driven CRUD for feature content tables (catalog items, gallery, events, links, locations …).
 * Table and column names come exclusively from feature.json specs — never from the request.
 */
final class Collections
{
    /** @param ?array $site when given, the site's category pack is applied (extra fields, tag vocabulary). */
    public static function spec(string $feature, string $collection, ?array $site = null): array
    {
        $spec = FeatureRegistry::collection($feature, $collection);
        if (!$spec) {
            throw new InvalidArgumentException('Unknown collection.');
        }
        if ($site) {
            $catKey = (string)DB::value('SELECT `key` FROM categories WHERE id = ?', [$site['category_id']]);
            $spec = CategoryPack::applySpec($spec, CategoryPack::for($catKey));
        }
        return $spec;
    }

    public static function list(array $site, array $spec): array
    {
        $table = $spec['name'];
        $rows = DB::all("SELECT * FROM `$table` WHERE site_id = ? ORDER BY sort_order, id", [$site['id']]);
        $mediaIds = [];
        foreach ($rows as $r) {
            foreach ($spec['fields'] as $f) {
                if (in_array($f['type'], ['image', 'file'], true) && !empty($r[$f['name']])) {
                    $mediaIds[] = (int)$r[$f['name']];
                }
            }
        }
        $media = Media::pathsFor($mediaIds);
        $names = $mediaIds ? array_column(DB::all('SELECT id, filename FROM media WHERE id IN (' . implode(',', array_map('intval', $mediaIds)) . ')'), 'filename', 'id') : [];
        foreach ($rows as &$r) {
            $attrs = array_key_exists('attrs', $r) ? (array)jdecode($r['attrs']) : [];
            foreach ($spec['fields'] as $f) {
                if (in_array($f['type'], ['image', 'file'], true)) {
                    $r[$f['name'] . '_url'] = media_url($media[(int)($r[$f['name']] ?? 0)] ?? null);
                    $r[$f['name'] . '_filename'] = $names[(int)($r[$f['name']] ?? 0)] ?? '';
                } elseif ($f['type'] === 'tags') {
                    $r[$f['name']] = jdecode($r[$f['name']] ?? null);
                }
                if (!empty($f['attr'])) {
                    $r[$f['name']] = $attrs[$f['name']] ?? null;
                }
            }
        }
        return $rows;
    }

    /** Current count used for limit enforcement. */
    public static function count(array $site, array $spec): int
    {
        $table = $spec['name'];
        if (($spec['limit_scope'] ?? '') === 'active_events') {
            $now = Sites::localNow($site)->format('Y-m-d H:i:s');
            return (int)DB::value(
                "SELECT COUNT(*) FROM events WHERE site_id = ? AND COALESCE(ends_at, starts_at + INTERVAL 3 HOUR) >= ?",
                [$site['id'], $now]
            );
        }
        if (($spec['limit_scope'] ?? '') === 'active_window') {
            // Offers / announcements: only those not yet expired count toward the limit.
            $now = Sites::localNow($site)->format('Y-m-d H:i:s');
            return (int)DB::value("SELECT COUNT(*) FROM `$table` WHERE site_id = ? AND (ends_at IS NULL OR ends_at >= ?)", [$site['id'], $now]);
        }
        return (int)DB::value("SELECT COUNT(*) FROM `$table` WHERE site_id = ?", [$site['id']]);
    }

    /**
     * Validate + persist one row. Returns [row, null] or [null, error].
     * Limit is checked only on create (FR acceptance: "no item is created" when over the limit).
     */
    public static function save(array $site, array $spec, array $input, ?int $id = null): array
    {
        $table = $spec['name'];
        $limits = Entitlements::forSite($site)[$spec['feature']]['limits'] ?? [];
        $data = [];
        $attrs = null;
        foreach ($spec['fields'] as $f) {
            if (!empty($f['requires_limit']) && empty($limits[$f['requires_limit']])) {
                continue; // field belongs to a higher tier
            }
            [$value, $err] = self::cleanField($site, $spec, $f, $input[$f['name']] ?? null);
            if ($err) {
                return [null, $err];
            }
            if (!empty($f['attr'])) {
                $attrs ??= [];
                if ($value !== null && $value !== '') {
                    $attrs[$f['name']] = $value; // category-pack field → attrs JSON
                }
                continue;
            }
            $data[$f['name']] = $value;
        }
        if ($attrs !== null) {
            if ($id) {
                // Keep attrs from fields not present in this spec (e.g. after a category change).
                $old = (array)jdecode(DB::value("SELECT attrs FROM `$table` WHERE id = ? AND site_id = ?", [$id, $site['id']]));
                $known = array_column(array_filter($spec['fields'], fn($f) => !empty($f['attr'])), 'name');
                $attrs = array_diff_key($old, array_flip($known)) + $attrs;
            }
            $data['attrs'] = $attrs ? jencode($attrs) : null;
        }
        if (isset($input['is_active'])) {
            $data['is_active'] = !empty($input['is_active']) ? 1 : 0;
        }

        if ($id) {
            $exists = DB::value("SELECT id FROM `$table` WHERE id = ? AND site_id = ?", [$id, $site['id']]);
            if (!$exists) {
                return [null, 'Item not found.'];
            }
            DB::update($table, $data, ['id' => $id, 'site_id' => $site['id']]);
        } else {
            if (!empty($spec['limit'])) {
                $limit = $limits[$spec['limit']] ?? 0;
                if (!Entitlements::withinLimit(self::count($site, $spec), $limit)) {
                    return [null, sprintf('Your plan allows up to %d %s. Contact us to add more.', (int)$limit, strtolower($spec['label'] ?? 'items'))];
                }
            }
            $data['site_id'] = $site['id'];
            $data['sort_order'] = (int)DB::value("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM `$table` WHERE site_id = ?", [$site['id']]);
            $id = DB::insert($table, $data);
        }
        $row = DB::one("SELECT * FROM `$table` WHERE id = ?", [$id]);
        return [$row, null];
    }

    public static function delete(array $site, array $spec, int $id): void
    {
        DB::delete($spec['name'], ['id' => $id, 'site_id' => $site['id']]);
    }

    /** @param int[] $ids in desired order */
    public static function reorder(array $site, array $spec, array $ids): void
    {
        $table = $spec['name'];
        DB::transaction(function () use ($table, $site, $ids) {
            foreach (array_values($ids) as $i => $id) {
                DB::query("UPDATE `$table` SET sort_order = ? WHERE id = ? AND site_id = ?", [$i + 1, (int)$id, $site['id']]);
            }
        });
    }

    /** @return array{0:mixed,1:?string} */
    private static function cleanField(array $site, array $spec, array $f, mixed $raw): array
    {
        $label = $f['label'] ?? $f['name'];
        $req = !empty($f['required']);
        $str = is_scalar($raw) ? trim((string)$raw) : '';
        $empty = $str === '' && !is_array($raw);

        switch ($f['type']) {
            case 'bool':
                return [!empty($raw) && $raw !== '0' && $raw !== 'false' ? 1 : 0, null];
            case 'tags':
                $opts = array_column($f['options'] ?? [], 'value');
                $vals = is_array($raw) ? array_values(array_intersect(array_map('strval', $raw), $opts)) : [];
                return [jencode($vals), null];
            case 'number':
                if ($empty) {
                    return $req ? [null, "$label is required."] : [null, null];
                }
                if (!is_numeric($str) || (float)$str < 0) {
                    return [null, "$label must be a positive number."];
                }
                return [round((float)$str, 2), null];
            case 'image':
            case 'file':
            case 'ref':
                if ($empty || (int)$str === 0) {
                    return $req ? [null, "$label is required."] : [null, null];
                }
                $refId = (int)$str;
                $ok = $f['type'] !== 'ref'
                    ? DB::value('SELECT id FROM media WHERE id = ? AND user_id = ? AND kind = ?', [$refId, $site['user_id'], $f['type']])
                    : DB::value("SELECT id FROM `{$f['source']}` WHERE id = ? AND site_id = ?", [$refId, $site['id']]);
                return $ok ? [$refId, null] : [null, "$label is invalid."];
            case 'datetime':
                if ($empty) {
                    return $req ? [null, "$label is required."] : [null, null];
                }
                $d = date_create_immutable(str_replace('T', ' ', $str));
                return $d ? [$d->format('Y-m-d H:i:s'), null] : [null, "$label is not a valid date."];
            case 'select':
                if ($empty) {
                    if ($req) {
                        return [null, "$label is required."];
                    }
                    // Optional selects fall back to the spec default, else the first non-empty option
                    // (columns like links.icon are NOT NULL). Options with value "" stay NULL (e.g. "Automatic").
                    $first = (string)($f['options'][0]['value'] ?? '');
                    return [$f['default'] ?? ($first !== '' ? $first : null), null];
                }
                $opts = array_column($f['options'] ?? [], 'value');
                return in_array($str, $opts, true) ? [$str, null] : [null, "$label has an invalid value."];
            case 'url':
                if ($empty) {
                    return $req ? [null, "$label is required."] : ['', null];
                }
                if (!preg_match('#^https?://#i', $str)) {
                    $str = 'https://' . $str;
                }
                if (($f['validate'] ?? '') === 'video' && !Embeds::video($str)) {
                    return [null, 'Use a YouTube or Vimeo video link.'];
                }
                return filter_var($str, FILTER_VALIDATE_URL) ? [mb_substr($str, 0, 500), null] : [null, "$label must be a valid link."];
            case 'email':
                if ($empty) {
                    return $req ? [null, "$label is required."] : ['', null];
                }
                return filter_var($str, FILTER_VALIDATE_EMAIL) ? [$str, null] : [null, "$label must be a valid email."];
            case 'decimal':
                if ($empty) {
                    return [null, null];
                }
                return is_numeric($str) ? [(float)$str, null] : [null, "$label must be a number."];
            default: // text, textarea, tel
                if ($empty && $req) {
                    return [null, "$label is required."];
                }
                $max = (int)($f['max'] ?? ($f['type'] === 'textarea' ? 2000 : 190));
                return [mb_substr($str, 0, $max), null];
        }
    }
}
