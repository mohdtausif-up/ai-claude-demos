<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Services\Audit;
use App\Services\Auth;
use App\Services\Collections;
use App\Services\Contrast;
use App\Services\Entitlements;
use App\Services\FeatureRegistry;
use App\Services\Media;
use App\Services\PageCache;
use App\Services\RateLimit;
use App\Services\Sites;
use App\Services\Slug;

/** Owner CMS JSON API. Every write: owner session + CSRF header + ownership check + entitlement check. */
final class ApiController
{
    private const SOCIAL_KEYS = ['facebook', 'instagram', 'x', 'youtube', 'tiktok', 'linkedin', 'website', 'google_review'];

    /**
     * Auth + CSRF + site access. Abilities (M08 staff roles): view < moderate < edit < owner.
     * Reads need `view`; writes default to `edit`. Returns the acting user and the site (with `_role`).
     */
    private function guard(string $id, ?string $need = null): array
    {
        $user = Auth::requireOwner();
        $isWrite = $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($isWrite) {
            Csrf::check();
        }
        return [$user, Sites::forOwner($id, $user, $need ?? ($isWrite ? 'edit' : 'view'))];
    }

    /** The site owner's user row — media and quotas always belong to the owner, even when staff upload. */
    private function owner(array $site): array
    {
        return DB::one('SELECT * FROM users WHERE id = ?', [$site['user_id']]);
    }

    private function requireFeature(array $site, string $key): void
    {
        $st = Entitlements::status($site, $key);
        if ($st !== 'on') {
            json_response(['error' => $st === 'locked'
                ? 'This feature is part of a higher plan. Contact us to unlock it.'
                : 'This feature has been disabled for your account.', 'locked' => true], 403);
        }
    }

    public function slugCheck(): void
    {
        Auth::requireOwner();
        $slug = strtolower(trim((string)($_GET['slug'] ?? '')));
        $siteId = isset($_GET['site']) ? (int)$_GET['site'] : null;
        $err = Slug::check($slug, $siteId);
        json_response(['ok' => $err === null, 'error' => $err, 'suggestion' => $err ? Slug::suggest($_GET['name'] ?? $slug) : null]);
    }

    public function saveGeneral(string $id): void
    {
        [$user, $site] = $this->guard($id);
        $in = input();
        // §8.9 concurrency: warn on stale save unless the user confirms.
        if (!empty($in['updated_at']) && $in['updated_at'] !== $site['updated_at'] && empty($in['force'])) {
            json_response(['conflict' => true, 'error' => 'This page was updated in another session. Save anyway and overwrite?'], 409);
        }
        // Partial update: only fields present in the request are written (never blank out omitted fields).
        $data = [];
        if (array_key_exists('name', $in)) {
            $data['name'] = str_in($in, 'name', 120);
            if (mb_strlen($data['name']) < 2) {
                json_response(['error' => 'Business name is required.'], 422);
            }
        }
        foreach (['tagline' => 160, 'description' => 5000] as $k => $max) {
            if (array_key_exists($k, $in)) {
                $data[$k] = str_in($in, $k, $max);
            }
        }
        if (array_key_exists('established_year', $in)) {
            $year = (int)$in['established_year'];
            $data['established_year'] = ($year >= 1800 && $year <= (int)date('Y')) ? $year : null;
        }
        if ($data) {
            DB::update('sites', $data, ['id' => $site['id']]);
        }
        Sites::touch($site);
        json_response(['ok' => true, 'message' => 'Saved', 'updated_at' => DB::value('SELECT updated_at FROM sites WHERE id = ?', [$site['id']])]);
    }

    public function saveDesign(string $id): void
    {
        [$user, $site] = $this->guard($id);
        $in = input();
        $premium = !empty(Entitlements::planFor((int)$site['user_id'])['limits']['premium_design']); // owner's plan, also for staff
        $data = [];
        if (isset($in['template_id'])) {
            $t = DB::one('SELECT * FROM templates WHERE id = ? AND is_active = 1', [(int)$in['template_id']]);
            if (!$t || ($t['tier'] !== 'free' && !$premium)) {
                json_response(['error' => 'That template is not available on your plan.', 'locked' => true], 403);
            }
            $data['template_id'] = $t['id'];
        }
        if (isset($in['theme_id'])) {
            $t = DB::one('SELECT * FROM themes WHERE id = ? AND is_active = 1', [(int)$in['theme_id']]);
            if (!$t || ($t['tier'] !== 'free' && !$premium)) {
                json_response(['error' => 'That theme is not available on your plan.', 'locked' => true], 403);
            }
            $data['theme_id'] = $t['id'];
        }
        foreach (['logo_media_id', 'cover_media_id'] as $k) {
            if (array_key_exists($k, $in)) {
                $mid = (int)$in[$k];
                if ($mid && !DB::value('SELECT id FROM media WHERE id = ? AND user_id = ?', [$mid, $site['user_id']])) {
                    json_response(['error' => 'Invalid image.'], 422);
                }
                $data[$k] = $mid ?: null;
            }
        }
        if (array_key_exists('custom_colors', $in)) {
            $this->requireFeature($site, 'custom_colors');
            $settings = jdecode($site['settings']);
            $colors = [];
            foreach (['--primary', '--accent'] as $k) {
                $v = (string)($in['custom_colors'][$k] ?? '');
                if ($v !== '' && preg_match('/^#[0-9a-f]{6}$/i', $v)) {
                    $colors[$k] = strtolower($v);
                }
            }
            if (isset($colors['--primary']) && !Contrast::inkFor($colors['--primary'])[1]) {
                json_response(['error' => 'That primary colour is too light or too dark for readable button text. Try a stronger shade.'], 422);
            }
            $settings['custom_colors'] = $colors ?: null;
            $data['settings'] = jencode($settings);
        }
        if (isset($in['style']) && is_array($in['style'])) {
            $this->requireFeature($site, 'style_customizer');
            $d = Sites::design();
            $settings = isset($settings) ? $settings : jdecode($site['settings']);
            $settings['style'] = [
                'font' => array_key_exists($in['style']['font'] ?? '', $d['font_pairs']) ? $in['style']['font'] : 'theme',
                'radius' => array_key_exists($in['style']['radius'] ?? '', $d['radius']) ? $in['style']['radius'] : 'theme',
                'buttons' => array_key_exists($in['style']['buttons'] ?? '', $d['buttons']) ? $in['style']['buttons'] : 'pill',
            ];
            $data['settings'] = jencode($settings);
        }
        DB::update('sites', $data, ['id' => $site['id']]);
        Sites::touch($site);
        json_response(['ok' => true, 'message' => 'Design saved']);
    }

    public function saveSections(string $id): void
    {
        [, $site] = $this->guard($id);
        $in = input();
        $order = array_values(array_filter((array)($in['order'] ?? []), 'is_string'));
        $visible = array_values(array_filter((array)($in['visible'] ?? []), fn($k) => is_string($k) && Entitlements::can($site, $k)));
        Sites::saveSections($site, $order, $visible);
        if (isset($in['schedule']) && is_array($in['schedule']) && Entitlements::can($site, 'scheduler')) {
            Sites::saveSchedules($site, array_intersect_key($in['schedule'], array_flip($order)));
            Sites::touch($site);
        }
        json_response(['ok' => true, 'message' => 'Section order saved']);
    }

    public function saveSettings(string $id): void
    {
        [$user, $site] = $this->guard($id);
        $in = input();
        $data = [];
        if (isset($in['slug'])) {
            $slug = strtolower(trim((string)$in['slug']));
            if (!Sites::can($site, 'owner') && $slug !== $site['slug']) {
                json_response(['error' => 'Only the site owner can change the page link.'], 403);
            }
            if ($err = Sites::changeSlug($site, $slug)) {
                json_response(['error' => $err, 'field' => 'slug'], 422);
            }
        }
        if (isset($in['social']) && is_array($in['social'])) {
            $social = [];
            foreach (self::SOCIAL_KEYS as $k) {
                $v = trim((string)($in['social'][$k] ?? ''));
                if ($v === '') {
                    continue;
                }
                if (!preg_match('#^https?://#i', $v)) {
                    $v = 'https://' . $v;
                }
                if (!filter_var($v, FILTER_VALIDATE_URL)) {
                    json_response(['error' => "The $k link is not a valid URL."], 422);
                }
                $social[$k] = mb_substr($v, 0, 500);
            }
            $data['social'] = jencode((object)$social);
        }
        if (isset($in['seo']) && is_array($in['seo'])) {
            $this->requireFeature($site, 'seo_tools');
            $og = (int)($in['seo']['og_media_id'] ?? 0);
            if ($og && !DB::value('SELECT id FROM media WHERE id = ? AND user_id = ?', [$og, $site['user_id']])) {
                $og = 0;
            }
            $data['seo'] = jencode(['title' => str_in($in['seo'], 'title', 70), 'description' => str_in($in['seo'], 'description', 170), 'og_media_id' => $og ?: null]);
        }
        $settings = jdecode($site['settings']);
        if (isset($in['fab']) && is_array($in['fab'])) {
            foreach (['call', 'whatsapp', 'directions'] as $k) {
                $settings['fab'][$k] = !empty($in['fab'][$k]);
            }
            $data['settings'] = jencode($settings);
        }
        if (isset($in['tags']) && is_array($in['tags'])) {
            $this->requireFeature($site, 'tracking_tags');
            $rules = ['ga4' => '/^G-[A-Z0-9]{4,15}$/', 'gtm' => '/^GTM-[A-Z0-9]{4,10}$/', 'pixel' => '/^\d{8,20}$/'];
            $tags = [];
            foreach ($rules as $k => $re) {
                $v = strtoupper(trim((string)($in['tags'][$k] ?? '')));
                if ($v === '') {
                    continue;
                }
                if (!preg_match($re, $v)) {
                    json_response(['error' => ['ga4' => 'GA4 ID looks like G-XXXXXXX.', 'gtm' => 'GTM ID looks like GTM-XXXXXX.', 'pixel' => 'Meta Pixel ID is a number.'][$k]], 422);
                }
                $tags[$k] = $v;
            }
            $settings['tags'] = $tags;
            $data['settings'] = jencode($settings);
        }
        if (isset($in['languages']) || isset($in['default_lang'])) {
            $this->requireFeature($site, 'multilang');
            $langs = array_values(array_unique(array_filter((array)($in['languages'] ?? []), fn($l) => isset(\App\Services\Translator::LANGUAGES[$l]))));
            $limit = (int)Entitlements::limit($site, 'multilang', 'languages', 0);
            if ($limit !== -1 && count($langs) > $limit) {
                json_response(['error' => "Your plan allows $limit extra language(s)."], 422);
            }
            $settings['languages'] = $langs;
            $settings['default_lang'] = isset(\App\Services\Translator::LANGUAGES[$in['default_lang'] ?? '']) ? $in['default_lang'] : 'en';
            $data['settings'] = jencode($settings);
        }
        if (isset($in['city'])) {
            $data['city'] = str_in($in, 'city', 80);
        }
        if (isset($in['directory'])) {
            $settings['directory'] = !empty($in['directory']) && $in['directory'] !== '0';
            $data['settings'] = jencode($settings);
        }
        if (array_key_exists('whatsapp_template', $in)) {
            $this->requireFeature($site, 'whatsapp_order');
            $settings['whatsapp_template'] = str_in($in, 'whatsapp_template', 300);
            $data['settings'] = jencode($settings);
        }
        if (isset($in['timezone'])) {
            $tz = (string)$in['timezone'];
            if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                json_response(['error' => 'Invalid time zone.'], 422);
            }
            $data['timezone'] = $tz;
        }
        if (isset($in['currency'])) {
            $data['currency'] = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)$in['currency']), 0, 3)) ?: 'USD';
            $data['currency_symbol'] = str_in($in, 'currency_symbol', 8) ?: '$';
            $data['symbol_position'] = ($in['symbol_position'] ?? '') === 'after' ? 'after' : 'before';
        }
        if ($data) {
            DB::update('sites', $data, ['id' => $site['id']]);
        }
        Sites::touch(Sites::find((int)$site['id']));
        $fresh = Sites::find((int)$site['id']);
        json_response(['ok' => true, 'message' => 'Settings saved', 'slug' => $fresh['slug'], 'url' => Sites::publicUrl($fresh)]);
    }

    public function saveStatus(string $id): void
    {
        [$user, $site] = $this->guard($id);
        $status = (string)(input()['status'] ?? '');
        if ($site['status'] === 'suspended') {
            json_response(['error' => 'This site is suspended by BizPage' . ($site['status_reason'] ? ': ' . $site['status_reason'] : '.') . ' Contact support.'], 403);
        }
        if (!in_array($status, ['published', 'unpublished'], true)) {
            json_response(['error' => 'Invalid status.'], 422);
        }
        $data = ['status' => $status];
        if ($status === 'published' && !$site['published_at']) {
            $data['published_at'] = now_sql();
        }
        DB::update('sites', $data, ['id' => $site['id']]);
        Sites::touch($site);
        Audit::log('owner', (int)$user['id'], 'site.' . $status, 'site', (int)$site['id']);
        if ($status === 'published') {
            \App\Services\Referrals::onPublish((int)$site['user_id']); // G12: reward the referrer once
            if (Entitlements::can($site, 'revisions')) {
                \App\Services\SiteSnapshot::save(Sites::find((int)$site['id']), 'Published', (int)$user['id']);
            }
        }
        json_response(['ok' => true, 'status' => $status, 'message' => $status === 'published' ? 'Your page is live!' : 'Your page is now offline.']);
    }

    public function uploadMedia(string $id): void
    {
        [$user, $site] = $this->guard($id);
        if (empty($_FILES['file'])) {
            json_response(['error' => 'No file received.'], 422);
        }
        $isDoc = ($_POST['kind'] ?? '') === 'file';
        [$m, $err] = $isDoc
            ? Media::uploadFile($this->owner($site), (int)$site['id'], $_FILES['file'])
            : Media::upload($this->owner($site), (int)$site['id'], $_FILES['file'], (string)($_POST['alt'] ?? ''));
        if ($err) {
            json_response(['error' => $err], 422);
        }
        json_response(['ok' => true, 'id' => (int)$m['id'], 'url' => media_url($m['path']), 'w' => (int)$m['w'], 'h' => (int)$m['h'], 'filename' => $m['filename']]);
    }

    public function deleteMedia(string $id, string $mediaId): void
    {
        [$user, $site] = $this->guard($id);
        $ok = Media::delete($this->owner($site), (int)$mediaId);
        Sites::touch($site);
        json_response(['ok' => $ok]);
    }

    public function saveHours(string $id): void
    {
        [, $site] = $this->guard($id);
        $this->requireFeature($site, 'hours');
        $in = input();
        $time = fn($v) => (is_string($v) && preg_match('/^\d{2}:\d{2}$/', $v)) ? $v : null;
        DB::transaction(function () use ($in, $site, $time) {
            foreach ((array)($in['week'] ?? []) as $row) {
                $day = (int)($row['weekday'] ?? 0);
                if ($day < 1 || $day > 7) {
                    continue;
                }
                $opens = $time($row['opens'] ?? null);
                $closes = $time($row['closes'] ?? null);
                $closed = !empty($row['is_closed']) || !$opens || !$closes;
                DB::query(
                    'INSERT INTO opening_hours (site_id, weekday, opens, closes, is_closed) VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE opens = VALUES(opens), closes = VALUES(closes), is_closed = VALUES(is_closed)',
                    [$site['id'], $day, $opens, $closes, $closed ? 1 : 0]
                );
            }
            if (Entitlements::limit($site, 'hours', 'special_days', false) && isset($in['special'])) {
                DB::query('DELETE FROM special_days WHERE site_id = ? AND day >= CURDATE() - INTERVAL 1 DAY', [$site['id']]);
                foreach (array_slice((array)$in['special'], 0, 60) as $row) {
                    $d = date_create_immutable((string)($row['day'] ?? ''));
                    if (!$d) {
                        continue;
                    }
                    DB::query(
                        'INSERT INTO special_days (site_id, day, label, opens, closes, is_closed) VALUES (?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE label = VALUES(label), opens = VALUES(opens), closes = VALUES(closes), is_closed = VALUES(is_closed)',
                        [$site['id'], $d->format('Y-m-d'), str_in($row, 'label', 100), $time($row['opens'] ?? null), $time($row['closes'] ?? null), !empty($row['is_closed']) ? 1 : 0]
                    );
                }
            }
        });
        Sites::touch($site);
        json_response(['ok' => true, 'message' => 'Hours saved']);
    }

    public function reviewAction(string $id, string $reviewId): void
    {
        [$user, $site] = $this->guard($id, 'moderate');
        $review = DB::one('SELECT * FROM reviews WHERE id = ? AND site_id = ?', [(int)$reviewId, $site['id']]);
        if (!$review) {
            json_response(['error' => 'Review not found.'], 404);
        }
        $in = input();
        $action = (string)($in['action'] ?? '');
        switch ($action) {
            case 'approve':
                if ($review['status'] === 'reported') {
                    json_response(['error' => 'This review is with the BizPage moderation team.'], 409);
                }
                DB::update('reviews', ['status' => 'approved'], ['id' => $review['id']]);
                break;
            case 'reject':
                DB::update('reviews', ['status' => 'rejected'], ['id' => $review['id']]);
                break;
            case 'report':
                DB::update('reviews', ['status' => 'reported'], ['id' => $review['id']]);
                DB::insert('reports', ['site_id' => $site['id'], 'target_type' => 'review', 'target_id' => $review['id'],
                    'reason' => 'owner_report', 'details' => str_in($in, 'details', 1000), 'reporter' => 'owner']);
                break;
            case 'feature':
            case 'unfeature':
                $this->requireFeature($site, 'testimonials');
                if ($action === 'feature') {
                    $limit = Entitlements::limit($site, 'testimonials', 'items', 0);
                    $n = (int)DB::value('SELECT COUNT(*) FROM reviews WHERE site_id = ? AND is_featured = 1', [$site['id']]);
                    if ($review['status'] !== 'approved' || !Entitlements::withinLimit($n, $limit)) {
                        json_response(['error' => $review['status'] !== 'approved' ? 'Only approved reviews can be pinned.' : "You can pin up to $limit testimonials."], 422);
                    }
                }
                DB::update('reviews', ['is_featured' => $action === 'feature' ? 1 : 0], ['id' => $review['id']]);
                break;
            case 'reply':
                if (!Entitlements::limit($site, 'reviews', 'reply', false)) {
                    json_response(['error' => 'Replying to reviews is a Premium feature.', 'locked' => true], 403);
                }
                $reply = str_in($in, 'reply', 1000);
                DB::update('reviews', ['owner_reply' => $reply ?: null, 'replied_at' => $reply ? now_sql() : null], ['id' => $review['id']]);
                break;
            default:
                json_response(['error' => 'Unknown action.'], 422);
        }
        Sites::touch($site);
        json_response(['ok' => true, 'message' => 'Review updated', 'status' => DB::value('SELECT status FROM reviews WHERE id = ?', [$review['id']])]);
    }

    // ---------------------------------------------------------------- Phase 2: fanwall, leads, feature config

    public function fanwallAction(string $id, string $postId): void
    {
        [, $site] = $this->guard($id, 'moderate');
        $post = DB::one('SELECT * FROM fanwall_posts WHERE id = ? AND site_id = ?', [(int)$postId, $site['id']]) ?? json_response(['error' => 'Post not found.'], 404);
        $action = (string)(input()['action'] ?? '');
        if ($action !== 'report' && $action !== 'reject' && $post['status'] === 'reported') {
            json_response(['error' => 'This post is with the BizPage moderation team.'], 409);
        }
        if (in_array($action, ['approve', 'pin', 'unpin'], true)) {
            $this->requireFeature($site, 'fanwall');
        }
        match ($action) {
            'approve' => DB::update('fanwall_posts', ['status' => 'approved'], ['id' => $post['id']]),
            'reject' => DB::update('fanwall_posts', ['status' => 'rejected', 'is_pinned' => 0], ['id' => $post['id']]),
            'pin' => DB::update('fanwall_posts', ['is_pinned' => 1], ['id' => $post['id']]),
            'unpin' => DB::update('fanwall_posts', ['is_pinned' => 0], ['id' => $post['id']]),
            'report' => (function () use ($post, $site) {
                DB::update('fanwall_posts', ['status' => 'reported', 'is_pinned' => 0], ['id' => $post['id']]);
                DB::insert('reports', ['site_id' => $site['id'], 'target_type' => 'fanwall_post', 'target_id' => $post['id'], 'reason' => 'owner_report', 'reporter' => 'owner']);
            })(),
            default => json_response(['error' => 'Unknown action.'], 422),
        };
        Sites::touch($site);
        json_response(['ok' => true, 'message' => 'Post updated']);
    }

    public function leadUpdate(string $id, string $leadId): void
    {
        [, $site] = $this->guard($id, 'moderate');
        $lead = DB::one('SELECT id FROM leads WHERE id = ? AND site_id = ?', [(int)$leadId, $site['id']]) ?? json_response(['error' => 'Not found.'], 404);
        $in = input();
        $data = [];
        if (isset($in['status']) && in_array($in['status'], ['new', 'contacted', 'won', 'closed'], true)) {
            $data['status'] = $in['status'];
        }
        if (array_key_exists('note', $in)) {
            $data['note'] = str_in($in, 'note', 2000);
        }
        DB::update('leads', $data, ['id' => $lead['id']]);
        json_response(['ok' => true, 'message' => 'Saved']);
    }

    public function featureConfig(string $id, string $feature): void
    {
        [, $site] = $this->guard($id);
        if (!in_array($feature, ['leads', 'social_feed', 'delivery', 'booking', 'loyalty', 'payments'], true)) {
            json_response(['error' => 'This section has no settings.'], 404);
        }
        $this->requireFeature($site, $feature);
        $in = input();
        if ($feature !== 'leads') {
            Sites::saveFeatureConfig($site, $feature, self::cleanConfig($feature, $in, Sites::featureConfig($site, $feature)));
            json_response(['ok' => true, 'message' => 'Saved']);
        }
        $cfg = Sites::featureConfig($site, 'leads');
        $cfg['intro'] = str_in($in, 'intro', 500);
        $cfg['button'] = str_in($in, 'button', 40);
        if (array_key_exists('fields_text', $in)) {
            if (!Entitlements::limit($site, 'leads', 'custom_fields', false)) {
                json_response(['error' => 'Custom fields are a Premium feature.', 'locked' => true], 403);
            }
            $cfg['fields'] = \App\Services\LeadForm::parseFields((string)$in['fields_text']);
        }
        Sites::saveFeatureConfig($site, 'leads', $cfg);
        json_response(['ok' => true, 'message' => 'Form saved', 'fields' => count($cfg['fields'] ?? [])]);
    }

    /** Whitelisted, validated settings per configurable module. */
    private static function cleanConfig(string $feature, array $in, array $cfg): array
    {
        $url = function ($v): string {
            $v = trim((string)$v);
            if ($v === '') {
                return '';
            }
            if (!preg_match('#^https?://#i', $v)) {
                $v = 'https://' . $v;
            }
            return filter_var($v, FILTER_VALIDATE_URL) ? mb_substr($v, 0, 500) : '';
        };
        switch ($feature) {
            case 'social_feed':
                $cfg['facebook'] = $url($in['facebook'] ?? '');
                $cfg['instagram'] = array_values(array_filter(array_map($url, array_slice(preg_split('/\R/', (string)($in['instagram_text'] ?? '')) ?: [], 0, 24))));
                break;
            case 'delivery':
                foreach (['areas' => 1000, 'fee' => 40, 'min_order' => 40, 'free_above' => 40, 'note' => 500] as $k => $max) {
                    $cfg[$k] = str_in($in, $k, $max);
                }
                $cfg['cutoff'] = preg_match('/^\d{2}:\d{2}$/', (string)($in['cutoff'] ?? '')) ? $in['cutoff'] : '';
                $cfg['apps'] = [];
                foreach (['zomato', 'swiggy', 'ubereats', 'doordash', 'other'] as $k) {
                    if ($u = $url($in['apps'][$k] ?? '')) {
                        $cfg['apps'][$k] = $u;
                    }
                }
                break;
            case 'loyalty':
                $cfg['stamps'] = max(2, min(20, (int)($in['stamps'] ?? 8)));
                $cfg['reward'] = str_in($in, 'reward', 100);
                $cfg['rules'] = str_in($in, 'rules', 500);
                break;
            case 'payments':
                $upi = trim((string)($in['upi_id'] ?? ''));
                $pp = trim((string)($in['paypal'] ?? ''));
                $stripe = trim((string)($in['stripe_link'] ?? ''));
                if ($upi !== '' && !\App\Services\PaymentLinks::validUpi($upi)) {
                    json_response(['error' => 'That UPI ID looks wrong (e.g. name@bank).'], 422);
                }
                if ($pp !== '' && !\App\Services\PaymentLinks::validPaypalMe($pp)) {
                    json_response(['error' => 'PayPal.me username: letters and numbers only.'], 422);
                }
                if ($stripe !== '' && !\App\Services\PaymentLinks::validStripeLink($stripe)) {
                    json_response(['error' => 'Use a Stripe Payment Link (https://buy.stripe.com/…).'], 422);
                }
                $cfg = ['upi_id' => $upi, 'payee' => str_in($in, 'payee', 50), 'paypal' => $pp, 'stripe_link' => $stripe, 'note' => str_in($in, 'note', 300),
                    'gift_amounts' => array_values(array_slice(array_filter(array_map(fn($a) => round((float)$a, 2), explode(',', (string)($in['gift_amounts'] ?? ''))), fn($a) => $a > 0 && $a <= 1000000), 0, 6))];
                break;
            case 'booking':
                $cfg['mode'] = in_array($in['mode'] ?? '', \App\Services\Booking::MODES, true) ? $in['mode'] : null;
                $cfg['cta'] = str_in($in, 'cta', 40);
                $cfg['intro'] = str_in($in, 'intro', 500);
                $cfg['services'] = str_in($in, 'services', 2000);
                $cfg['notice_hours'] = max(0, min(168, (int)($in['notice_hours'] ?? 2)));
                $cfg['max_days_ahead'] = max(1, min(365, (int)($in['max_days_ahead'] ?? 60)));
                $cfg['max_party'] = max(1, min(500, (int)($in['max_party'] ?? 20)));
                break;
        }
        return $cfg;
    }

    // ---------------------------------------------------------------- Phase 3 owner tools

    public function liveStatus(string $id): void
    {
        [, $site] = $this->guard($id, 'moderate');
        $this->requireFeature($site, 'live_status');
        $in = input();
        $cfg = Sites::featureConfig($site, 'live_status');
        $on = !empty($in['on']) && $in['on'] !== '0';
        if (isset($in['text'])) {
            $cfg['text'] = str_in($in, 'text', 80);
        }
        if ($on && empty($cfg['text'])) {
            json_response(['error' => 'Enter a status text.'], 422);
        }
        $cfg['style'] = in_array($in['style'] ?? ($cfg['style'] ?? 'live'), ['live', 'good', 'info'], true) ? ($in['style'] ?? ($cfg['style'] ?? 'live')) : 'live';
        $hours = (int)($in['hours'] ?? ($cfg['hours'] ?? 3));
        $cfg['hours'] = $hours;
        $cfg['on'] = $on;
        $cfg['until'] = $on && $hours > 0 ? gmdate('Y-m-d H:i:s', time() + $hours * 3600) : null;
        Sites::saveFeatureConfig($site, 'live_status', $cfg);
        json_response(['ok' => true, 'on' => $on, 'message' => $on ? 'Live status is on' : 'Live status turned off']);
    }

    public function bookingUpdate(string $id, string $bookingId): void
    {
        [, $site] = $this->guard($id, 'moderate');
        $b = DB::one('SELECT * FROM reservations WHERE id = ? AND site_id = ?', [(int)$bookingId, $site['id']]) ?? json_response(['error' => 'Not found.'], 404);
        $in = input();
        $status = (string)($in['status'] ?? '');
        if (!in_array($status, ['requested', 'confirmed', 'declined', 'cancelled', 'completed'], true)) {
            json_response(['error' => 'Invalid status.'], 422);
        }
        $note = array_key_exists('note', $in) ? str_in($in, 'note', 500) : $b['owner_note'];
        DB::update('reservations', ['status' => $status, 'owner_note' => $note], ['id' => $b['id']]);
        $emailed = false;
        if ($b['email'] && in_array($status, ['confirmed', 'declined', 'cancelled'], true) && $status !== $b['status']) {
            $words = ['confirmed' => 'is confirmed ✅', 'declined' => 'could not be accepted', 'cancelled' => 'was cancelled'];
            $emailed = \App\Services\Mailer::send($b['email'], "Your booking with {$site['name']} {$words[$status]}",
                "Hi {$b['name']},\n\nYour request for " . \App\Services\Booking::describe($b) . " {$words[$status]}." . ($note ? "\n\nMessage from {$site['name']}: $note" : '')
                . "\n\n" . Sites::publicUrl($site) . "\n");
        }
        json_response(['ok' => true, 'message' => 'Booking ' . $status . ($emailed ? ' — customer emailed' : ''), 'emailed' => $emailed]);
    }

    public function createRevision(string $id): void
    {
        [$user, $site] = $this->guard($id);
        $this->requireFeature($site, 'revisions');
        $rid = \App\Services\SiteSnapshot::save($site, str_in(input(), 'label', 120) ?: 'Manual restore point', (int)$user['id']);
        json_response(['ok' => true, 'id' => $rid, 'message' => 'Restore point saved']);
    }

    public function restoreRevision(string $id, string $revId): void
    {
        [$user, $site] = $this->guard($id, 'owner');
        $this->requireFeature($site, 'revisions');
        try {
            \App\Services\SiteSnapshot::restore($site, (int)$revId, (int)$user['id']);
        } catch (\RuntimeException $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
        Audit::log('owner', (int)$user['id'], 'site.restore', 'site', (int)$site['id'], ['revision' => (int)$revId]);
        json_response(['ok' => true, 'message' => 'Restored. A restore point of the previous version was saved too.']);
    }

    public function catalogImport(string $id): void
    {
        [, $site] = $this->guard($id);
        $this->requireFeature($site, 'csv_import');
        $this->requireFeature($site, 'catalog');
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024) {
            json_response(['error' => 'Upload a CSV file up to 2 MB.'], 422);
        }
        $spec = Collections::spec('catalog', 'catalog_items', $site);
        $tagField = array_values(array_filter($spec['fields'], fn($x) => $x['type'] === 'tags'))[0] ?? ['options' => []];
        $parsed = \App\Services\CatalogCsv::parse((string)file_get_contents($f['tmp_name']), array_column($tagField['options'], 'value'));
        if (($_POST['mode'] ?? 'preview') !== 'commit') {
            json_response(['ok' => true, 'preview' => array_slice($parsed['rows'], 0, 20), 'total' => count($parsed['rows']), 'errors' => $parsed['errors']]);
        }
        $r = \App\Services\CatalogCsv::import($site, $parsed['rows']);
        json_response(['ok' => true, 'message' => "Imported: {$r['created']} new, {$r['updated']} updated" . ($r['skipped'] ? ", {$r['skipped']} skipped" : '') . '.',
            'errors' => array_merge($parsed['errors'], $r['messages'])] + $r);
    }

    public function duplicateSite(string $id): void
    {
        [$user, $site] = $this->guard($id, 'owner');
        $this->requireFeature($site, 'duplicate_site');
        $in = input();
        $plan = Entitlements::planFor((int)$user['id']);
        $count = (int)DB::value('SELECT COUNT(*) FROM sites WHERE user_id = ? AND deleted_at IS NULL', [$user['id']]);
        if (!Entitlements::withinLimit($count, $plan['limits']['sites'] ?? 1)) {
            json_response(['error' => 'Your plan allows ' . (int)$plan['limits']['sites'] . ' sites. Contact us to add more.', 'locked' => true], 403);
        }
        $slug = strtolower(str_in($in, 'slug', 40));
        if ($err = Slug::check($slug)) {
            json_response(['error' => $err, 'field' => 'slug'], 422);
        }
        $newId = \App\Services\SiteSnapshot::duplicate($site, $slug, str_in($in, 'name', 120) ?: $site['name'] . ' (copy)');
        Audit::log('owner', (int)$user['id'], 'site.duplicate', 'site', $newId, ['from' => (int)$site['id']]);
        json_response(['ok' => true, 'redirect' => '/dashboard/sites/' . $newId . '?tab=settings', 'message' => 'Site duplicated as a draft.']);
    }

    // ---------------------------------------------------------------- Phase 4 owner tools

    public function inviteMember(string $id): void
    {
        [$user, $site] = $this->guard($id, 'owner');
        $this->requireFeature($site, 'staff');
        $in = input();
        [$m, $err] = \App\Services\Members::invite($site, $user, (string)($in['email'] ?? ''), (string)($in['role'] ?? ''));
        if ($err) {
            json_response(['error' => $err], 422);
        }
        json_response(['ok' => true, 'message' => $m['status'] === 'active' ? 'Role updated' : 'Invitation sent to ' . $m['email']]);
    }

    public function revokeMember(string $id, string $memberId): void
    {
        [$user, $site] = $this->guard($id, 'owner');
        \App\Services\Members::revoke($site, (int)$memberId);
        Audit::log('owner', (int)$user['id'], 'member.revoke', 'site', (int)$site['id'], ['member' => (int)$memberId]);
        json_response(['ok' => true, 'message' => 'Removed']);
    }

    public function addDomain(string $id): void
    {
        [$user, $site] = $this->guard($id, 'owner');
        $this->requireFeature($site, 'custom_domain');
        [$d, $err] = \App\Services\Domains::add($site, (string)(input()['hostname'] ?? ''));
        if ($err) {
            json_response(['error' => $err], 422);
        }
        Audit::log('owner', (int)$user['id'], 'domain.add', 'site', (int)$site['id'], ['host' => $d['hostname']]);
        json_response(['ok' => true, 'message' => 'Domain added — now create the DNS record shown.']);
    }

    public function verifyDomain(string $id, string $domainId): void
    {
        [, $site] = $this->guard($id, 'owner');
        $d = DB::one('SELECT * FROM domains WHERE id = ? AND site_id = ?', [(int)$domainId, $site['id']]) ?? json_response(['error' => 'Not found.'], 404);
        $d = \App\Services\Domains::verify($d);
        json_response(['ok' => true, 'status' => $d['status'], 'message' => $d['status'] === 'active' ? 'Verified — your domain is live!' : ($d['error'] ?? 'Not verified yet.')]);
    }

    public function removeDomain(string $id, string $domainId): void
    {
        [$user, $site] = $this->guard($id, 'owner');
        DB::delete('domains', ['id' => (int)$domainId, 'site_id' => $site['id']]);
        PageCache::forgetSite((int)$site['id']);
        Audit::log('owner', (int)$user['id'], 'domain.remove', 'site', (int)$site['id'], ['domain' => (int)$domainId]);
        json_response(['ok' => true, 'message' => 'Domain removed']);
    }

    public function saveTranslations(string $id): void
    {
        [, $site] = $this->guard($id);
        $this->requireFeature($site, 'multilang');
        $in = input();
        $lang = (string)($in['lang'] ?? '');
        if (!in_array($lang, \App\Services\Translator::siteLanguages($site), true)) {
            json_response(['error' => 'Enable this language first.'], 422);
        }
        $n = 0;
        DB::transaction(function () use ($site, $lang, $in, &$n) {
            foreach ((array)($in['items'] ?? []) as $key => $value) {
                [$entity, $eid, $field] = array_pad(explode(':', (string)$key, 3), 3, '');
                $spec = \App\Services\Translator::FIELDS[$entity] ?? null;
                $allowed = $entity === 'label' ? FeatureRegistry::get($field) !== null : ($spec && in_array($field, $spec[1], true));
                if (!$allowed) {
                    continue;
                }
                // Entity rows must belong to this site.
                if ($spec && $spec[0] && !DB::value("SELECT id FROM `{$spec[0]}` WHERE id = ? AND site_id = ?", [(int)$eid, $site['id']])) {
                    continue;
                }
                $value = mb_substr(trim((string)$value), 0, 5000);
                if ($value === '') {
                    DB::query('DELETE FROM translations WHERE site_id = ? AND lang = ? AND entity = ? AND entity_id = ? AND field = ?', [$site['id'], $lang, $entity, (int)$eid, $field]);
                } else {
                    DB::query('INSERT INTO translations (site_id, lang, entity, entity_id, field, value) VALUES (?, ?, ?, ?, ?, ?)
                               ON DUPLICATE KEY UPDATE value = VALUES(value)', [$site['id'], $lang, $entity, (int)$eid, $field, $value]);
                    $n++;
                }
            }
        });
        Sites::touch($site);
        json_response(['ok' => true, 'message' => "$n translation(s) saved"]);
    }

    public function sendCampaign(string $id): void
    {
        [$user, $site] = $this->guard($id);
        $this->requireFeature($site, 'followers');
        $in = input();
        $subject = str_in($in, 'subject', 150);
        $body = str_in($in, 'body', 5000);
        $link = trim((string)($in['link'] ?? ''));
        if ($subject === '' || $body === '') {
            json_response(['error' => 'Subject and message are required.'], 422);
        }
        if ($link !== '' && !filter_var($link, FILTER_VALIDATE_URL)) {
            json_response(['error' => 'The link is not a valid URL.'], 422);
        }
        if (\App\Services\Profanity::contains($subject . ' ' . $body) || \App\Services\AbuseScan::score(['text' => "$subject $body", 'links' => $link ? [$link] : [],
                'brand_hits' => 0, 'sites_by_owner_24h' => 0, 'account_age_hours' => 999, 'reviews_24h' => 0])['score'] >= 25) {
            json_response(['error' => 'This message was blocked by our anti-spam filter. Please rephrase it.'], 422);
        }
        if (!RateLimit::hit('campaign:' . $site['id'], 3, 86400)) {
            json_response(['error' => 'You can send up to 3 newsletters a day.'], 429);
        }
        [$n, $err] = \App\Services\Followers::send($site, $subject, $body, $link);
        if ($err) {
            json_response(['error' => $err], 422);
        }
        Audit::log('owner', (int)$user['id'], 'campaign.send', 'site', (int)$site['id'], ['recipients' => $n]);
        json_response(['ok' => true, 'message' => "Sent to $n follower(s)."]);
    }

    public function rotateLoyaltyPin(string $id): void
    {
        [, $site] = $this->guard($id, 'moderate');
        $this->requireFeature($site, 'loyalty');
        $cfg = Sites::featureConfig($site, 'loyalty');
        $cfg['seed'] = bin2hex(random_bytes(4));
        Sites::saveFeatureConfig($site, 'loyalty', $cfg);
        json_response(['ok' => true, 'pin' => \App\Services\Loyalty::todayPin(Sites::find((int)$site['id'])), 'message' => 'New code generated']);
    }

    // ---------------------------------------------------------------- generic collections

    private function collection(string $id, string $feature, string $collection, bool $write): array
    {
        [$user, $site] = $this->guard($id);
        try {
            $spec = Collections::spec($feature, $collection, $site);
        } catch (\InvalidArgumentException) {
            json_response(['error' => 'Unknown section.'], 404);
        }
        if ($write) {
            $this->requireFeature($site, $feature);
        }
        return [$user, $site, $spec];
    }

    public function listCollection(string $id, string $feature, string $collection): void
    {
        [, $site, $spec] = $this->collection($id, $feature, $collection, false);
        $limit = $spec['limit'] ?? null;
        json_response([
            'items' => Collections::list($site, $spec),
            'count' => Collections::count($site, $spec),
            'limit' => $limit ? Entitlements::limit($site, $feature, $limit, 0) : -1,
        ]);
    }

    public function saveItem(string $id, string $feature, string $collection): void
    {
        [, $site, $spec] = $this->collection($id, $feature, $collection, true);
        $in = input();
        $itemId = !empty($in['id']) ? (int)$in['id'] : null;
        [$row, $err] = Collections::save($site, $spec, $in, $itemId);
        if ($err) {
            json_response(['error' => $err, 'limit' => str_contains($err, 'Contact us')], 422);
        }
        Sites::touch($site);
        if ($feature === 'offers' && !$itemId && !empty($row['id']) && !empty($row['is_active'])) {
            // Phase 5 M15: announce a newly created offer to webhook subscribers (offer.published).
            \App\Services\Webhooks::emit($site, 'offer.published', ['id' => (int)$row['id'], 'title' => (string)($row['title'] ?? ''), 'description' => (string)($row['description'] ?? ''), 'code' => (string)($row['code'] ?? ''), 'starts_at' => $row['starts_at'] ?? null, 'ends_at' => $row['ends_at'] ?? null]);
        }
        if ($itemId === null && !empty($row['id'])) {
            // Phase 5 G18: a newly created offer/event may be queued for social auto-post. Never blocks the save.
            \App\Services\Social\SocialPoster::onCreated($site, $feature, (int)$row['id'], $row);
        }
        json_response(['ok' => true, 'item' => $row, 'message' => 'Saved']);
    }

    public function reorder(string $id, string $feature, string $collection): void
    {
        [, $site, $spec] = $this->collection($id, $feature, $collection, true);
        Collections::reorder($site, $spec, array_map('intval', (array)(input()['ids'] ?? [])));
        Sites::touch($site);
        json_response(['ok' => true]);
    }

    public function deleteItem(string $id, string $feature, string $collection, string $itemId): void
    {
        // Deleting is allowed even when a feature is locked — owners can always remove their own content.
        [, $site, $spec] = $this->collection($id, $feature, $collection, false);
        Collections::delete($site, $spec, (int)$itemId);
        Sites::touch($site);
        json_response(['ok' => true]);
    }

    public function deleteSite(string $id): void
    {
        [$user, $site] = $this->guard($id, 'owner');
        if ((string)(input()['confirm'] ?? '') !== $site['slug']) {
            json_response(['error' => 'Type the page link to confirm deletion.'], 422);
        }
        PageCache::forgetSlug($site['slug']);
        // Free the slug for others; content is retained until purge.
        DB::update('sites', ['deleted_at' => now_sql(), 'status' => 'unpublished', 'slug' => substr('del-' . $site['id'] . '-' . bin2hex(random_bytes(4)), 0, 40)], ['id' => $site['id']]);
        DB::delete('slug_history', ['site_id' => $site['id']]);
        Audit::log('owner', (int)$user['id'], 'site.delete', 'site', (int)$site['id'], ['slug' => $site['slug']]);
        json_response(['ok' => true, 'redirect' => '/dashboard']);
    }
}
