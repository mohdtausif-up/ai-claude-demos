<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    private const IDLE_SECONDS = 60 * 60 * 24 * 7; // 7 days idle expiry

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('bizpage_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        $now = time();
        if (isset($_SESSION['_last']) && $now - $_SESSION['_last'] > self::IDLE_SECONDS) {
            session_unset();
            session_regenerate_id(true);
        }
        $_SESSION['_last'] = $now;
    }

    public static function get(string $k, mixed $default = null): mixed { return $_SESSION[$k] ?? $default; }
    public static function set(string $k, mixed $v): void { $_SESSION[$k] = $v; }
    public static function forget(string $k): void { unset($_SESSION[$k]); }

    public static function regenerate(): void { session_regenerate_id(true); }

    public static function flash(string $k, ?string $msg = null): ?string
    {
        if ($msg !== null) {
            $_SESSION['_flash'][$k] = $msg;
            return null;
        }
        $v = $_SESSION['_flash'][$k] ?? null;
        unset($_SESSION['_flash'][$k]);
        return $v;
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }
}
