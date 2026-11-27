<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\Entitlements;
use App\Services\PageCache;
use App\Services\Sites;

final class SitesController extends Base
{
    protected string $area = 'sites';

    public function index(): void
    {
        $this->admin();
        $q = trim((string)($_GET['q'] ?? ''));
        $status = (string)($_GET['status'] ?? '');
        $where = ['s.deleted_at IS NULL'];
        $p = [];
        if ($q !== '') {
            $where[] = '(s.name LIKE ? OR s.slug LIKE ? OR u.email LIKE ?)';
            array_push($p, "%$q%", "%$q%", "%$q%");
        }
        if (in_array($status, Sites::STATUSES, true)) {
            $where[] = 's.status = ?';
            $p[] = $status;
        }
        $sites = DB::all(
            'SELECT s.*, u.email, c.name AS category FROM sites s JOIN users u ON u.id = s.user_id JOIN categories c ON c.id = s.category_id
              WHERE ' . implode(' AND ', $where) . ' ORDER BY s.id DESC LIMIT 200', $p
        );
        $this->view('sites', ['title' => 'Sites', 'sites' => $sites, 'q' => $q, 'status' => $status]);
    }

    public function show(string $id): void
    {
        $this->admin();
        $site = DB::one('SELECT s.*, u.email FROM sites s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [(int)$id]) ?? not_found();
        $this->view('site', [
            'title' => $site['name'], 'site' => $site,
            'resolved' => $site['deleted_at'] ? [] : Entitlements::forSite($site),
            'overrides' => DB::all("SELECT o.*, f.name AS feature_name FROM feature_overrides o JOIN features f ON f.id = o.feature_id WHERE o.scope = 'site' AND o.scope_id = ?", [$site['id']]),
            'features' => DB::all('SELECT * FROM features WHERE is_core = 0 ORDER BY sort'),
            'reports' => DB::all('SELECT * FROM reports WHERE site_id = ? ORDER BY id DESC LIMIT 20', [$site['id']]),
            'previewUrl' => Sites::previewUrl($site),
        ]);
    }

    public function status(string $id): void
    {
        $admin = $this->admin(true);
        $site = DB::one('SELECT * FROM sites WHERE id = ?', [(int)$id]) ?? not_found();
        $action = (string)($_POST['action'] ?? '');
        $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 255);
        switch ($action) {
            case 'suspend':
                DB::update('sites', ['status' => 'suspended', 'status_reason' => $reason ?: 'Policy violation'], ['id' => $site['id']]);
                break;
            case 'unpublish':
                DB::update('sites', ['status' => 'unpublished', 'status_reason' => $reason ?: null], ['id' => $site['id']]);
                break;
            case 'restore':
                DB::update('sites', ['status' => 'unpublished', 'status_reason' => null], ['id' => $site['id']]);
                break;
            case 'feature':
                // G19 paid boost: featured in the directory for N days (0 = remove).
                $days = max(0, min(365, (int)($_POST['days'] ?? 30)));
                DB::update('sites', ['featured_until' => $days ? gmdate('Y-m-d H:i:s', time() + $days * 86400) : null], ['id' => $site['id']]);
                $reason = $days ? "featured $days days" : 'featuring removed';
                break;
            case 'change_owner':
                $to = DB::one('SELECT id, email FROM users WHERE email = ? AND deleted_at IS NULL', [strtolower(trim((string)($_POST['email'] ?? '')))]);
                if (!$to) {
                    abort(422, 'No active user with that email.');
                }
                DB::update('sites', ['user_id' => $to['id']], ['id' => $site['id']]);
                DB::query('UPDATE media SET user_id = ? WHERE site_id = ?', [$to['id'], $site['id']]);
                $reason = 'to ' . $to['email'];
                break;
            default:
                abort(422, 'Unknown action');
        }
        PageCache::forgetSlug($site['slug']);
        Audit::admin($admin, 'site.' . $action, 'site', (int)$site['id'], ['reason' => $reason]);
        $this->done('Site updated.', '/admin/sites/' . $site['id']);
    }
}
