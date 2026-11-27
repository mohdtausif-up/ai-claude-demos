<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Multi-language pages (C32): per-field translations overlaid at render time.
 * Translatable content is listed in FIELDS; anything untranslated falls back to the original text.
 */
final class Translator
{
    public const LANGUAGES = [
        'en' => 'English', 'hi' => 'हिन्दी', 'bn' => 'বাংলা', 'ta' => 'தமிழ்', 'te' => 'తెలుగు', 'mr' => 'मराठी', 'gu' => 'ગુજરાતી',
        'kn' => 'ಕನ್ನಡ', 'ml' => 'മലയാളം', 'pa' => 'ਪੰਜਾਬੀ', 'ur' => 'اردو', 'ar' => 'العربية', 'es' => 'Español', 'fr' => 'Français',
        'de' => 'Deutsch', 'pt' => 'Português', 'it' => 'Italiano', 'zh' => '中文', 'ja' => '日本語',
    ];
    public const RTL = ['ar', 'ur'];

    /** entity => [table, fields, label field] — entity 'site' id 0 = the site row; 'label' = section titles. */
    public const FIELDS = [
        'site' => [null, ['name', 'tagline', 'description'], null],
        'label' => [null, [], null],
        'catalog_categories' => ['catalog_categories', ['name'], 'name'],
        'catalog_items' => ['catalog_items', ['title', 'description'], 'title'],
        'faqs' => ['faqs', ['question', 'answer'], 'question'],
        'offers' => ['offers', ['title', 'description'], 'title'],
        'events' => ['events', ['title', 'description', 'venue'], 'title'],
        'announcements' => ['announcements', ['message', 'link_label'], 'message'],
        'team_members' => ['team_members', ['role', 'bio'], 'name'],
        'pricing_plans' => ['pricing_plans', ['name', 'period', 'features'], 'name'],
        'posts' => ['posts', ['title', 'body'], 'title'],
    ];

    private static ?string $lang = null;
    private static array $map = [];

    public static function activate(array $site, ?string $lang): void
    {
        self::$lang = null;
        self::$map = [];
        if (!$lang || !in_array($lang, self::siteLanguages($site), true) || !Entitlements::can($site, 'multilang')) {
            return;
        }
        self::$lang = $lang;
        foreach (DB::all('SELECT entity, entity_id, field, value FROM translations WHERE site_id = ? AND lang = ?', [$site['id'], $lang]) as $r) {
            self::$map[$r['entity'] . ':' . $r['entity_id'] . ':' . $r['field']] = $r['value'];
        }
    }

    public static function lang(): ?string
    {
        return self::$lang;
    }

    /** Translate one field, falling back to the original. */
    public static function tr(string $entity, int|string $id, string $field, ?string $original): ?string
    {
        if (self::$lang === null) {
            return $original;
        }
        $v = self::$map[$entity . ':' . $id . ':' . $field] ?? '';
        return $v !== '' ? $v : $original;
    }

    /** Translate a list of rows in place for the given entity. */
    public static function rows(string $entity, array $rows): array
    {
        if (self::$lang === null) {
            return $rows;
        }
        foreach ($rows as &$r) {
            foreach (self::FIELDS[$entity][1] ?? [] as $f) {
                if (array_key_exists($f, $r)) {
                    $r[$f] = self::tr($entity, (int)$r['id'], $f, $r[$f]);
                }
            }
        }
        return $rows;
    }

    /** Extra languages enabled on the site (default language excluded), capped by plan limit. */
    public static function siteLanguages(array $site): array
    {
        $langs = (array)(jdecode($site['settings'] ?? null)['languages'] ?? []);
        $langs = array_values(array_filter($langs, fn($l) => isset(self::LANGUAGES[$l]) && $l !== self::defaultLang($site)));
        $limit = (int)Entitlements::limit($site, 'multilang', 'languages', 0);
        return $limit === -1 ? $langs : array_slice($langs, 0, max(0, $limit));
    }

    public static function defaultLang(array $site): string
    {
        $d = (string)(jdecode($site['settings'] ?? null)['default_lang'] ?? 'en');
        return isset(self::LANGUAGES[$d]) ? $d : 'en';
    }

    /** Public-page UI chrome strings. */
    public static function ui(string $key, ?string $lang = null): string
    {
        static $packs = null;
        $packs ??= require APP_PATH . '/Lang/public.php';
        $lang ??= self::$lang ?? 'en';
        return $packs[$lang][$key] ?? $packs['en'][$key] ?? $key;
    }
}
