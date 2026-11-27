<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Session;
use RuntimeException;

/** Google OAuth 2.0 Authorization Code flow with state + PKCE; ID token verified server-side. */
final class GoogleOAuth
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const TOKENINFO_URL = 'https://oauth2.googleapis.com/tokeninfo';

    public static function configured(): bool
    {
        return (bool)AppSettings::get('google_client_id', 'GOOGLE_CLIENT_ID') && (bool)AppSettings::secret('google_client_secret', 'GOOGLE_CLIENT_SECRET');
    }

    public static function authUrl(): string
    {
        $state = bin2hex(random_bytes(16));
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        Session::set('oauth_state', $state);
        Session::set('oauth_verifier', $verifier);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => AppSettings::get('google_client_id', 'GOOGLE_CLIENT_ID'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);
    }

    /** @return array{uid:string,email:string,name:string,avatar:?string} */
    public static function handleCallback(string $code, string $state): array
    {
        $expected = (string)Session::get('oauth_state', '');
        $verifier = (string)Session::get('oauth_verifier', '');
        Session::forget('oauth_state');
        Session::forget('oauth_verifier');
        if ($expected === '' || !hash_equals($expected, $state)) {
            throw new RuntimeException('Invalid OAuth state.');
        }
        $token = self::post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => AppSettings::get('google_client_id', 'GOOGLE_CLIENT_ID'),
            'client_secret' => AppSettings::secret('google_client_secret', 'GOOGLE_CLIENT_SECRET'),
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
            'code_verifier' => $verifier,
        ]);
        if (empty($token['id_token'])) {
            throw new RuntimeException('No ID token returned by Google.');
        }
        $info = self::get(self::TOKENINFO_URL . '?id_token=' . urlencode($token['id_token']));
        $validIss = in_array($info['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true);
        if (!$validIss || ($info['aud'] ?? '') !== AppSettings::get('google_client_id', 'GOOGLE_CLIENT_ID') || (int)($info['exp'] ?? 0) < time()) {
            throw new RuntimeException('ID token verification failed.');
        }
        if (($info['email_verified'] ?? 'false') !== 'true' && ($info['email_verified'] ?? false) !== true) {
            throw new RuntimeException('Google account email is not verified.');
        }
        return [
            'uid' => (string)$info['sub'],
            'email' => strtolower((string)$info['email']),
            'name' => (string)($info['name'] ?? ''),
            'avatar' => $info['picture'] ?? null,
        ];
    }

    private static function redirectUri(): string
    {
        return (string)env('GOOGLE_REDIRECT_URI', app_url('/auth/google/callback'));
    }

    private static function post(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        return self::decode($ch);
    }

    private static function get(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        return self::decode($ch);
    }

    private static function decode(\CurlHandle $ch): array
    {
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($code !== 200 || !is_array($data)) {
            throw new RuntimeException('Google request failed (HTTP ' . $code . ').');
        }
        return $data;
    }
}
