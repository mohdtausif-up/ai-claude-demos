<?php
declare(strict_types=1);

namespace App\Services\SocialLogin;

use App\Core\DB;
use RuntimeException;

/** A user-safe failure (shown on the login page). Anything else is logged and shown generically. */
final class SocialLoginException extends RuntimeException
{
}

/**
 * Facebook, Apple and Microsoft sign-in (owners and visitors), alongside Google.
 *
 * Flow: Authorization Code + PKCE. The state parameter is a sealed (AES-256-GCM) payload holding the
 * provider, purpose, PKCE verifier, nonce and expiry, so the callback needs no session cookie. This matters
 * for Apple, whose callback is a cross-site POST that would not carry a SameSite=Lax session cookie.
 *
 * Account linking (owners) never trusts an unverified email: see decideLink().
 */
final class SocialLogin
{
    public const PROVIDERS = ['facebook' => 'Facebook', 'apple' => 'Apple', 'microsoft' => 'Microsoft'];
    private const STATE_TTL = 600;

    /** Test seam: callable(string $method, string $url, ?array $form, array $headers): array{code:int, body:string} */
    public static $transport = null;

    // ------------------------------------------------------------------ configuration

    public static function enabledProviders(): array
    {
        return array_values(array_filter(array_keys(self::PROVIDERS), fn($p) => self::configured($p)));
    }

    public static function configured(string $p): bool
    {
        return match ($p) {
            'facebook' => self::cfg('facebook.app_id') !== '' && self::cfg('facebook.app_secret', true) !== '',
            'apple' => self::cfg('apple.client_id') !== '' && (
                self::cfg('apple.client_secret', true) !== ''
                || (self::cfg('apple.team_id') !== '' && self::cfg('apple.key_id') !== '' && self::cfg('apple.private_key', true) !== '')
            ),
            'microsoft' => self::cfg('microsoft.client_id') !== '' && self::cfg('microsoft.client_secret', true) !== '',
            default => false,
        };
    }

    /** Reads AppSettings (admin-managed) when available, otherwise the environment. */
    private static function cfg(string $key, bool $secret = false): string
    {
        $env = match ($key) {
            'facebook.app_id' => 'FACEBOOK_APP_ID', 'facebook.app_secret' => 'FACEBOOK_APP_SECRET',
            'apple.client_id' => 'APPLE_CLIENT_ID', 'apple.client_secret' => 'APPLE_CLIENT_SECRET',
            'apple.team_id' => 'APPLE_TEAM_ID', 'apple.key_id' => 'APPLE_KEY_ID', 'apple.private_key' => 'APPLE_PRIVATE_KEY',
            'microsoft.client_id' => 'MICROSOFT_CLIENT_ID', 'microsoft.client_secret' => 'MICROSOFT_CLIENT_SECRET',
            'microsoft.tenant' => 'MICROSOFT_TENANT',
            default => '',
        };
        $setting = 'oauth.' . $key;
        if (class_exists(\App\Services\AppSettings::class)) {
            $v = $secret
                ? \App\Services\AppSettings::secret($setting, $env)
                : \App\Services\AppSettings::get($setting, $env);
            return trim((string)$v);
        }
        return trim((string)env($env, ''));
    }

    private static function tenant(): string
    {
        $t = self::cfg('microsoft.tenant');
        return preg_match('/^[A-Za-z0-9.\-]{1,80}$/', $t) ? $t : 'common';
    }

    private static function fbVersion(): string
    {
        $v = (string)env('FB_GRAPH_VERSION', 'v21.0');
        return preg_match('/^v\d+\.\d+$/', $v) ? $v : 'v21.0';
    }

    public static function redirectUri(string $p): string
    {
        return app_url('/auth/social/' . $p . '/callback');
    }

    // ------------------------------------------------------------------ start

    /** Authorization URL for a provider. $purpose is 'owner' or 'visitor'. */
    public static function authUrl(string $p, string $purpose, string $slug = ''): string
    {
        if (!isset(self::PROVIDERS[$p]) || !self::configured($p)) {
            throw new SocialLoginException('This sign-in option is not available.');
        }
        $verifier = Jwt::b64urlEncode(random_bytes(48));
        $nonce = bin2hex(random_bytes(16));
        $state = self::sealState([
            'p' => $p, 'purpose' => $purpose, 'slug' => $slug, 'v' => $verifier, 'n' => $nonce, 'exp' => time() + self::STATE_TTL,
        ]);
        $challenge = self::challenge($verifier);
        $common = [
            'client_id' => $p === 'apple' ? self::cfg('apple.client_id') : self::cfg($p . '.client_id'),
            'redirect_uri' => self::redirectUri($p),
            'response_type' => 'code',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ];
        if ($p === 'facebook') {
            $common['client_id'] = self::cfg('facebook.app_id');
            $url = 'https://www.facebook.com/' . self::fbVersion() . '/dialog/oauth';
            $params = $common + ['scope' => 'email,public_profile'];
        } elseif ($p === 'apple') {
            $url = 'https://appleid.apple.com/auth/authorize';
            // form_post is required when name/email are requested; the callback therefore accepts POST.
            $params = $common + ['response_mode' => 'form_post', 'scope' => 'name email', 'nonce' => $nonce];
        } else {
            $url = 'https://login.microsoftonline.com/' . self::tenant() . '/oauth2/v2.0/authorize';
            $params = $common + ['response_mode' => 'query', 'scope' => 'openid email profile', 'nonce' => $nonce, 'prompt' => 'select_account'];
        }
        return $url . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    // ------------------------------------------------------------------ callback

    /**
     * Completes the flow. Returns a normalised identity:
     * ['provider','subject','email','email_verified','name','avatar','purpose','slug'].
     * @throws SocialLoginException with a user-safe message, or RuntimeException for internal failures.
     */
    public static function complete(string $p, array $params): array
    {
        if (!isset(self::PROVIDERS[$p]) || !self::configured($p)) {
            throw new SocialLoginException('This sign-in option is not available.');
        }
        if (isset($params['error'])) {
            throw new SocialLoginException('Sign-in was cancelled.');
        }
        $st = self::openState((string)($params['state'] ?? ''));
        if (($st['p'] ?? '') !== $p) {
            throw new RuntimeException('OAuth state is for another provider.');
        }
        $code = (string)($params['code'] ?? '');
        if ($code === '' || strlen($code) > 2048) {
            throw new RuntimeException('Missing authorization code.');
        }
        $verifier = (string)$st['v'];

        if ($p === 'facebook') {
            $token = self::httpJson('POST', 'https://graph.facebook.com/' . self::fbVersion() . '/oauth/access_token', [
                'client_id' => self::cfg('facebook.app_id'),
                'client_secret' => self::cfg('facebook.app_secret', true),
                'redirect_uri' => self::redirectUri($p),
                'code' => $code,
                'code_verifier' => $verifier,
            ]);
            $access = (string)($token['access_token'] ?? '');
            if ($access === '') {
                throw new RuntimeException('Facebook returned no access token.');
            }
            $proof = hash_hmac('sha256', $access, self::cfg('facebook.app_secret', true));
            $me = self::httpJson('GET', 'https://graph.facebook.com/' . self::fbVersion() . '/me?'
                . http_build_query(['fields' => 'id,name,email,picture.type(large)', 'appsecret_proof' => $proof]), null, ['Authorization: Bearer ' . $access]);
            if (($me['id'] ?? '') === '') {
                throw new RuntimeException('Facebook profile has no id.');
            }
            return [
                'provider' => 'facebook', 'subject' => (string)$me['id'],
                'email' => strtolower(trim((string)($me['email'] ?? ''))),
                // Facebook does not assert email verification, so the email never links to an existing account.
                'email_verified' => false,
                'name' => mb_substr((string)($me['name'] ?? ''), 0, 120),
                'avatar' => isset($me['picture']['data']['url']) ? (string)$me['picture']['data']['url'] : null,
                'purpose' => $st['purpose'], 'slug' => $st['slug'],
            ];
        }

        if ($p === 'apple') {
            $clientId = self::cfg('apple.client_id');
            $secret = self::cfg('apple.client_secret', true);
            if ($secret === '') {
                $secret = Jwt::appleClientSecret(
                    self::cfg('apple.team_id'), self::cfg('apple.key_id'), $clientId,
                    str_replace('\n', "\n", self::cfg('apple.private_key', true))
                );
            }
            $token = self::httpJson('POST', 'https://appleid.apple.com/auth/token', [
                'client_id' => $clientId, 'client_secret' => $secret, 'code' => $code,
                'grant_type' => 'authorization_code', 'redirect_uri' => self::redirectUri($p), 'code_verifier' => $verifier,
            ]);
            $claims = Jwt::verifyIdToken(
                (string)($token['id_token'] ?? ''),
                'https://appleid.apple.com/auth/keys',
                $clientId,
                fn(string $iss) => $iss === 'https://appleid.apple.com',
                (string)$st['n']
            );
            $name = '';
            if (isset($params['user']) && is_string($params['user'])) {
                // Apple sends the name only on first authorisation, as a JSON "user" field.
                $u = json_decode($params['user'], true);
                if (is_array($u)) {
                    $name = trim(($u['name']['firstName'] ?? '') . ' ' . ($u['name']['lastName'] ?? ''));
                }
            }
            return [
                'provider' => 'apple', 'subject' => (string)$claims['sub'],
                'email' => strtolower(trim((string)($claims['email'] ?? ''))),
                'email_verified' => in_array($claims['email_verified'] ?? false, [true, 'true'], true),
                'name' => mb_substr($name, 0, 120), 'avatar' => null,
                'purpose' => $st['purpose'], 'slug' => $st['slug'],
            ];
        }

        // Microsoft (OpenID Connect, confidential client)
        $tenant = self::tenant();
        $token = self::httpJson('POST', 'https://login.microsoftonline.com/' . $tenant . '/oauth2/v2.0/token', [
            'client_id' => self::cfg('microsoft.client_id'),
            'client_secret' => self::cfg('microsoft.client_secret', true),
            'code' => $code, 'grant_type' => 'authorization_code',
            'redirect_uri' => self::redirectUri($p), 'code_verifier' => $verifier, 'scope' => 'openid email profile',
        ]);
        $claims = Jwt::verifyIdToken(
            (string)($token['id_token'] ?? ''),
            'https://login.microsoftonline.com/' . $tenant . '/discovery/v2.0/keys',
            self::cfg('microsoft.client_id'),
            function (string $iss, array $c) use ($tenant): bool {
                $tid = (string)($c['tid'] ?? '');
                if ($tid === '' || $iss !== 'https://login.microsoftonline.com/' . $tid . '/v2.0') {
                    return false;
                }
                // Multi-tenant endpoints accept any tenant; a specific tenant must match its own tid.
                return in_array($tenant, ['common', 'organizations', 'consumers'], true) || $tenant === $tid;
            },
            (string)$st['n']
        );
        return [
            'provider' => 'microsoft', 'subject' => (string)$claims['sub'],
            'email' => strtolower(trim((string)($claims['email'] ?? ''))),
            'email_verified' => ($claims['email_verified'] ?? false) === true || ($claims['xms_edov'] ?? false) === true,
            'name' => mb_substr((string)($claims['name'] ?? ''), 0, 120), 'avatar' => null,
            'purpose' => $st['purpose'], 'slug' => $st['slug'],
        ];
    }

    // ------------------------------------------------------------------ account linking

    /**
     * Owner account decision. Pure, so the rules are unit-tested.
     * - known (provider, subject): sign into that account.
     * - provider email is verified and an account has it: link the identity to that account.
     * - provider email is not verified and an account has it: refuse (prevents account takeover).
     * - no account with that email: create one.
     */
    public static function decideLink(bool $identityExists, bool $hasEmail, bool $emailVerified, bool $emailUserExists): string
    {
        if ($identityExists) {
            return 'use_identity';
        }
        if (!$hasEmail) {
            return 'reject_no_email';
        }
        if ($emailUserExists) {
            return $emailVerified ? 'link_existing' : 'reject_unverified_email_in_use';
        }
        return 'create';
    }

    /** Resolves an owner user row for a verified social identity. Returns the user with '_new' when created. */
    public static function resolveOwner(array $id): array
    {
        $provider = (string)$id['provider'];
        $subject = (string)$id['subject'];
        $email = (string)$id['email'];
        $ident = DB::one('SELECT user_id FROM user_identities WHERE provider = ? AND subject = ?', [$provider, $subject]);
        $byEmail = $email !== '' ? DB::one('SELECT * FROM users WHERE email = ?', [$email]) : null;
        $decision = self::decideLink($ident !== null, $email !== '', (bool)$id['email_verified'], $byEmail !== null);

        return DB::transaction(function () use ($decision, $ident, $byEmail, $id, $provider, $subject, $email) {
            switch ($decision) {
                case 'use_identity':
                    $u = DB::one('SELECT * FROM users WHERE id = ?', [$ident['user_id']]);
                    DB::update('user_identities', ['last_login_at' => now_sql()], ['provider' => $provider, 'subject' => $subject]);
                    break;
                case 'link_existing':
                    $u = $byEmail;
                    DB::insert('user_identities', ['user_id' => $u['id'], 'provider' => $provider, 'subject' => $subject, 'email_at_link' => $email, 'last_login_at' => now_sql()]);
                    break;
                case 'create':
                    try {
                        $newId = DB::insert('users', ['email' => $email, 'name' => (string)$id['name'], 'avatar_url' => $id['avatar'] ?: null]);
                    } catch (\PDOException $e) {
                        // A concurrent sign-up took the address; treat as an email conflict.
                        throw new SocialLoginException(self::MSG['email_in_use']);
                    }
                    DB::insert('user_identities', ['user_id' => $newId, 'provider' => $provider, 'subject' => $subject, 'email_at_link' => $email, 'last_login_at' => now_sql()]);
                    $u = DB::one('SELECT * FROM users WHERE id = ?', [$newId]);
                    $u['_new'] = true;
                    break;
                case 'reject_no_email':
                    throw new SocialLoginException(self::MSG['no_email']);
                case 'reject_unverified_email_in_use':
                    throw new SocialLoginException(self::MSG['email_in_use']);
                default:
                    throw new RuntimeException('Unknown link decision.');
            }
            return $u;
        });
    }

    public const MSG = [
        'no_email' => 'That account did not share an email address. Please use another sign-in option.',
        'email_in_use' => 'An account already exists with this email. Sign in with the method you used before.',
    ];

    // ------------------------------------------------------------------ state

    private static function key(): string
    {
        $appKey = (string)env('APP_KEY', '');
        if (strlen($appKey) < 16) {
            throw new RuntimeException('APP_KEY must be set (16+ characters).');
        }
        return hash('sha256', 'oauth-state-v1|' . $appKey, true);
    }

    private static function challenge(string $verifier): string
    {
        return Jwt::b64urlEncode(hash('sha256', $verifier, true));
    }

    public static function sealState(array $payload): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt((string)json_encode($payload), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ct === false) {
            throw new RuntimeException('State sealing failed.');
        }
        return Jwt::b64urlEncode('v1' . $iv . $tag . $ct);
    }

    /** @return array<string,mixed> @throws RuntimeException when tampered, malformed or expired */
    public static function openState(string $state): array
    {
        if ($state === '' || strlen($state) > 2048) {
            throw new RuntimeException('Missing OAuth state.');
        }
        $raw = Jwt::b64urlDecode($state);
        if (strlen($raw) < 2 + 12 + 16 + 1 || !str_starts_with($raw, 'v1')) {
            throw new RuntimeException('Invalid OAuth state.');
        }
        $plain = openssl_decrypt(substr($raw, 30), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 2, 12), substr($raw, 14, 16));
        $data = $plain === false ? null : json_decode($plain, true);
        if (!is_array($data) || (int)($data['exp'] ?? 0) < time()) {
            throw new RuntimeException('OAuth state is invalid or expired.');
        }
        return $data;
    }

    // ------------------------------------------------------------------ HTTP

    /** @return array decoded JSON; throws RuntimeException without leaking the response body. */
    public static function httpJson(string $method, string $url, ?array $form = null, array $headers = []): array
    {
        $res = self::http($method, $url, $form, $headers);
        $data = json_decode($res['body'], true);
        if ($res['code'] < 200 || $res['code'] >= 300 || !is_array($data)) {
            throw new RuntimeException('Provider request failed (HTTP ' . $res['code'] . ').');
        }
        return $data;
    }

    /** @return array{code:int, body:string} */
    public static function http(string $method, string $url, ?array $form = null, array $headers = []): array
    {
        if (self::$transport !== null) {
            return (self::$transport)($method, $url, $form, $headers);
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($form ?? []);
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return ['code' => $code, 'body' => is_string($body) ? $body : ''];
    }
}
