<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\AdminAcl;
use App\Services\Audit;
use App\Services\Totp;

/** Admin team & roles (A09). Super Admin only. */
final class AdminsController extends Base
{
    protected string $area = 'admins';

    public function index(): void
    {
        $this->admin();
        $this->view('admins', ['title' => 'Admin team', 'admins' => DB::all('SELECT id, email, name, role, status, totp_secret IS NOT NULL AS has_totp, last_login_at, created_at FROM admins ORDER BY id'), 'roles' => AdminAcl::ROLES]);
    }

    public function save(string $id): void
    {
        $me = $this->admin(true);
        $role = array_key_exists($_POST['role'] ?? '', AdminAcl::ROLES) ? $_POST['role'] : 'support';
        if ($id === 'new') {
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $pass = (string)($_POST['password'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 12) {
                abort(422, 'A valid email and a password of 12+ characters are required.');
            }
            if (DB::value('SELECT id FROM admins WHERE email = ?', [$email])) {
                abort(422, 'An admin with that email already exists.');
            }
            $newId = DB::insert('admins', ['email' => $email, 'name' => mb_substr(trim((string)($_POST['name'] ?? '')), 0, 190),
                'password_hash' => password_hash($pass, PASSWORD_ARGON2ID), 'role' => $role]);
            Audit::admin($me, 'admin.create', 'admin', $newId, ['email' => $email, 'role' => $role]);
            $this->done("Admin $email created ($role). Ask them to enable 2FA.", '/admin/admins');
        }
        $a = DB::one('SELECT * FROM admins WHERE id = ?', [(int)$id]) ?? not_found();
        if ((int)$a['id'] === (int)$me['id']) {
            abort(422, 'You cannot change your own role or status.');
        }
        $action = (string)($_POST['action'] ?? 'save');
        $data = match ($action) {
            'disable' => ['status' => 'disabled'],
            'enable' => ['status' => 'active'],
            'reset_totp' => ['totp_secret' => null],
            default => ['role' => $role],
        };
        if (($data['role'] ?? null) !== 'super' && $a['role'] === 'super' && ($action === 'disable' || isset($data['role']))) {
            $supers = (int)DB::value("SELECT COUNT(*) FROM admins WHERE role = 'super' AND status = 'active'");
            if ($supers <= 1) {
                abort(422, 'At least one active Super Admin must remain.');
            }
        }
        DB::update('admins', $data, ['id' => $a['id']]);
        Audit::admin($me, 'admin.' . $action, 'admin', (int)$a['id'], $data);
        $this->done('Admin updated.', '/admin/admins');
    }

    /** Self-service 2FA enrolment for the signed-in admin. */
    public function totp(): void
    {
        $me = $this->adminSelf();
        $secret = (string)($_POST['secret'] ?? '');
        if (!Totp::verify($secret, (string)($_POST['code'] ?? ''))) {
            abort(422, 'The code did not match. Scan the QR / enter the secret again and use the current 6-digit code.');
        }
        DB::update('admins', ['totp_secret' => $secret], ['id' => $me['id']]);
        Audit::admin($me, 'admin.totp_enabled', 'admin', (int)$me['id']);
        $this->done('Two-factor authentication enabled.', '/admin/admins/me');
    }

    public function me(): void
    {
        $me = $this->adminSelf();
        $secret = Totp::generateSecret();
        $this->view('admin_me', ['title' => 'My admin account', 'me' => $me, 'secret' => $secret, 'uri' => Totp::otpauthUri($secret, $me['email'])]);
    }

    /** Every admin can manage their own 2FA regardless of role. */
    private function adminSelf(): array
    {
        $a = \App\Services\Auth::requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            \App\Core\Csrf::check();
        }
        return $a;
    }
}
