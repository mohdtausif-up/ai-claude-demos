<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Self-hosted, privacy-friendly challenge for public forms (no third-party scripts, works with cached pages).
 * Token = base64(payload).hmac; payload carries a hashed answer and expiry. Tokens are single-use.
 */
final class Captcha
{
    private const TTL = 900;

    public static function issue(): array
    {
        $a = random_int(1, 9);
        $b = random_int(1, 9);
        $payload = base64_encode(jencode(['h' => self::hash((string)($a + $b)), 'e' => time() + self::TTL, 'n' => bin2hex(random_bytes(6))]));
        return ['question' => "What is $a + $b?", 'token' => $payload . '.' . sign('captcha|' . $payload)];
    }

    /** @return bool true when the answer matches, the token is authentic, fresh and unused */
    public static function verify(string $token, string $answer, bool $consume = true): bool
    {
        [$payload, $sig] = array_pad(explode('.', $token, 2), 2, '');
        if ($payload === '' || !hash_equals(sign('captcha|' . $payload), $sig)) {
            return false;
        }
        $data = json_decode((string)base64_decode($payload, true), true);
        if (!is_array($data) || ($data['e'] ?? 0) < time()) {
            return false;
        }
        if (!hash_equals((string)$data['h'], self::hash(trim($answer)))) {
            return false;
        }
        if ($consume) {
            $key = 'captcha-used:' . sha1($payload);
            if (RateLimit::isLocked($key)) {
                return false; // replay
            }
            RateLimit::lock($key, self::TTL);
        }
        return true;
    }

    private static function hash(string $answer): string
    {
        return hash_hmac('sha256', $answer, 'captcha-answer|' . env('APP_KEY', ''));
    }
}
