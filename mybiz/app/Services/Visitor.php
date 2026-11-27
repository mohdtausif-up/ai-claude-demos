<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Visitor identity for likes, reviews and fanwall: an anonymous cookie token, optionally upgraded by
 * signing in with Google (V01). Visitor identities never grant owner/CMS access.
 */
final class Visitor
{
    private const COOKIE = 'bp_vid';

    public static function current(bool $create = true): ?array
    {
        $token = $_COOKIE[self::COOKIE] ?? '';
        if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
            $v = DB::one('SELECT * FROM visitors WHERE token = ?', [$token]);
            if ($v) {
                return $v;
            }
        }
        if (!$create) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $id = DB::insert('visitors', ['provider' => 'anon', 'token' => $token]);
        self::setCookie($token);
        return ['id' => $id, 'token' => $token, 'provider' => 'anon', 'provider_uid' => null, 'display_name' => '', 'email' => null, 'avatar_url' => null];
    }

    public static function isVerified(?array $v): bool
    {
        return $v !== null && in_array($v['provider'], ['google', 'dev'], true);
    }

    /** Sign in a visitor through an identity provider; returns the visitor row and sets the cookie. */
    public static function signIn(string $provider, string $uid, string $name, ?string $email, ?string $avatar): array
    {
        $v = DB::one('SELECT * FROM visitors WHERE provider = ? AND provider_uid = ?', [$provider, $uid]);
        if ($v) {
            DB::update('visitors', ['display_name' => mb_substr($name, 0, 100), 'email' => $email, 'avatar_url' => $avatar], ['id' => $v['id']]);
        } else {
            $token = bin2hex(random_bytes(32));
            $id = DB::insert('visitors', ['provider' => $provider, 'provider_uid' => $uid, 'token' => $token,
                'display_name' => mb_substr($name, 0, 100), 'email' => $email, 'avatar_url' => $avatar]);
            $v = DB::one('SELECT * FROM visitors WHERE id = ?', [$id]);
        }
        self::setCookie($v['token']);
        return $v;
    }

    public static function signOut(): void
    {
        setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }

    private static function setCookie(string $token): void
    {
        setcookie(self::COOKIE, $token, [
            'expires' => time() + 86400 * 365 * 2, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
}
