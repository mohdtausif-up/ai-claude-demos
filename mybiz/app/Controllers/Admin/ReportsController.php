<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\PageCache;

/** Moderation queue (reports on sites & reviews) and audit log viewer. */
final class ReportsController extends Base
{
    protected string $area = 'reports';

    public function index(): void
    {
        $this->admin();
        $status = in_array($_GET['status'] ?? 'open', ['open', 'resolved', 'dismissed'], true) ? ($_GET['status'] ?? 'open') : 'open';
        $reports = DB::all(
            "SELECT r.*, s.name AS site_name, s.slug, s.status AS site_status,
                    COALESCE(rv.comment, fp.body) AS review_comment, COALESCE(rv.author_name, fp.author_name) AS author_name, rv.rating
               FROM reports r JOIN sites s ON s.id = r.site_id
               LEFT JOIN reviews rv ON r.target_type = 'review' AND rv.id = r.target_id
               LEFT JOIN fanwall_posts fp ON r.target_type = 'fanwall_post' AND fp.id = r.target_id
              WHERE r.status = ? ORDER BY r.id DESC LIMIT 200", [$status]
        );
        $pendingReviews = (int)DB::value("SELECT COUNT(*) FROM reviews WHERE status = 'pending'");
        $this->view('reports', ['title' => 'Moderation', 'reports' => $reports, 'status' => $status, 'pendingReviews' => $pendingReviews]);
    }

    public function resolve(string $id): void
    {
        $admin = $this->admin(true);
        $r = DB::one('SELECT * FROM reports WHERE id = ?', [(int)$id]) ?? not_found();
        $action = (string)($_POST['action'] ?? 'dismiss');
        $table = ['review' => 'reviews', 'fanwall_post' => 'fanwall_posts'][$r['target_type']] ?? null;
        if ($action === 'remove_review' && $table) {
            DB::update($table, ['status' => 'rejected'], ['id' => $r['target_id']]);
            $site = DB::one('SELECT * FROM sites WHERE id = ?', [$r['site_id']]);
            \App\Services\Notify::siteOwner($site, 'moderation', 'Content removed by BizPage moderation',
                'A ' . str_replace('_', ' ', $r['target_type']) . ' on your page was removed for violating our content policy.');
        } elseif ($action === 'restore_review' && $table) {
            DB::update($table, ['status' => 'approved'], ['id' => $r['target_id']]);
        } elseif ($action === 'suspend_site') {
            DB::update('sites', ['status' => 'suspended', 'status_reason' => 'Reported: ' . $r['reason']], ['id' => $r['site_id']]);
        }
        DB::update('reports', ['status' => $action === 'dismiss' ? 'dismissed' : 'resolved', 'resolved_by_admin_id' => $admin['id']], ['id' => $r['id']]);
        PageCache::forgetSite((int)$r['site_id']);
        Audit::admin($admin, 'report.' . $action, 'report', (int)$r['id'], ['site_id' => $r['site_id']]);
        $this->done('Report handled.', '/admin/reports');
    }

    public function audit(): void
    {
        $this->admin();
        $q = trim((string)($_GET['q'] ?? ''));
        $p = [];
        $w = '1=1';
        if ($q !== '') {
            $w = '(action LIKE ? OR entity LIKE ?)';
            $p = ["%$q%", "%$q%"];
        }
        $rows = DB::all("SELECT a.*, ad.email AS admin_email FROM audit_log a LEFT JOIN admins ad ON a.actor_type = 'admin' AND ad.id = a.actor_id WHERE $w ORDER BY a.id DESC LIMIT 300", $p);
        $this->view('audit', ['title' => 'Audit log', 'rows' => $rows, 'q' => $q]);
    }
}
