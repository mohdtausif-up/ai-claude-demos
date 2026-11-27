<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Services\Auth;
use App\Services\CatForms;
use App\Services\CatModules;
use App\Services\Domains;
use App\Services\Entitlements;
use App\Services\Media;
use App\Services\PageCache;
use App\Services\Sites;
use App\Services\SiteRenderer;
use InvalidArgumentException;

/** Phase 6 / WS4 — category modules B: owner config, public forms and case-study sub-pages. */
final class Phase6CatBController
{
    /** Owner: POST /api/sites/{id}/cat-config/{feature} */
    public function saveConfig(string $id, string $feature): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $site = Sites::forOwner($id, $user, 'edit');
        if (!in_array($feature, CatModules::CONFIG_FEATURES, true)) {
            json_response(['error' => 'This section has no settings.'], 404);
        }
        $st = Entitlements::status($site, $feature);
        if ($st !== 'on') {
            json_response(['error' => $st === 'locked'
                ? 'This feature is part of a higher plan. Contact us to unlock it.'
                : 'This feature has been disabled for your account.', 'locked' => true], 403);
        }
        try {
            $cfg = CatModules::cleanConfig($feature, input());
        } catch (InvalidArgumentException $e) {
            json_response(['error' => $e->getMessage()], 422);
        }
        Sites::saveFeatureConfig($site, $feature, $cfg);
        Sites::touch($site);
        json_response(['ok' => true, 'message' => 'Saved']);
    }

    /** Visitor: POST /api/public/{slug}/cat/{kind} — rate limited, captcha + honeypot protected. */
    public function submit(string $slug, string $kind): void
    {
        $site = DB::one("SELECT * FROM sites WHERE slug = ? AND status = 'published' AND deleted_at IS NULL", [strtolower($slug)])
            ?? json_response(['error' => 'Not found'], 404);
        // Same-origin check (platform host or one of this site's active custom domains), as for other visitor endpoints.
        $origin = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
        if ($origin !== '') {
            $oh = strtolower((string)parse_url($origin, PHP_URL_HOST));
            if ($oh !== strtolower((string)parse_url(app_url(), PHP_URL_HOST))
                && !DB::value("SELECT 1 FROM domains WHERE hostname = ? AND site_id = ? AND status = 'active'", [$oh, $site['id']])) {
                json_response(['error' => 'Cross-site request rejected.'], 403);
            }
        }
        if (!isset(CatModules::FORM_KINDS[$kind])) {
            json_response(['error' => 'Not found'], 404);
        }
        $res = CatForms::submit($site, $kind, input());
        $body = ['ok' => $res['ok'], 'message' => $res['message']];
        if (!empty($res['captcha'])) {
            $body['captcha'] = true;
        }
        json_response($body, $res['status']);
    }

    /** Public case study: GET /{slug}/case/{id} */
    public function caseStudy(string $slug, string $id): void
    {
        $site = DB::one(
            'SELECT s.* FROM sites s JOIN users u ON u.id = s.user_id WHERE s.slug = ? AND s.deleted_at IS NULL AND u.deleted_at IS NULL',
            [strtolower($slug)]
        );
        $this->renderCase($site, (int)$id);
    }

    /** Public case study on a custom domain: GET /case/{id} (host decides the site). */
    public function caseStudyDomain(string $id): void
    {
        $host = strtolower((string)preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
        $site = $host !== '' ? Domains::siteForHost($host) : null;
        $this->renderCase($site, (int)$id);
    }

    private function renderCase(?array $site, int $id): void
    {
        if (!$site || $id <= 0) {
            not_found('This case study does not exist.');
        }
        $ownerActive = DB::value('SELECT status FROM users WHERE id = ?', [$site['user_id']]) === 'active';
        if ($site['status'] !== 'published' || !$ownerActive || Entitlements::status($site, 'case_study') !== 'on') {
            not_found('This case study does not exist.');
        }
        $case = DB::one('SELECT * FROM case_studies WHERE id = ? AND site_id = ? AND is_active = 1', [$id, $site['id']])
            ?? not_found('This case study does not exist.');

        $variant = 'case-' . (int)$case['id'];
        if ($cached = PageCache::get($site['slug'], $variant)) {
            $this->send($cached['html'], $cached['mtime']);
            return;
        }

        $photos = DB::all('SELECT * FROM case_photos WHERE case_id = ? AND site_id = ? AND is_active = 1 ORDER BY sort_order, id', [$case['id'], $site['id']]);
        $ids = array_map(fn($p) => (int)$p['media_id'], $photos);
        if (!empty($case['cover_media_id'])) {
            $ids[] = (int)$case['cover_media_id'];
        }
        $paths = Media::pathsFor(array_values(array_unique($ids)));
        foreach ($photos as &$p) {
            $p['url'] = media_url($paths[(int)$p['media_id']] ?? null);
        }
        unset($p);
        $cover = !empty($case['cover_media_id']) ? media_url($paths[(int)$case['cover_media_id']] ?? null) : '';

        $domain = Domains::primaryFor($site);
        $body = partial('site/case_study', [
            'case' => $case, 'photos' => array_values(array_filter($photos, fn($p) => $p['url'] !== '')),
            'cover' => $cover, 'site' => $site, 'back' => $domain !== null ? '/' : '/' . $site['slug'],
        ]);
        $summary = trim(strip_tags((string)($case['result'] ?: ($case['challenge'] ?: $site['tagline']))));
        $html = SiteRenderer::render($site, false, null, [
            'title' => $case['title'] . ' – ' . $site['name'],
            'desc' => mb_substr($summary, 0, 160),
            'html' => $body,
            'label' => (string)$case['title'],
            'path' => 'case/' . (int)$case['id'], // appended to the site's base URL (canonical / og:url)
            'image' => $cover !== '' ? app_url($cover) : '',
        ]);
        PageCache::put($site['slug'], $html, $variant);
        $this->send($html, time());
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
