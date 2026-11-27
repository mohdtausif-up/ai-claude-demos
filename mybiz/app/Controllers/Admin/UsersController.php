<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Core\Session;
use App\Services\Audit;
use App\Services\Entitlements;
use App\Services\PageCache;

final class UsersController extends Base
{
    protected string $area = 'users';

    public function index(): void
    {
        $this->admin();
        $q = trim((string)($_GET['q'] ?? ''));
        $status = (string)($_GET['status'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $where = ['1=1'];
        $p = [];
        if ($q !== '') {
            $where[] = '(u.email LIKE ? OR u.name LIKE ?)';
            $p[] = "%$q%";
            $p[] = "%$q%";
        }
        if (in_array($status, ['active', 'suspended'], true)) {
            $where[] = 'u.status = ? AND u.deleted_at IS NULL';
            $p[] = $status;
        } elseif ($status === 'deleted') {
            $where[] = 'u.deleted_at IS NOT NULL';
        }
        $w = implode(' AND ', $where);
        $total = (int)DB::value("SELECT COUNT(*) FROM users u WHERE $w", $p);
        $users = DB::all(
            "SELECT u.*, (SELECT COUNT(*) FROM sites s WHERE s.user_id = u.id AND s.deleted_at IS NULL) AS sites
               FROM users u WHERE $w ORDER BY u.id DESC LIMIT 50 OFFSET " . (($page - 1) * 50), $p
        );
        foreach ($users as &$u) {
            $u['plan'] = Entitlements::planFor((int)$u['id'])['name'];
        }
        unset($u);
        $this->view('users', ['title' => 'Users', 'users' => $users, 'q' => $q, 'status' => $status, 'page' => $page, 'total' => $total]);
    }

    public function show(string $id): void
    {
        $this->admin();
        $user = DB::one('SELECT * FROM users WHERE id = ?', [(int)$id]) ?? not_found();
        $sites = DB::all('SELECT * FROM sites WHERE user_id = ? ORDER BY id', [$user['id']]);
        $siteIds = array_column($sites, 'id') ?: [0];
        $overrides = DB::all(
            "SELECT o.*, f.name AS feature_name, f.`key` AS feature_key, s.name AS site_name FROM feature_overrides o
               JOIN features f ON f.id = o.feature_id
               LEFT JOIN sites s ON o.scope = 'site' AND s.id = o.scope_id
              WHERE (o.scope = 'user' AND o.scope_id = ?) OR (o.scope = 'site' AND o.scope_id IN (" . implode(',', array_map('intval', $siteIds)) . '))
              ORDER BY o.id DESC',
            [$user['id']]
        );
        $resolved = [];
        foreach ($sites as $s) {
            if (!$s['deleted_at']) {
                $resolved[$s['id']] = Entitlements::forSite($s);
            }
        }
        $this->view('user', [
            'title' => $user['email'], 'user' => $user, 'sites' => $sites, 'overrides' => $overrides, 'resolved' => $resolved,
            'plan' => Entitlements::planFor((int)$user['id']),
            'planHistory' => DB::all('SELECT up.*, p.name FROM user_plans up JOIN plans p ON p.id = up.plan_id WHERE up.user_id = ? ORDER BY up.id DESC', [$user['id']]),
            'plans' => DB::all('SELECT * FROM plans ORDER BY sort'),
            'features' => DB::all('SELECT * FROM features WHERE is_core = 0 ORDER BY sort'),
            'audit' => DB::all("SELECT * FROM audit_log WHERE (entity = 'user' AND entity_id = ?) OR (entity = 'site' AND entity_id IN (" . implode(',', array_map('intval', $siteIds)) . ')) ORDER BY id DESC LIMIT 30', [$user['id']]),
        ]);
    }

    public function status(string $id): void
    {
        $admin = $this->admin(true);
        $user = DB::one('SELECT * FROM users WHERE id = ?', [(int)$id]) ?? not_found();
        $status = $_POST['status'] === 'suspended' ? 'suspended' : 'active';
        DB::update('users', ['status' => $status], ['id' => $user['id']]);
        PageCache::forgetUser((int)$user['id']);
        Audit::admin($admin, 'user.' . ($status === 'suspended' ? 'suspend' : 'unsuspend'), 'user', (int)$user['id'], ['reason' => (string)($_POST['reason'] ?? '')]);
        $this->done("User {$user['email']} is now $status.", '/admin/users/' . $user['id']);
    }

    /** Manual plan assignment (payments arrive in Phase 2). */
    public function plan(string $id): void
    {
        $admin = $this->admin(true);
        $user = DB::one('SELECT * FROM users WHERE id = ?', [(int)$id]) ?? not_found();
        $plan = DB::one('SELECT * FROM plans WHERE id = ?', [(int)($_POST['plan_id'] ?? 0)]) ?? abort(422, 'Unknown plan');
        $ends = $this->dt($_POST['ends_at'] ?? null);
        $source = in_array($_POST['source'] ?? '', ['manual', 'trial'], true) ? $_POST['source'] : 'manual';
        DB::transaction(function () use ($user, $plan, $ends, $source, $admin) {
            DB::query("UPDATE user_plans SET status = 'cancelled' WHERE user_id = ? AND status = 'active'", [$user['id']]);
            if (!$plan['is_default']) {
                DB::insert('user_plans', ['user_id' => $user['id'], 'plan_id' => $plan['id'], 'starts_at' => now_sql(),
                    'ends_at' => $ends, 'source' => $source, 'set_by_admin_id' => $admin['id']]);
            }
        });
        PageCache::forgetUser((int)$user['id']);
        Audit::admin($admin, 'user.plan_change', 'user', (int)$user['id'], ['plan' => $plan['key'], 'ends_at' => $ends, 'source' => $source]);
        $this->done("Plan set to {$plan['name']}.", '/admin/users/' . $user['id']);
    }

    /**
     * Permanent removal of an owner account (FR-S2 "delete"): purges sites and media, soft-deletes the user.
     * Super Admin only. Refuses while the account is being impersonated in this session.
     */
    public function delete(string $id): void
    {
        $admin = $this->admin(true);
        if (($admin['role'] ?? '') !== 'super') {
            abort(403, 'Only a Super Admin can delete accounts.');
        }
        $user = DB::one('SELECT * FROM users WHERE id = ?', [(int)$id]) ?? not_found();
        if ($user['deleted_at'] !== null) {
            abort(409, 'This account is already deleted.');
        }
        $impersonating = Session::get('impersonated_by') !== null && (int)Session::get('user_id') === (int)$user['id'];
        if ($impersonating) {
            abort(409, 'You are signed in as this owner (impersonation). Stop impersonating before deleting the account.');
        }
        if (trim((string)($_POST['confirm'] ?? '')) !== 'DELETE') {
            abort(422, 'Type DELETE to confirm.');
        }
        $counts = \App\Services\AccountPurge::purgeUser((int)$user['id']);
        Audit::admin($admin, 'user.delete', 'user', (int)$user['id'], $counts + ['reason' => mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 200)]);
        $this->done("Account deleted: {$counts['sites']} site(s) and {$counts['media']} media file(s) removed.", '/admin/users');
    }

    /** Read/write impersonation for support; audit-logged (FR-S2). */
    public function impersonate(string $id): void
    {
        $admin = $this->admin(true);
        $user = DB::one('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL', [(int)$id]) ?? not_found();
        Audit::admin($admin, 'user.impersonate', 'user', (int)$user['id']);
        Session::set('user_id', (int)$user['id']);
        Session::set('impersonated_by', (int)$admin['id']);
        redirect('/dashboard');
    }
}
