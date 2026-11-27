<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Csrf;
use App\Core\DB;
use App\Services\Audit;
use App\Services\Auth;
use App\Services\RateLimit;
use App\Services\Totp;

/** Admin login: email + password (+ TOTP when enrolled). Never Google (FR-A3). */
final class AuthController
{
    private const MAX_FAILS = 5;
    private const LOCK_SECONDS = 900;

    public function form(?string $error = null): void
    {
        if (Auth::admin()) {
            redirect('/admin');
        }
        render('admin/login', ['title' => 'Admin sign in', 'error' => $error], 'layouts/plain');
    }

    public function login(): void
    {
        Csrf::check();
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $key = 'admin-login:' . sha1($email . '|' . client_ip());
        $ipKey = 'admin-login-ip:' . sha1(client_ip());
        if (RateLimit::isLocked($key) || RateLimit::isLocked($ipKey)) {
            http_response_code(429);
            $this->form('Too many failed attempts. Try again in 15 minutes.');
            return;
        }
        $admin = DB::one("SELECT * FROM admins WHERE email = ? AND status = 'active'", [$email]);
        $ok = $admin && password_verify((string)($_POST['password'] ?? ''), $admin['password_hash']);
        if ($ok && $admin['totp_secret']) {
            $ok = Totp::verify($admin['totp_secret'], (string)($_POST['totp'] ?? ''));
        }
        if (!$ok) {
            if (!RateLimit::hit($key, self::MAX_FAILS, self::LOCK_SECONDS)) {
                RateLimit::lock($key, self::LOCK_SECONDS);
            }
            if (!RateLimit::hit($ipKey, self::MAX_FAILS * 4, self::LOCK_SECONDS)) {
                RateLimit::lock($ipKey, self::LOCK_SECONDS);
            }
            Audit::log('admin', $admin ? (int)$admin['id'] : null, 'admin.login_failed', 'admin', $admin ? (int)$admin['id'] : null, ['email' => $email]);
            http_response_code(401);
            $this->form('Invalid email, password or 2FA code.');
            return;
        }
        RateLimit::clear($key);
        if (password_needs_rehash($admin['password_hash'], PASSWORD_ARGON2ID)) {
            DB::update('admins', ['password_hash' => password_hash((string)$_POST['password'], PASSWORD_ARGON2ID)], ['id' => $admin['id']]);
        }
        Auth::loginAdmin((int)$admin['id']);
        Audit::admin($admin, 'admin.login', 'admin', (int)$admin['id']);
        redirect('/admin');
    }

    public function logout(): void
    {
        Csrf::check();
        Auth::logoutAdmin();
        redirect('/admin/login');
    }
}
