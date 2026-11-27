<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use DateTimeImmutable;
use DateTimeZone;

final class Sites
{
    public const STATUSES = ['draft', 'published', 'unpublished', 'suspended'];

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM sites WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    /** Role → abilities for staff accounts (M08). */
    public const ROLE_CAN = [
        'owner' => ['view', 'moderate', 'edit', 'owner'],
        'editor' => ['view', 'moderate', 'edit'],
        'moderator' => ['view', 'moderate'],
        'viewer' => ['view'],
    ];

    /**
     * Site lookup for the signed-in user: owners and active staff members.
     * 404 for anyone else (no existence leak). The returned row carries `_role`.
     */
    public static function forOwner(int|string $id, array $user, string $need = 'view'): array
    {
        $s = DB::one('SELECT * FROM sites WHERE id = ? AND deleted_at IS NULL', [(int)$id]);
        $role = null;
        if ($s && (int)$s['user_id'] === (int)$user['id']) {
            $role = 'owner';
        } elseif ($s) {
            $role = DB::value("SELECT role FROM site_members WHERE site_id = ? AND user_id = ? AND status = 'active'", [$s['id'], $user['id']]) ?: null;
        }
        if (!$s || !$role) {
            not_found('Site not found');
        }
        if (!in_array($need, self::ROLE_CAN[$role], true)) {
            abort(403, 'Your role on this site (' . $role . ') does not allow this.');
        }
        $s['_role'] = $role;
        return $s;
    }

    public static function can(array $site, string $ability): bool
    {
        return in_array($ability, self::ROLE_CAN[$site['_role'] ?? 'owner'] ?? [], true);
    }

    /** Sites the user owns plus sites shared with them. */
    public static function accessible(array $user): array
    {
        return DB::all(
            "SELECT s.*, c.name AS category_name, 'owner' AS _role FROM sites s JOIN categories c ON c.id = s.category_id
              WHERE s.user_id = ? AND s.deleted_at IS NULL
             UNION ALL
             SELECT s.*, c.name AS category_name, m.role AS _role FROM site_members m JOIN sites s ON s.id = m.site_id JOIN categories c ON c.id = s.category_id
              WHERE m.user_id = ? AND m.status = 'active' AND s.deleted_at IS NULL
             ORDER BY created_at DESC",
            [$user['id'], $user['id']]
        );
    }

    public static function localNow(array $site): DateTimeImmutable
    {
        try {
            $tz = new DateTimeZone($site['timezone'] ?: 'UTC');
        } catch (\Throwable) {
            $tz = new DateTimeZone('UTC');
        }
        return new DateTimeImmutable('now', $tz);
    }

    /** Category, template and theme for a site, JSON decoded. */
    public static function context(array $site): array
    {
        $cat = DB::one('SELECT * FROM categories WHERE id = ?', [$site['category_id']]);
        $tpl = DB::one('SELECT * FROM templates WHERE id = ?', [$site['template_id']]);
        $theme = DB::one('SELECT * FROM themes WHERE id = ?', [$site['theme_id']]);
        foreach (['default_features', 'default_order', 'labels', 'starter'] as $k) {
            $cat[$k] = jdecode($cat[$k] ?? null);
        }
        $tpl['config'] = jdecode($tpl['config'] ?? null);
        $theme['tokens'] = jdecode($theme['tokens'] ?? null);
        $settings = jdecode($site['settings'] ?? null);
        // Custom colours are a premium capability; ignored when not entitled.
        if (!empty($settings['custom_colors']) && Entitlements::can($site, 'custom_colors')) {
            foreach ($settings['custom_colors'] as $k => $v) {
                if (in_array($k, ['--primary', '--accent'], true) && preg_match('/^#[0-9a-f]{6}$/i', (string)$v)) {
                    $theme['tokens'][$k] = $v;
                }
            }
            $theme['tokens']['--primary-ink'] = Contrast::inkFor((string)$theme['tokens']['--primary'])[0];
        }
        // Style customiser (M11): font pair + corner radius + button shape, premium only.
        $buttons = 'pill';
        if (!empty($settings['style']) && Entitlements::can($site, 'style_customizer')) {
            $design = self::design();
            $st = $settings['style'];
            if (($pair = $design['font_pairs'][$st['font'] ?? ''] ?? null) && $pair[1]) {
                $theme['tokens']['--font-head'] = $pair[1];
                $theme['tokens']['--font-body'] = $pair[2];
            }
            if ($r = $design['radius'][$st['radius'] ?? ''] ?? null) {
                $theme['tokens']['--radius'] = $r;
            }
            if (isset($design['buttons'][$st['buttons'] ?? ''])) {
                $buttons = $st['buttons'];
            }
        }
        $theme['dark'] = in_array($theme['key'] ?? '', self::design()['dark_themes'], true);
        return ['category' => $cat, 'template' => $tpl, 'theme' => $theme, 'settings' => $settings, 'buttons' => $buttons,
            'seo' => jdecode($site['seo'] ?? null), 'social' => jdecode($site['social'] ?? null)];
    }

    public static function design(): array
    {
        static $d = null;
        return $d ??= require APP_PATH . '/Data/design.php';
    }

    /** Pure: is a section inside its schedule window? (G10 scheduled publishing) */
    public static function inSchedule(?array $cfg, string $nowLocal): bool
    {
        $from = $cfg['show_from'] ?? null;
        $until = $cfg['show_until'] ?? null;
        return (!$from || $nowLocal >= $from) && (!$until || $nowLocal < $until);
    }

    public static function label(array $category, string $key, ?string $fallback = null): string
    {
        return $category['labels'][$key] ?? $fallback ?? (FeatureRegistry::get($key)['name'] ?? ucfirst($key));
    }

    /**
     * Section features for a site in owner-defined order, with entitlement status.
     * @return array<int,array{key:string,def:array,ent:array,visible:bool,label:string,sort:int}>
     */
    public static function sections(array $site, ?array $category = null): array
    {
        $category ??= self::context($site)['category'];
        $ent = Entitlements::forSite($site);
        $rows = [];
        foreach (DB::all('SELECT f.`key`, sf.is_visible, sf.sort_order, sf.config FROM site_features sf JOIN features f ON f.id = sf.feature_id WHERE sf.site_id = ?', [$site['id']]) as $r) {
            $rows[$r['key']] = $r;
        }
        $defaultOrder = array_flip($category['default_order'] ?? []);
        $out = [];
        foreach (FeatureRegistry::all() as $key => $def) {
            if (($def['kind'] ?? 'section') !== 'section' || !empty($def['is_core']) || !isset($ent[$key])) {
                continue;
            }
            $applicable = $ent[$key]['feature']['categories'] ?? null; // WS4: feature.json "categories" is an array (or a JSON string from the DB)
            if (is_string($applicable)) {
                $applicable = jdecode($applicable);
            }
            if ($applicable && !in_array($category['key'], (array)$applicable, true)) {
                continue;
            }
            $r = $rows[$key] ?? null;
            $out[] = [
                'key' => $key,
                'def' => $def,
                'ent' => $ent[$key],
                'visible' => $r ? (bool)$r['is_visible'] : in_array($key, $category['default_features'] ?? [], true),
                'label' => self::label($category, $key, $def['name']),
                'sort' => $r ? (int)$r['sort_order'] : 1000 + ($defaultOrder[$key] ?? 99),
                'schedule' => array_intersect_key((array)jdecode($r['config'] ?? null), ['show_from' => 1, 'show_until' => 1]),
            ];
        }
        usort($out, fn($a, $b) => $a['sort'] <=> $b['sort']);
        return $out;
    }

    /** @param array<string,array{show_from:?string,show_until:?string}> $schedules */
    public static function saveSchedules(array $site, array $schedules): void
    {
        foreach ($schedules as $key => $s) {
            $cfg = self::featureConfig($site, (string)$key);
            foreach (['show_from', 'show_until'] as $k) {
                $v = trim((string)($s[$k] ?? ''));
                $d = $v !== '' ? date_create_immutable(str_replace('T', ' ', $v)) : null;
                if ($d) {
                    $cfg[$k] = $d->format('Y-m-d H:i:s');
                } else {
                    unset($cfg[$k]);
                }
            }
            $fid = DB::value('SELECT id FROM features WHERE `key` = ?', [$key]);
            if ($fid) {
                DB::query('UPDATE site_features SET config = ? WHERE site_id = ? AND feature_id = ?', [$cfg ? jencode($cfg) : null, $site['id'], $fid]);
            }
        }
    }

    public static function saveSections(array $site, array $order, array $visible): void
    {
        $ids = [];
        foreach (DB::all('SELECT id, `key` FROM features') as $f) {
            $ids[$f['key']] = (int)$f['id'];
        }
        DB::transaction(function () use ($site, $order, $visible, $ids) {
            foreach (array_values($order) as $i => $key) {
                if (!isset($ids[$key])) {
                    continue;
                }
                DB::query(
                    'INSERT INTO site_features (site_id, feature_id, is_visible, sort_order) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE is_visible = VALUES(is_visible), sort_order = VALUES(sort_order)',
                    [$site['id'], $ids[$key], in_array($key, $visible, true) ? 1 : 0, $i + 1]
                );
            }
        });
        self::touch($site);
    }

    /** Wizard (§4.2). @return array{0:?int,1:array<string,string>} [site id, errors] */
    public static function create(array $user, array $in): array
    {
        $errors = [];
        $name = str_in($in, 'name', 120);
        $slug = strtolower(str_in($in, 'slug', 40));
        if (mb_strlen($name) < 2) {
            $errors['name'] = 'Please enter your business name.';
        }
        if ($err = Slug::check($slug)) {
            $errors['slug'] = $err;
        }
        $cat = DB::one('SELECT * FROM categories WHERE id = ? AND is_active = 1', [(int)($in['category_id'] ?? 0)]);
        $tpl = DB::one('SELECT * FROM templates WHERE id = ? AND is_active = 1', [(int)($in['template_id'] ?? 0)]);
        $theme = DB::one('SELECT * FROM themes WHERE id = ? AND is_active = 1', [(int)($in['theme_id'] ?? 0)]);
        if (!$cat) { $errors['category_id'] = 'Please choose a category.'; }
        if (!$tpl) { $errors['template_id'] = 'Please choose a template.'; }
        if (!$theme) { $errors['theme_id'] = 'Please choose a colour theme.'; }

        $plan = Entitlements::planFor((int)$user['id']);
        $premiumDesign = !empty($plan['limits']['premium_design']);
        if ($tpl && $tpl['tier'] !== 'free' && !$premiumDesign) { $errors['template_id'] = 'That template requires Premium.'; }
        if ($theme && $theme['tier'] !== 'free' && !$premiumDesign) { $errors['theme_id'] = 'That theme requires Premium.'; }

        $maxSites = (int)($plan['limits']['sites'] ?? 1);
        $count = (int)DB::value('SELECT COUNT(*) FROM sites WHERE user_id = ? AND deleted_at IS NULL', [$user['id']]);
        if (!Entitlements::withinLimit($count, $maxSites)) {
            $errors['_'] = "Your plan allows $maxSites site(s). Contact us to add more.";
        }
        if ($errors) {
            return [null, $errors];
        }

        $starter = jdecode($cat['starter']);
        $tz = str_in($in, 'timezone', 64);
        if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            $tz = 'UTC';
        }
        $id = DB::transaction(function () use ($user, $in, $name, $slug, $cat, $tpl, $theme, $starter, $tz) {
            $id = DB::insert('sites', [
                'user_id' => $user['id'], 'category_id' => $cat['id'], 'template_id' => $tpl['id'], 'theme_id' => $theme['id'],
                'name' => $name, 'slug' => $slug,
                'tagline' => str_in($in, 'tagline', 160) ?: ($starter['tagline'] ?? ''),
                'description' => str_in($in, 'description', 5000) ?: ($starter['description'] ?? ''),
                'timezone' => $tz,
                'status' => 'draft',
                'social' => jencode([]),
                'seo' => jencode([]),
                'settings' => jencode(['fab' => ['call' => true, 'whatsapp' => true, 'directions' => true]]),
            ]);
            $site = DB::one('SELECT * FROM sites WHERE id = ?', [$id]);
            $chosen = array_map('strval', (array)($in['features'] ?? jdecode($cat['default_features'])));
            $order = jdecode($cat['default_order']);
            foreach (FeatureRegistry::all() as $k => $d) {
                if (($d['kind'] ?? 'section') === 'section' && empty($d['is_core']) && !in_array($k, $order, true)) {
                    $order[] = $k;
                }
            }
            $visible = array_values(array_filter($chosen, fn($k) => Entitlements::can($site, $k)));
            self::saveSections($site, $order, $visible);

            $phone = str_in($in, 'phone', 40);
            $address = str_in($in, 'address', 500);
            $email = str_in($in, 'email', 190);
            if ($phone || $address || $email) {
                DB::insert('locations', ['site_id' => $id, 'label' => 'Main', 'address' => $address, 'phone' => $phone,
                    'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '', 'whatsapp' => $phone, 'sort_order' => 1]);
            }
            foreach (range(1, 7) as $d) {
                DB::insert('opening_hours', ['site_id' => $id, 'weekday' => $d, 'opens' => '09:00', 'closes' => '18:00', 'is_closed' => $d === 7 ? 1 : 0]);
            }
            // Category-pack starter content: hidden examples the owner edits or deletes (never shown publicly).
            foreach (CategoryPack::for($cat['key'])['starter'] ?? [] as $i => $st) {
                DB::insert('catalog_items', ['site_id' => $id, 'title' => $st['title'], 'description' => $st['description'] ?? '',
                    'price' => $st['price'] ?? null, 'tags' => jencode($st['tags'] ?? []), 'attrs' => !empty($st['attrs']) ? jencode($st['attrs']) : null,
                    'is_active' => 0, 'sort_order' => $i + 1]);
            }
            return $id;
        });
        Audit::log('owner', (int)$user['id'], 'site.create', 'site', $id, ['slug' => $slug]);
        return [$id, []];
    }

    /** FR-B2: old slug kept as 301 for 90 days; free plan may change once per N days. */
    public static function changeSlug(array $site, string $newSlug): ?string
    {
        if ($newSlug === $site['slug']) {
            return null;
        }
        if ($err = Slug::check($newSlug, (int)$site['id'])) {
            return $err;
        }
        $days = (int)Entitlements::planLimit((int)$site['user_id'], 'slug_change_days', 30);
        if ($days > 0 && $site['slug_changed_at'] && strtotime($site['slug_changed_at'] . ' UTC') > time() - $days * 86400) {
            return "Your plan allows changing the link once every $days days.";
        }
        DB::transaction(function () use ($site, $newSlug) {
            DB::delete('slug_history', ['old_slug' => $newSlug]);
            DB::query(
                'INSERT INTO slug_history (site_id, old_slug, expires_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL 90 DAY)
                 ON DUPLICATE KEY UPDATE site_id = VALUES(site_id), expires_at = VALUES(expires_at)',
                [$site['id'], $site['slug']]
            );
            DB::update('sites', ['slug' => $newSlug, 'slug_changed_at' => now_sql()], ['id' => $site['id']]);
        });
        PageCache::forgetSlug($site['slug']);
        return null;
    }

    /** Per-site, per-feature configuration (site_features.config). */
    public static function featureConfig(array $site, string $key): array
    {
        $raw = DB::value(
            'SELECT sf.config FROM site_features sf JOIN features f ON f.id = sf.feature_id WHERE sf.site_id = ? AND f.`key` = ?',
            [$site['id'], $key]
        );
        return (array)jdecode($raw, []);
    }

    public static function saveFeatureConfig(array $site, string $key, array $config): void
    {
        $fid = DB::value('SELECT id FROM features WHERE `key` = ?', [$key]);
        if (!$fid) {
            return;
        }
        DB::query(
            'INSERT INTO site_features (site_id, feature_id, is_visible, sort_order, config) VALUES (?, ?, 0, 999, ?)
             ON DUPLICATE KEY UPDATE config = VALUES(config)',
            [$site['id'], $fid, jencode($config)]
        );
        self::touch($site);
    }

    /** Any CMS save: bump updated_at and drop the cached page. */
    public static function touch(array $site): void
    {
        DB::query('UPDATE sites SET updated_at = UTC_TIMESTAMP() WHERE id = ?', [$site['id']]);
        PageCache::forgetSite((int)$site['id']);
        if (!empty($site['user_id'])) {
            SiteSnapshot::auto(DB::one('SELECT * FROM sites WHERE id = ?', [$site['id']]) ?? $site);
        }
    }

    public static function previewUrl(array $site, int $ttl = 3600): string
    {
        $exp = time() + $ttl;
        return '/preview/' . $site['id'] . '?exp=' . $exp . '&sig=' . sign($site['id'] . '|' . $exp);
    }

    public static function publicUrl(array $site): string
    {
        return app_url($site['slug']);
    }
}
