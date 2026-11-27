<?php
declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function verify(): bool
    {
        $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        return is_string($sent) && $sent !== '' && hash_equals(self::token(), $sent);
    }

    /** Abort with 403 when the token is missing/invalid. */
    public static function check(): void
    {
        if (!self::verify()) {
            if (wants_json()) {
                json_response(['error' => 'Session expired, please reload the page.'], 403);
            }
            http_response_code(403);
            echo 'Session expired. Please go back and reload the page.';
            exit;
        }
    }
}
