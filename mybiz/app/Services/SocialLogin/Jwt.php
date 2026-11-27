<?php
declare(strict_types=1);

namespace App\Services\SocialLogin;

use RuntimeException;

/**
 * Minimal JWT tooling for OIDC providers (Apple, Microsoft) and Apple's ES256 client secret.
 * Only RS256 ID tokens are accepted; "none" and every other algorithm are rejected.
 */
final class Jwt
{
    /** Test seam: url => ['keys' => [...]] to avoid network. */
    public static array $keysOverride = [];

    private const JWKS_TTL = 21600; // 6 h

    public static function b64urlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function b64urlDecode(string $s): string
    {
        $pad = strlen($s) % 4;
        $raw = base64_decode(strtr($s, '-_', '+/') . ($pad ? str_repeat('=', 4 - $pad) : ''), true);
        if ($raw === false) {
            throw new RuntimeException('Invalid base64url.');
        }
        return $raw;
    }

    /**
     * Verify an RS256 ID token and its claims.
     * $issuerOk receives (iss, claims) and returns bool, so tenant rules (Microsoft) can live with the caller.
     */
    public static function verifyIdToken(
        string $jwt,
        string $jwksUrl,
        string $audience,
        callable $issuerOk,
        string $nonce = '',
        ?int $now = null
    ): array {
        $now ??= time();
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new RuntimeException('Malformed ID token.');
        }
        [$h64, $p64, $s64] = $parts;
        $header = json_decode(self::b64urlDecode($h64), true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'RS256' || !is_string($header['kid'] ?? null)) {
            throw new RuntimeException('Unsupported ID token header.');
        }
        $key = self::findKey($jwksUrl, $header['kid']);
        if ($key === null) {
            throw new RuntimeException('Unknown signing key.');
        }
        $pem = self::rsaPem((string)($key['n'] ?? ''), (string)($key['e'] ?? ''));
        $ok = openssl_verify($h64 . '.' . $p64, self::b64urlDecode($s64), $pem, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new RuntimeException('ID token signature is invalid.');
        }
        $claims = json_decode(self::b64urlDecode($p64), true);
        if (!is_array($claims)) {
            throw new RuntimeException('Malformed ID token claims.');
        }
        if (!$issuerOk((string)($claims['iss'] ?? ''), $claims)) {
            throw new RuntimeException('ID token issuer is not accepted.');
        }
        $aud = $claims['aud'] ?? null;
        $audOk = is_array($aud) ? in_array($audience, $aud, true) : $aud === $audience;
        if (!$audOk) {
            throw new RuntimeException('ID token audience mismatch.');
        }
        if ((int)($claims['exp'] ?? 0) < $now - 60) {
            throw new RuntimeException('ID token expired.');
        }
        if (isset($claims['iat']) && (int)$claims['iat'] > $now + 300) {
            throw new RuntimeException('ID token issued in the future.');
        }
        if ($nonce !== '' && !hash_equals($nonce, (string)($claims['nonce'] ?? ''))) {
            throw new RuntimeException('ID token nonce mismatch.');
        }
        if (!is_string($claims['sub'] ?? null) || $claims['sub'] === '') {
            throw new RuntimeException('ID token has no subject.');
        }
        return $claims;
    }

    /** @return array<string,mixed>|null */
    private static function findKey(string $url, string $kid): ?array
    {
        foreach ([false, true] as $refresh) {
            foreach (self::jwks($url, $refresh) as $k) {
                if (is_array($k) && ($k['kid'] ?? null) === $kid && ($k['kty'] ?? '') === 'RSA') {
                    return $k;
                }
            }
        }
        return null;
    }

    /** @return list<array> JWKS keys, cached on disk for six hours. */
    public static function jwks(string $url, bool $refresh = false): array
    {
        if (isset(self::$keysOverride[$url])) {
            return self::$keysOverride[$url]['keys'];
        }
        $file = STORAGE_PATH . '/cache/jwks/' . sha1($url) . '.json';
        if (!$refresh && is_file($file) && filemtime($file) > time() - self::JWKS_TTL) {
            $cached = json_decode((string)file_get_contents($file), true);
            if (is_array($cached['keys'] ?? null)) {
                return $cached['keys'];
            }
        }
        $body = SocialLogin::httpJson('GET', $url);
        $keys = is_array($body['keys'] ?? null) ? array_values($body['keys']) : [];
        if ($keys === []) {
            throw new RuntimeException('Provider returned no signing keys.');
        }
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        @file_put_contents($file, json_encode(['keys' => $keys]), LOCK_EX);
        return $keys;
    }

    /** RSA public key (JWK n/e) to PEM SubjectPublicKeyInfo. */
    public static function rsaPem(string $nB64, string $eB64): string
    {
        if ($nB64 === '' || $eB64 === '') {
            throw new RuntimeException('Incomplete RSA key.');
        }
        $n = self::b64urlDecode($nB64);
        $e = self::b64urlDecode($eB64);
        if ($n === '' || $e === '') {
            throw new RuntimeException('Incomplete RSA key.');
        }
        if (ord($n[0]) & 0x80) {
            $n = "\x00" . $n;
        }
        if (ord($e[0]) & 0x80) {
            $e = "\x00" . $e;
        }
        $rsaPublicKey = self::asn1(0x30, self::asn1(0x02, $n) . self::asn1(0x02, $e));
        $algId = self::asn1(0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01" . "\x05\x00");
        $spki = self::asn1(0x30, $algId . self::asn1(0x03, "\x00" . $rsaPublicKey));
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    public static function asn1(int $tag, string $content): string
    {
        $len = strlen($content);
        if ($len < 128) {
            $lenBytes = chr($len);
        } else {
            $hex = ltrim(pack('N', $len), "\x00");
            $lenBytes = chr(0x80 | strlen($hex)) . $hex;
        }
        return chr($tag) . $lenBytes . $content;
    }

    /** Apple client secret: a short-lived ES256 JWT signed with the team's .p8 key. */
    public static function appleClientSecret(string $teamId, string $keyId, string $clientId, string $p8Pem, ?int $now = null): string
    {
        $now ??= time();
        $key = openssl_pkey_get_private($p8Pem);
        if ($key === false) {
            throw new RuntimeException('Apple private key could not be read.');
        }
        $head = self::b64urlEncode((string)json_encode(['alg' => 'ES256', 'kid' => $keyId, 'typ' => 'JWT']));
        $body = self::b64urlEncode((string)json_encode([
            'iss' => $teamId, 'iat' => $now, 'exp' => $now + 3600, 'aud' => 'https://appleid.apple.com', 'sub' => $clientId,
        ]));
        $der = '';
        if (!openssl_sign($head . '.' . $body, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Apple client secret signing failed.');
        }
        return $head . '.' . $body . '.' . self::b64urlEncode(self::derToRawEcdsa($der));
    }

    /** DER ECDSA signature (SEQUENCE of two INTEGERs) to 64-byte raw r||s for JWS ES256. */
    public static function derToRawEcdsa(string $der): string
    {
        $pos = 2;
        if (ord($der[1]) & 0x80) {
            $pos += ord($der[1]) & 0x7f;
        }
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            if (($der[$pos] ?? '') !== "\x02") {
                throw new RuntimeException('Bad ECDSA signature.');
            }
            $len = ord($der[$pos + 1]);
            $int = ltrim(substr($der, $pos + 2, $len), "\x00");
            $parts[] = str_pad($int, 32, "\x00", STR_PAD_LEFT);
            $pos += 2 + $len;
        }
        return $parts[0] . $parts[1];
    }

    /** Raw r||s to DER (used to verify ES256 signatures). */
    public static function rawEcdsaToDer(string $raw): string
    {
        $enc = function (string $int): string {
            $int = ltrim($int, "\x00");
            if ($int === '' || (ord($int[0]) & 0x80)) {
                $int = "\x00" . $int;
            }
            return self::asn1(0x02, $int);
        };
        return self::asn1(0x30, $enc(substr($raw, 0, 32)) . $enc(substr($raw, 32, 32)));
    }
}
