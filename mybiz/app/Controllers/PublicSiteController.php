<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Services\Auth;
use App\Services\PageCache;
use App\Services\SiteRenderer;

final class PublicSiteController
{
    public function show(string $slug): void
    {
        $slug = strtolower($slug);
        if (!preg_match('/^[a-z0-9-]{3,40}$/', $slug)) {
            not_found();
        }
        if (jdecode(DB::value("SELECT value FROM settings WHERE `key` = 'maintenance'"), false) === true) {
            http_response_code(503);
            render('errors/maintenance', [], 'layouts/plain');
        }

        $lang = $this->lang();
        $exp = \App\Services\Experiments::select($slug);
        $variant = \App\Services\Experiments::cacheVariant($lang, $exp);
        if ($cached = PageCache::get($slug, $variant)) {
            $this->send($cached['html'], $cached['mtime']);
            return;
        }

        $site = DB::one(
            "SELECT s.* FROM sites s JOIN users u ON u.id = s.user_id
              WHERE s.slug = ? AND s.deleted_at IS NULL AND u.deleted_at IS NULL", [$slug]
        );
        if (!$site) {
            $hist = DB::one(
                'SELECT s.slug FROM slug_history h JOIN sites s ON s.id = h.site_id WHERE h.old_slug = ? AND h.expires_at > UTC_TIMESTAMP()',
                [$slug]
            );
            if ($hist) {
                $qs = $_SERVER['QUERY_STRING'] ?? '';
                redirect('/' . $hist['slug'] . ($qs ? '?' . $qs : ''), 301);
            }
            not_found('This page does not exist.');
        }
        // M12: a site with an active custom domain lives there; the platform URL redirects (SEO: one canonical URL).
        if ($domain = \App\Services\Domains::primaryFor($site)) {
            $qs = $_SERVER['QUERY_STRING'] ?? '';
            redirect((is_https() || !is_local() ? 'https://' : 'http://') . $domain . '/' . ($qs ? '?' . $qs : ''), 301);
        }
        $this->serve($site, $slug, $lang, $exp);
    }

    /** Entry point for custom domains (index.php host routing). */
    public function showSite(array $site): void
    {
        $lang = $this->lang();
        $key = $site['slug'] . '@' . strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        $exp = \App\Services\Experiments::select($site['slug']);
        $variant = \App\Services\Experiments::cacheVariant($lang, $exp);
        if ($cached = PageCache::get($key, $variant)) {
            $this->send($cached['html'], $cached['mtime']);
            return;
        }
        $this->serve($site, $key, $lang, $exp);
    }

    private function serve(array $site, string $cacheKey, string $lang, ?string $exp = null): void
    {
        $ownerActive = DB::value("SELECT status FROM users WHERE id = ?", [$site['user_id']]) === 'active';
        if ($site['status'] !== 'published' || !$ownerActive) {
            http_response_code(404);
            render('errors/offline', ['site' => $site], 'layouts/plain'); // FR-P6
        }
        $site = \App\Services\Experiments::apply($site, $exp);
        $html = SiteRenderer::render($site, false, $lang !== '' ? $lang : null);
        PageCache::put($cacheKey, $html, \App\Services\Experiments::cacheVariant($lang, $exp));
        $this->send($html, time());
    }

    private function lang(): string
    {
        $l = strtolower((string)($_GET['lang'] ?? ''));
        return isset(\App\Services\Translator::LANGUAGES[$l]) ? $l : '';
    }

    // ---------------------------------------------------------------- V05 PWA

    private function publishedBySlug(string $slug): array
    {
        $s = DB::one("SELECT * FROM sites WHERE slug = ? AND status = 'published' AND deleted_at IS NULL", [strtolower($slug)]);
        if (!$s || !\App\Services\Entitlements::can($s, 'pwa')) {
            not_found();
        }
        return $s;
    }

    public function manifest(string $slug): void
    {
        $site = $this->publishedBySlug($slug);
        $onDomain = strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) !== \App\Services\Domains::platformHost()
            && !in_array(strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')), ['localhost', '127.0.0.1'], true);
        header('Content-Type: application/manifest+json');
        header('Cache-Control: public, max-age=3600');
        echo jencode(\App\Services\Pwa::manifest($site, $onDomain ? '/' : '/' . $site['slug']));
    }

    public function icon(string $slug, string $size): void
    {
        $site = $this->publishedBySlug($slug);
        $size = (int)$size;
        if (!in_array($size, \App\Services\Pwa::SIZES, true)) {
            not_found();
        }
        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=86400');
        echo \App\Services\Pwa::icon($site, $size);
    }

    /**
     * C34 safe embed block: owner-supplied HTML served on its own document with a sandbox CSP.
     * The parent iframe also uses sandbox without allow-same-origin, so the embed runs in an opaque origin:
     * no access to BizPage cookies, storage or the parent page.
     */
    public function embed(string $id): void
    {
        $e = DB::one("SELECT e.*, s.id AS sid FROM embeds e JOIN sites s ON s.id = e.site_id WHERE e.id = ? AND e.is_active = 1 AND s.deleted_at IS NULL", [(int)$id]);
        $site = $e ? DB::one('SELECT * FROM sites WHERE id = ?', [$e['sid']]) : null;
        $preview = isset($_GET['sig'], $_GET['exp']) && (int)$_GET['exp'] > time() && hash_equals(sign('embed|' . $id . '|' . (int)$_GET['exp']), (string)$_GET['sig']);
        if (!$e || !$site || (!$preview && $site['status'] !== 'published') || !\App\Services\Entitlements::can($site, 'embed_block')) {
            not_found();
        }
        header('Content-Security-Policy: sandbox allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox; default-src * data: blob: \'unsafe-inline\' \'unsafe-eval\'; frame-ancestors \'self\' *');
        header_remove('X-Frame-Options'); // framed by the site's own page (platform host or custom domain)
        header('Referrer-Policy: no-referrer');
        header('Content-Type: text/html; charset=utf-8');
        echo "<!doctype html><html><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">"
            . "<style>html,body{margin:0;padding:0;font-family:system-ui,sans-serif}</style></head><body>" . $e['html'] . '</body></html>';
    }

    /** Draft preview: signed URL (FR-B4) or the owner's own session. */
    public function preview(string $id): void
    {
        $site = DB::one('SELECT * FROM sites WHERE id = ? AND deleted_at IS NULL', [(int)$id]);
        if (!$site) {
            not_found();
        }
        $exp = (int)($_GET['exp'] ?? 0);
        $sig = (string)($_GET['sig'] ?? '');
        $signed = $exp > time() && hash_equals(sign($site['id'] . '|' . $exp), $sig);
        $user = Auth::user();
        $own = $user && (int)$user['id'] === (int)$site['user_id'];
        if (!$signed && !$own && !Auth::admin()) {
            abort(403, 'This preview link has expired.');
        }
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        echo SiteRenderer::render($site, true);
    }

    /** V03: download an event as .ics */
    public function ics(string $slug, string $id): void
    {
        $site = DB::one("SELECT * FROM sites WHERE slug = ? AND status = 'published' AND deleted_at IS NULL", [strtolower($slug)]) ?? not_found();
        $ev = DB::one('SELECT * FROM events WHERE id = ? AND site_id = ? AND is_active = 1', [(int)$id, $site['id']]) ?? not_found();
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9-]+/', '-', strtolower($ev['title'])) . '.ics"');
        echo \App\Services\Ics::event($ev, $site, app_url($site['slug']) . '#events');
    }

    private function send(string $html, int $mtime): void
    {
        $etag = '"' . sha1($html) . '"';
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: public, max-age=60');
        header('ETag: ' . $etag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            return;
        }
        echo $html;
    }
}
