<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\Session;
use App\Services\Analytics;
use App\Services\Audit;
use App\Services\Auth;
use App\Services\Checklist;
use App\Services\Collections;
use App\Services\Entitlements;
use App\Services\FeatureRegistry;
use App\Services\Media;
use App\Services\PageCache;
use App\Services\Sites;

final class DashboardController
{
    public function index(): void
    {
        $user = Auth::requireOwner();
        $sites = Sites::accessible($user); // owned + shared with me (M08)
        foreach ($sites as &$s) {
            $s['views'] = Analytics::views((int)$s['id'], 30);
            $s['checklist'] = Checklist::for($s);
            $s['logo'] = Media::url($s['logo_media_id'] ? (int)$s['logo_media_id'] : null);
            // C31 one-tap toggle: null when not entitled.
            $s['live'] = null;
            $s['live_text'] = '';
            if (Entitlements::can($s, 'live_status')) {
                $cfg = Sites::featureConfig($s, 'live_status');
                $s['live'] = !empty($cfg['on']) && (empty($cfg['until']) || $cfg['until'] > now_sql());
                $s['live_text'] = (string)($cfg['text'] ?? '');
            }
        }
        unset($s);
        $plan = Entitlements::planFor((int)$user['id']);
        // M13 agency view: Business-tier capability on any site the user owns.
        $agency = false;
        foreach ($sites as $s) {
            if ($s['_role'] === 'owner' && Entitlements::can($s, 'agency')) {
                $agency = true;
                break;
            }
        }
        if ($agency) {
            foreach ($sites as &$s) {
                $s['open_leads'] = (int)DB::value("SELECT COUNT(*) FROM leads WHERE site_id = ? AND status = 'new'", [$s['id']]);
                $s['pending_bookings'] = (int)DB::value("SELECT COUNT(*) FROM reservations WHERE site_id = ? AND status = 'requested'", [$s['id']]);
                $s['pending_reviews'] = (int)DB::value("SELECT COUNT(*) FROM reviews WHERE site_id = ? AND status = 'pending'", [$s['id']]);
            }
            unset($s);
        }
        render('dashboard/index', [
            'agency' => $agency, 'view' => (string)($_GET['view'] ?? ''),
            'title' => 'My sites', 'user' => $user, 'sites' => $sites, 'plan' => $plan,
            'storageUsed' => Media::usedBytes((int)$user['id']), 'notice' => Session::flash('notice'),
        ], 'layouts/dashboard');
    }

    public function wizard(array $old = [], array $errors = []): void
    {
        $user = Auth::requireOwner();
        $plan = Entitlements::planFor((int)$user['id']);
        $count = (int)DB::value('SELECT COUNT(*) FROM sites WHERE user_id = ? AND deleted_at IS NULL', [$user['id']]);
        $categories = DB::all('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort');
        foreach ($categories as &$c) {
            $c['default_features'] = jdecode($c['default_features']);
            $c['labels'] = jdecode($c['labels']);
        }
        unset($c);
        $sectionFeatures = DB::all("SELECT f.*, pf.is_included FROM features f
            LEFT JOIN plan_features pf ON pf.feature_id = f.id AND pf.plan_id = ?
            WHERE f.kind = 'section' AND f.is_core = 0 AND f.is_active = 1 ORDER BY f.sort", [$plan['id']]);
        render('dashboard/wizard', [
            'title' => 'Create your page', 'user' => $user, 'plan' => $plan,
            'limitReached' => !Entitlements::withinLimit($count, $plan['limits']['sites'] ?? 1),
            'categories' => $categories,
            'templates' => DB::all('SELECT * FROM templates WHERE is_active = 1 ORDER BY sort'),
            'themes' => array_map(fn($t) => $t + ['tokens_arr' => jdecode($t['tokens'])], DB::all('SELECT * FROM themes WHERE is_active = 1 ORDER BY sort')),
            'features' => $sectionFeatures,
            'old' => $old, 'errors' => $errors,
        ], 'layouts/dashboard');
    }

    public function create(): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        [$id, $errors] = Sites::create($user, $_POST);
        if (!$id) {
            http_response_code(422);
            $this->wizard($_POST, $errors);
            return;
        }
        Session::flash('notice', 'Your page is created as a draft. Add content, then publish it from Settings.');
        redirect('/dashboard/sites/' . $id . '?tab=general');
    }

    public function editor(string $id): void
    {
        $user = Auth::requireOwner();
        $site = Sites::forOwner($id, $user);
        $c = Sites::context($site);
        $ent = Entitlements::forSite($site);
        $sections = Sites::sections($site, $c['category']);

        // Tabs: fixed tabs + one per section feature that has an editor.
        $tabs = ['general' => ['General', 'home', 'on'], 'design' => ['Design', 'palette', 'on'], 'sections' => ['Sections & order', 'grip', 'on']];
        foreach ($sections as $s) {
            $def = $s['def'];
            if (!empty($def['collections']) || FeatureRegistry::hasFile($s['key'], 'admin.php')) {
                $tabs[$s['key']] = [$s['label'], $def['icon'] ?? 'tag', $s['ent']['status']];
            }
        }
        foreach (FeatureRegistry::all() as $key => $def) {
            if (($def['kind'] ?? '') === 'capability' && isset($ent[$key]) && $ent[$key]['status'] !== 'off'
                && (!empty($def['collections']) || FeatureRegistry::hasFile($key, 'admin.php'))) {
                $tabs[$key] = [$def['name'], $def['icon'] ?? 'tag', $ent[$key]['status']];
            }
        }
        $tabs['analytics'] = ['Analytics', 'chart', $ent['analytics']['status'] ?? 'locked'];
        $tabs['share'] = ['Share & QR', 'qr', 'on'];
        $tabs['tools'] = ['Tools & history', 'clock', 'on'];
        $tabs['settings'] = ['Settings', 'search', 'on'];
        $tab = (string)($_GET['tab'] ?? 'general');
        if (!isset($tabs[$tab])) {
            $tab = 'general';
        }

        $data = ['title' => $site['name'] . ' — Editor', 'user' => $user, 'site' => $site, 'c' => $c, 'ent' => $ent,
            'sections' => $sections, 'tabs' => $tabs, 'tab' => $tab, 'notice' => Session::flash('notice'),
            'checklist' => Checklist::for($site), 'previewUrl' => Sites::previewUrl($site),
            'usage' => $this->usage($site, $ent)];

        $isEditorTab = isset($ent[$tab]) && FeatureRegistry::get($tab)
            && (!empty(FeatureRegistry::get($tab)['collections']) || FeatureRegistry::hasFile($tab, 'admin.php'));
        if ($isEditorTab) {
            $def = FeatureRegistry::get($tab);
            $data['feature'] = $def;
            $data['featureEnt'] = $ent[$tab];
            $data['collections'] = [];
            foreach ($def['collections'] as $name => $spec) {
                $spec = Collections::spec($tab, $name, $site);
                $limits = $ent[$tab]['limits'];
                $spec['fields'] = array_values(array_filter($spec['fields'], fn($f) => empty($f['requires_limit']) || !empty($limits[$f['requires_limit']])));
                $data['collections'][] = [
                    'spec' => $spec,
                    'count' => Collections::count($site, $spec),
                    'limit' => isset($spec['limit']) ? ($limits[$spec['limit']] ?? 0) : -1,
                ];
            }
        }
        if ($tab === 'design') {
            $data['templates'] = DB::all('SELECT * FROM templates WHERE is_active = 1 ORDER BY sort');
            $data['themes'] = array_map(fn($t) => $t + ['tokens_arr' => jdecode($t['tokens'])], DB::all('SELECT * FROM themes WHERE is_active = 1 ORDER BY sort'));
            $data['premiumDesign'] = !empty(Entitlements::planFor((int)$user['id'])['limits']['premium_design']);
            $data['logoUrl'] = Media::url($site['logo_media_id'] ? (int)$site['logo_media_id'] : null);
            $data['coverUrl'] = Media::url($site['cover_media_id'] ? (int)$site['cover_media_id'] : null);
        }
        if ($tab === 'analytics' && ($ent['analytics']['status'] ?? '') === 'on') {
            $days = (int)($ent['analytics']['limits']['days'] ?? 7);
            $range = min($days === -1 ? 365 : $days, (int)($_GET['days'] ?? min(30, $days === -1 ? 30 : $days)));
            $data['stats'] = Analytics::summary((int)$site['id'], max(1, $range));
            $data['statsDays'] = max(1, $range);
            $data['maxDays'] = $days === -1 ? 365 : $days;
            $data['clicksAllowed'] = !empty($ent['analytics']['limits']['clicks']);
            $data['exportAllowed'] = !empty($ent['analytics']['limits']['export']);
            if ($data['clicksAllowed']) {
                $data['heatmap'] = Analytics::heatmap((int)$site['id'], $data['statsDays'], $site['timezone']);
                $data['topLinks'] = Analytics::topLinks((int)$site['id'], $data['statsDays']);
                $data['monthly'] = $data['maxDays'] >= 365 ? Analytics::monthly((int)$site['id'], 12) : [];
            }
        }
        if ($tab === 'tools') {
            $data['revisions'] = DB::all('SELECT id, label, size, created_at FROM revisions WHERE site_id = ? ORDER BY id DESC', [$site['id']]);
        }
        if ($tab === 'sections') {
            $data['scheduler'] = ($ent['scheduler']['status'] ?? '') === 'on';
        }
        if ($tab === 'design') {
            $data['styleOn'] = ($ent['style_customizer']['status'] ?? '') === 'on';
            $data['design'] = Sites::design();
        }
        if ($tab === 'settings') {
            $data['ogUrl'] = Media::url(!empty($c['seo']['og_media_id']) ? (int)$c['seo']['og_media_id'] : null);
            $data['slugDays'] = (int)Entitlements::planLimit((int)$user['id'], 'slug_change_days', 30);
            $data['timezones'] = \DateTimeZone::listIdentifiers();
            $data['seoAudit'] = \App\Services\SeoAudit::forSite($site);
            $data['jsonLdPreview'] = $this->jsonLdPreview($site);
        }
        render('dashboard/editor', $data, 'layouts/dashboard');
    }

    // ---------------------------------------------------------------- Phase 3 exports & referrals

    private function csv(string $filename, string $body): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $body;
        exit;
    }

    public function catalogCsv(string $id): void
    {
        $site = Sites::forOwner($id, Auth::requireOwner());
        if (!Entitlements::can($site, 'csv_import')) {
            abort(403, 'CSV import/export is a Premium feature.');
        }
        $this->csv($site['slug'] . '-catalog.csv', \App\Services\CatalogCsv::export($site));
    }

    public function analyticsCsv(string $id): void
    {
        $site = Sites::forOwner($id, Auth::requireOwner());
        if (!Entitlements::limit($site, 'analytics', 'export', false)) {
            abort(403, 'Analytics export is a Premium feature.');
        }
        $days = (int)Entitlements::limit($site, 'analytics', 'days', 7);
        $this->csv($site['slug'] . '-analytics.csv', Analytics::exportCsv((int)$site['id'], $days === -1 ? 365 : $days));
    }

    /** G08: whole inbox (enquiries + bookings). */
    public function inboxCsv(string $id): void
    {
        $site = Sites::forOwner($id, Auth::requireOwner());
        if (!Entitlements::can($site, 'crm')) {
            abort(403, 'The lead inbox is a Premium feature.');
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['type', 'created_utc', 'name', 'phone', 'email', 'details', 'status', 'note'], ',', '"', '\\');
        foreach (DB::all('SELECT * FROM leads WHERE site_id = ? ORDER BY id', [$site['id']]) as $l) {
            fputcsv($fh, array_map([\App\Services\LeadForm::class, 'csvCell'], ['enquiry', $l['created_at'], $l['name'], $l['phone'], $l['email'],
                trim($l['message'] . ' ' . implode('; ', array_map(fn($k, $v) => "$k: $v", array_keys((array)jdecode($l['data'])), (array)jdecode($l['data'])))), $l['status'], (string)$l['note']]), ',', '"', '\\');
        }
        foreach (DB::all('SELECT * FROM reservations WHERE site_id = ? ORDER BY id', [$site['id']]) as $r) {
            fputcsv($fh, array_map([\App\Services\LeadForm::class, 'csvCell'], ['booking', $r['created_at'], $r['name'], $r['phone'], $r['email'],
                \App\Services\Booking::describe($r) . ($r['message'] ? ' — ' . $r['message'] : ''), $r['status'], (string)$r['owner_note']]), ',', '"', '\\');
        }
        rewind($fh);
        $this->csv($site['slug'] . '-inbox.csv', (string)stream_get_contents($fh));
    }

    /** F8: all reviews for the owner's records (any status), with formula-injection-safe cells. */
    public function reviewsCsv(string $id): void
    {
        $site = Sites::forOwner($id, Auth::requireOwner(), 'view');
        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['created_utc', 'author', 'rating', 'status', 'verified', 'comment', 'owner_reply', 'has_photo'], ',', '"', '\\');
        $rows = DB::all('SELECT * FROM reviews WHERE site_id = ? ORDER BY created_at DESC, id DESC', [$site['id']]);
        foreach ($rows as $r) {
            fputcsv($fh, array_map([\App\Services\LeadForm::class, 'csvCell'], [
                $r['created_at'], $r['author_name'], (int)$r['rating'], $r['status'], $r['verified'] ? 'yes' : 'no',
                (string)$r['comment'], (string)$r['owner_reply'], $r['media_id'] ? 'yes' : 'no',
            ]), ',', '"', '\\');
        }
        rewind($fh);
        Audit::log('owner', (int)Auth::requireOwner()['id'], 'owner.reviews_export', 'site', (int)$site['id'], ['rows' => count($rows)]);
        $this->csv($site['slug'] . '-reviews.csv', (string)stream_get_contents($fh));
    }

    public function followersCsv(string $id): void
    {
        $site = Sites::forOwner($id, Auth::requireOwner(), 'edit');
        if (!Entitlements::can($site, 'followers')) {
            abort(403, 'Followers are a Premium feature.');
        }
        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['email', 'name', 'status', 'alerts', 'newsletter', 'source', 'joined_utc'], ',', '"', '\\');
        foreach (DB::all('SELECT * FROM subscribers WHERE site_id = ? ORDER BY id', [$site['id']]) as $s) {
            fputcsv($fh, array_map([\App\Services\LeadForm::class, 'csvCell'], [$s['email'], $s['name'], $s['status'], $s['wants_alerts'] ? 'yes' : 'no', $s['wants_news'] ? 'yes' : 'no', $s['source'], $s['created_at']]), ',', '"', '\\');
        }
        rewind($fh);
        $this->csv($site['slug'] . '-followers.csv', (string)stream_get_contents($fh));
    }

    public function referrals(): void
    {
        $user = Auth::requireOwner();
        $code = \App\Services\Referrals::codeFor($user);
        render('dashboard/referrals', [
            'title' => 'Invite & earn', 'user' => $user, 'link' => app_url('/?ref=' . $code),
            'rows' => DB::all('SELECT r.*, u.name, u.email, (SELECT COUNT(*) FROM sites s WHERE s.user_id = u.id AND s.status = \'published\') published
                                 FROM referrals r JOIN users u ON u.id = r.referred_id WHERE r.referrer_id = ? ORDER BY r.id DESC', [$user['id']]),
            'days' => \App\Services\Referrals::REWARD_DAYS,
        ], 'layouts/dashboard');
    }

    /** NFR privacy: owner self-service export of all their data (GDPR-style). */
    public function exportData(): void
    {
        $user = Auth::requireOwner();
        $json = \App\Services\DataExport::forUser((int)$user['id']);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="bizpage-export-' . gmdate('Y-m-d') . '.json"');
        echo $json;
    }

    /** Lead inbox CSV export (Premium `leads.export`). */
    public function leadsCsv(string $id): void
    {
        $user = Auth::requireOwner();
        $site = Sites::forOwner($id, $user);
        if (!Entitlements::limit($site, 'leads', 'export', false)) {
            abort(403, 'CSV export is a Premium feature.');
        }
        $rows = DB::all('SELECT * FROM leads WHERE site_id = ? ORDER BY id DESC', [$site['id']]);
        $keys = [];
        foreach ($rows as $r) {
            $keys += array_flip(array_keys((array)jdecode($r['data'])));
        }
        $keys = array_keys($keys);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $site['slug'] . '-enquiries-' . gmdate('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
        fputcsv($out, array_merge(['Date (UTC)', 'Name', 'Phone', 'Email', 'Message', 'Status', 'Note'], $keys));
        foreach ($rows as $r) {
            $d = (array)jdecode($r['data']);
            $line = [$r['created_at'], $r['name'], $r['phone'], $r['email'], (string)$r['message'], $r['status'], (string)$r['note']];
            foreach ($keys as $k) {
                $line[] = (string)($d[$k] ?? '');
            }
            fputcsv($out, array_map([\App\Services\LeadForm::class, 'csvCell'], $line));
        }
        fclose($out);
    }

    public function account(): void
    {
        $user = Auth::requireOwner();
        $plan = Entitlements::planFor((int)$user['id']);
        render('dashboard/account', [
            'title' => 'Account', 'user' => $user, 'plan' => $plan,
            'storageUsed' => Media::usedBytes((int)$user['id']),
            'siteCount' => (int)DB::value('SELECT COUNT(*) FROM sites WHERE user_id = ? AND deleted_at IS NULL', [$user['id']]),
            'identities' => DB::all('SELECT provider, created_at FROM auth_identities WHERE user_id = ?', [$user['id']]),
            'error' => Session::flash('error'),
        ], 'layouts/dashboard');
    }

    /** FR-A5: soft delete with a 30-day grace period. */
    public function deleteAccount(): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        if (trim((string)($_POST['confirm'] ?? '')) !== 'DELETE') {
            Session::flash('error', 'Type DELETE to confirm.');
            redirect('/dashboard/account');
        }
        DB::query("UPDATE sites SET status = IF(status = 'suspended', 'suspended', 'unpublished') WHERE user_id = ?", [$user['id']]);
        DB::update('users', ['deleted_at' => now_sql()], ['id' => $user['id']]);
        PageCache::forgetUser((int)$user['id']);
        Audit::log('owner', (int)$user['id'], 'owner.delete_account', 'user', (int)$user['id']);
        Auth::logoutOwner();
        redirect('/?deleted=1');
    }

    public function stopImpersonating(): void
    {
        Csrf::check();
        $adminId = Session::get('impersonated_by');
        $userId = Session::get('user_id');
        Auth::logoutOwner();
        redirect($adminId ? '/admin/users/' . (int)$userId : '/');
    }

    /** Structured data preview for the SEO toolkit: the exact JSON-LD blocks the public page renders. */
    private function jsonLdPreview(array $site): string
    {
        $html = \App\Services\SiteRenderer::render($site, true);
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        return implode("\n\n", array_map(fn($j) => json_encode(json_decode(str_replace('<\/', '</', $j)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $m[1]));
    }

    /** "Your plan & usage" (FR-PL3). */
    private function usage(array $site, array $ent): array
    {
        $rows = [];
        $add = function (string $label, string $feature, string $collection) use (&$rows, $site, $ent) {
            if (!isset($ent[$feature]) || $ent[$feature]['status'] !== 'on') {
                return;
            }
            $spec = Collections::spec($feature, $collection, $site);
            $rows[] = ['label' => $label, 'used' => Collections::count($site, $spec), 'limit' => $ent[$feature]['limits'][$spec['limit']] ?? 0];
        };
        $add('Catalog items', 'catalog', 'catalog_items');
        $add('Gallery photos', 'gallery', 'gallery_items');
        $add('Active events', 'events', 'events');
        $add('Link buttons', 'links', 'links');
        $add('Locations', 'contact', 'locations');
        $quota = (int)Entitlements::planLimit((int)$site['user_id'], 'storage_mb', 50);
        $rows[] = ['label' => 'Storage (MB)', 'used' => (int)ceil(Media::usedBytes((int)$site['user_id']) / 1048576), 'limit' => $quota];
        return $rows;
    }
}
