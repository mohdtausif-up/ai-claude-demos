<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Server-side render of the single public page (FR-P1..P5, §17.4). */
final class SiteRenderer
{
    /**
     * $override (Phase 6 WS4, case-study sub-pages): when given, the page body is $override['html'] instead of the
     * section list, and title / desc / image / path (appended to the base URL) are replaced.
     */
    public static function render(array $site, bool $preview = false, ?string $lang = null, ?array $override = null): string
    {
        Translator::activate($site, $lang);
        // Translated core text (C32) — the original stays available as fallback.
        $origSlug = $site['slug'];
        foreach (['name', 'tagline', 'description'] as $f) {
            $site[$f] = Translator::tr('site', 0, $f, $site[$f]);
        }
        $site['slug'] = $origSlug;
        $c = Sites::context($site);
        $ent = Entitlements::forSite($site);
        $now = Sites::localNow($site);
        $likesOn = ($ent['likes']['status'] ?? '') === 'on';

        $likeCache = [];
        $likeCounts = function (string $type) use ($site, &$likeCache): array {
            if (!isset($likeCache[$type])) {
                $likeCache[$type] = [];
                foreach (DB::all('SELECT target_id, COUNT(*) c FROM reactions WHERE site_id = ? AND target_type = ? GROUP BY target_id', [$site['id'], $type]) as $r) {
                    $likeCache[$type][(int)$r['target_id']] = (int)$r['c'];
                }
            }
            return $likeCache[$type];
        };

        $primary = DB::one('SELECT * FROM locations WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 1', [$site['id']]);
        $wa = $primary ? preg_replace('/\D+/', '', (string)$primary['whatsapp']) : '';
        $waOrder = ($ent['whatsapp_order']['status'] ?? '') === 'on' ? $wa : '';
        $fctx = ['now' => $now, 'likes' => $likesOn, 'likeCounts' => $likeCounts, 'whatsapp' => $waOrder,
            'waTemplate' => (string)($c['settings']['whatsapp_template'] ?? ''),
            'preview' => $preview, 'category' => $c['category'], 'pack' => CategoryPack::for((string)$c['category']['key'])];
        $scheduler = ($ent['scheduler']['status'] ?? '') === 'on';
        $nowLocal = $now->format('Y-m-d H:i:s');

        $rendered = [];
        $hoursStatus = null;
        $reviewAgg = null;
        $extraLd = [];
        $top = [];
        // Capabilities rendered above the header (e.g. announcement banner / popup).
        foreach (FeatureRegistry::all() as $key => $def) {
            if (($def['placement'] ?? '') !== 'top' || ($ent[$key]['status'] ?? '') !== 'on' || !FeatureRegistry::hasFile($key, 'data.php')) {
                continue;
            }
            $loader = require FeatureRegistry::path($key, 'data.php');
            if ($data = $loader($site, $ent[$key], $fctx)) {
                $top[] = self::partialFile(FeatureRegistry::path($key, 'render.php'), ['data' => $data, 'site' => $site, 'ctx' => $fctx]);
            }
        }
        foreach ($override !== null ? [] : Sites::sections($site, $c['category']) as $sec) {
            $key = $sec['key'];
            if (!$sec['visible'] || $sec['ent']['status'] !== 'on' || !FeatureRegistry::hasFile($key, 'data.php')) {
                continue;
            }
            if ($scheduler && !Sites::inSchedule($sec['schedule'], $nowLocal)) {
                continue; // G10: outside its scheduled window (ignored when not entitled)
            }
            $loader = require FeatureRegistry::path($key, 'data.php');
            $data = $loader($site, $sec['ent'], $fctx);
            if (empty($data)) {
                continue; // §8.5: enabled but empty sections are not rendered
            }
            if ($key === 'hours') {
                $hoursStatus = $data['status'];
            }
            if ($key === 'reviews' && $data['count']) {
                $reviewAgg = ['count' => $data['count'], 'avg' => $data['avg']];
            }
            if (isset($data['_jsonld'])) {
                $extraLd[] = str_replace('</', '<\/', jencode($data['_jsonld']));
            }
            $label = (string)Translator::tr('label', 0, $key, $sec['label']);
            $html = partial('site/section', [
                'key' => $key, 'label' => $label,
                'body' => self::partialFile(FeatureRegistry::path($key, 'render.php'), ['data' => $data, 'site' => $site, 'label' => $label, 'ctx' => $fctx]),
            ]);
            $rendered[] = ['key' => $key, 'label' => $label, 'html' => $html];
        }

        $seo = $c['seo'];
        $seoTools = ($ent['seo_tools']['status'] ?? '') === 'on';
        $logo = Media::url($site['logo_media_id'] ? (int)$site['logo_media_id'] : null);
        $cover = Media::url($site['cover_media_id'] ? (int)$site['cover_media_id'] : null);
        $title = ($seoTools && !empty($seo['title'])) ? $seo['title'] : trim($site['name'] . ($site['tagline'] ? ' – ' . $site['tagline'] : ''));
        $desc = ($seoTools && !empty($seo['description'])) ? $seo['description'] : mb_substr(trim(strip_tags((string)($site['description'] ?: $site['tagline']))), 0, 160);
        $ogImage = ($seoTools && !empty($seo['og_media_id'])) ? Media::url((int)$seo['og_media_id']) : ($cover ?: $logo);
        $domain = Domains::primaryFor($site);
        $url = $domain ? 'https://' . $domain . '/' : Sites::publicUrl($site);
        if ($override !== null) {
            $rendered = [['key' => 'case_study', 'label' => (string)($override['label'] ?? ''), 'html' => (string)$override['html']]];
            $title = (string)($override['title'] ?? $title);
            $desc = (string)($override['desc'] ?? $desc);
            if (!empty($override['image'])) {
                $ogImage = (string)$override['image'];
            }
            if (!empty($override['path'])) {
                $url = rtrim($url, '/') . '/' . ltrim((string)$override['path'], '/');
            }
        }
        $languages = Translator::siteLanguages($site);
        $activeLang = Translator::lang() ?? Translator::defaultLang($site);

        $settings = $c['settings'];
        $fab = $settings['fab'] ?? ['call' => true, 'whatsapp' => true, 'directions' => true];
        $fabLinks = [];
        if ($primary) {
            $tel = preg_replace('/[^\d+]/', '', (string)$primary['phone']);
            $q = ($primary['lat'] !== null && $primary['lng'] !== null) ? $primary['lat'] . ',' . $primary['lng'] : $primary['address'];
            if (!empty($fab['call']) && $tel) { $fabLinks[] = ['call', 'tel:' . $tel, 'Call', 'phone']; }
            if (!empty($fab['whatsapp']) && $wa) { $fabLinks[] = ['whatsapp', 'https://wa.me/' . $wa, 'WhatsApp', 'chat']; }
            if (!empty($fab['directions']) && $q) { $fabLinks[] = ['directions', 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode((string)$q), 'Directions', 'nav']; }
        }

        foreach ($fabLinks as &$fl) {
            $fl[2] = Translator::ui($fl[0]); // Call / WhatsApp / Directions in the page language
        }
        unset($fl);

        return view('site/page', [
            'site' => $site, 'c' => $c, 'sections' => $rendered, 'preview' => $preview,
            'lang' => $activeLang, 'defaultLang' => Translator::defaultLang($site), 'languages' => $languages,
            'rtl' => in_array($activeLang, Translator::RTL, true), 'baseUrl' => $url,
            'pwa' => ($ent['pwa']['status'] ?? '') === 'on' && !$preview,
            'followOn' => ($ent['followers']['status'] ?? '') === 'on',
            'saveOn' => \App\Controllers\VisitorAuthController::available() !== '',
            'onDomain' => $domain !== null,
            'title' => $title, 'desc' => $desc, 'ogImage' => $ogImage ? app_url($ogImage) : '', 'url' => $url,
            'logo' => $logo, 'cover' => $cover, 'coverSrcset' => $site['cover_media_id'] ? (Media::srcsets([(int)$site['cover_media_id']])[(int)$site['cover_media_id']] ?? '') : '', 'hoursStatus' => $hoursStatus,
            'social' => ($ent['social']['status'] ?? '') === 'on' ? array_filter((array)$c['social']) : [],
            'likesOn' => $likesOn, 'pageLikes' => $likesOn ? ($likeCounts('page')[0] ?? 0) : 0,
            'branding' => ($ent['remove_branding']['status'] ?? '') !== 'on',
            'fab' => $fabLinks,
            'jsonLd' => self::jsonLd($site, $c, $url, $desc, $ogImage, $logo, $primary, $reviewAgg),
            'extraLd' => $extraLd, 'top' => $top,
            'liveStatus' => self::liveStatus($site, $ent),
            'tags' => ($ent['tracking_tags']['status'] ?? '') === 'on' && !$preview ? array_filter((array)($c['settings']['tags'] ?? [])) : [],
            'buttons' => $c['buttons'], 'isDark' => !empty($c['theme']['dark']),
            'visitorLogin' => \App\Controllers\VisitorAuthController::available(),
            'templateKey' => $c['template']['key'] ?? 'classic',
            'hero' => $c['template']['config']['hero'] ?? 'center',
        ], null);
    }

    /** C31: one-tap status badge with auto-expiry (evaluated at render time; page cache TTL is 60 s). */
    public static function liveStatus(array $site, array $ent): ?array
    {
        if (($ent['live_status']['status'] ?? '') !== 'on') {
            return null;
        }
        $cfg = Sites::featureConfig($site, 'live_status');
        if (empty($cfg['on']) || empty($cfg['text']) || (!empty($cfg['until']) && $cfg['until'] <= now_sql())) {
            return null;
        }
        return ['text' => $cfg['text'], 'style' => in_array($cfg['style'] ?? '', ['live', 'good', 'info'], true) ? $cfg['style'] : 'live'];
    }

    private static function partialFile(string $file, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        require $file;
        return (string)ob_get_clean();
    }

    private static function jsonLd(array $site, array $c, string $url, string $desc, string $img, string $logo, ?array $loc, ?array $agg): string
    {
        $ld = [
            '@context' => 'https://schema.org',
            '@type' => $c['category']['schema_org_type'] ?: 'LocalBusiness',
            'name' => $site['name'],
            'url' => $url,
            'description' => $desc,
        ];
        if ($img) { $ld['image'] = app_url($img); }
        if ($logo) { $ld['logo'] = app_url($logo); }
        if ($loc) {
            if ($loc['phone']) { $ld['telephone'] = $loc['phone']; }
            if ($loc['email']) { $ld['email'] = $loc['email']; }
            if ($loc['address']) { $ld['address'] = ['@type' => 'PostalAddress', 'streetAddress' => $loc['address']]; }
            if ($loc['lat'] !== null && $loc['lng'] !== null) {
                $ld['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float)$loc['lat'], 'longitude' => (float)$loc['lng']];
            }
        }
        $days = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $spec = [];
        foreach (DB::all('SELECT * FROM opening_hours WHERE site_id = ? AND is_closed = 0 ORDER BY weekday', [$site['id']]) as $h) {
            if ($h['opens'] && $h['closes']) {
                $spec[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $days[(int)$h['weekday']],
                    'opens' => substr($h['opens'], 0, 5), 'closes' => substr($h['closes'], 0, 5)];
            }
        }
        if ($spec) { $ld['openingHoursSpecification'] = $spec; }
        if ($agg) {
            $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => $agg['avg'], 'reviewCount' => $agg['count']];
        }
        $sameAs = array_values(array_filter((array)$c['social'], fn($v) => is_string($v) && str_starts_with($v, 'http')));
        if ($sameAs) { $ld['sameAs'] = $sameAs; }
        // Escape "</" so the JSON can never close the <script> element.
        return str_replace('</', '<\/', jencode($ld));
    }
}
