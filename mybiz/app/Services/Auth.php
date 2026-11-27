<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Session;

/**
 * Owners and admins have fully separate sessions and login mechanisms (FR-A1..A4):
 * owners -> OAuth identity providers only; admins -> email + password (+TOTP) only.
 */
final class Auth
{
    private static ?array $user = null;
    private static ?array $admin = null;

    // ------------------------------------------------ owners

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $id = Session::get('user_id');
        if (!$id) {
            return null;
        }
        $u = DB::one("SELECT * FROM users WHERE id = ? AND deleted_at IS NULL AND status = 'active'", [$id]);
        if (!$u) {
            Session::forget('user_id');
            return null;
        }
        return self::$user = $u;
    }

    public static function requireOwner(): array
    {
        $u = self::user();
        if (!$u) {
            if (wants_json()) {
                json_response(['error' => 'Please sign in again.'], 401);
            }
            Session::set('intended', $_SERVER['REQUEST_URI'] ?? '/dashboard');
            redirect('/login');
        }
        return $u;
    }

    public static function loginOwner(int $userId): void
    {
        Session::regenerate();
        Session::set('user_id', $userId);
        Session::forget('impersonated_by');
        DB::update('users', ['last_login_at' => now_sql()], ['id' => $userId]);
        self::$user = null;
    }

    public static function logoutOwner(): void
    {
        Session::forget('user_id');
        Session::forget('impersonated_by');
        Session::regenerate();
        self::$user = null;
    }

    /**
     * Find the user for a provider identity, or create one on first login (FR-A2).
     * Abstracted by provider so Facebook/Apple can be added later.
     */
    public static function findOrCreateFromIdentity(string $provider, string $uid, string $email, string $name, ?string $avatar): array
    {
        return DB::transaction(function () use ($provider, $uid, $email, $name, $avatar) {
            $ident = DB::one('SELECT user_id FROM auth_identities WHERE provider = ? AND provider_uid = ?', [$provider, $uid]);
            if ($ident) {
                $u = DB::one('SELECT * FROM users WHERE id = ?', [$ident['user_id']]);
            } else {
                $u = DB::one('SELECT * FROM users WHERE email = ?', [$email]);
                if (!$u) {
                    $id = DB::insert('users', ['email' => $email, 'name' => $name, 'avatar_url' => $avatar]);
                    $u = DB::one('SELECT * FROM users WHERE id = ?', [$id]);
                    $u['_new'] = true;
                }
                DB::insert('auth_identities', ['user_id' => $u['id'], 'provider' => $provider, 'provider_uid' => $uid]);
            }
            if ($avatar && $u['avatar_url'] !== $avatar) {
                DB::update('users', ['avatar_url' => $avatar], ['id' => $u['id']]);
            }
            return $u;
        });
    }

    // ------------------------------------------------ admins

    public static function admin(): ?array
    {
        if (self::$admin !== null) {
            return self::$admin;
        }
        $id = Session::get('admin_id');
        if (!$id) {
            return null;
        }
        $a = DB::one("SELECT * FROM admins WHERE id = ? AND status = 'active'", [$id]);
        return self::$admin = $a ?: null;
    }

    public static function requireAdmin(bool $write = false): array
    {
        $a = self::admin();
        if (!$a) {
            if (wants_json()) {
                json_response(['error' => 'Admin sign-in required.'], 401);
            }
            redirect('/admin/login');
        }
        if ($write && $a['role'] !== 'super') {
            abort(403, 'Your admin role is read-only.');
        }
        return $a;
    }

    public static function loginAdmin(int $adminId): void
    {
        Session::regenerate();
        Session::set('admin_id', $adminId);
        DB::update('admins', ['last_login_at' => now_sql()], ['id' => $adminId]);
    }

    public static function logoutAdmin(): void
    {
        Session::forget('admin_id');
        Session::regenerate();
        self::$admin = null;
    }
}
