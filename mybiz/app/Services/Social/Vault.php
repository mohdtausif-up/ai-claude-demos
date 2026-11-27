<?php
declare(strict_types=1);

namespace App\Services\Social;

use RuntimeException;

/**
 * AES-256-GCM encryption for third-party secrets at rest (e.g. Page access tokens).
 * Key = SHA-256 of APP_KEY with a purpose prefix, so the same APP_KEY never doubles as another HMAC key.
 * Blob format (base64): "v1" | iv(12) | tag(16) | ciphertext.
 */
final class Vault
{
    private const CIPHER = 'aes-256-gcm';

    private static function key(): string
    {
        $appKey = (string)env('APP_KEY', '');
        if (strlen($appKey) < 16) {
            throw new RuntimeException('APP_KEY must be set (16+ characters) before storing third-party secrets.');
        }
        return hash('sha256', 'vault-v1|' . $appKey, true);
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ct === false) {
            throw new RuntimeException('Encryption failed.');
        }
        return base64_encode('v1' . $iv . $tag . $ct);
    }

    /** Returns null when the blob is malformed, was tampered with, or the key changed. Never throws on bad data. */
    public static function decrypt(string $blob): ?string
    {
        $raw = base64_decode($blob, true);
        if ($raw === false || strlen($raw) < 2 + 12 + 16 + 1 || !str_starts_with($raw, 'v1')) {
            return null;
        }
        $iv = substr($raw, 2, 12);
        $tag = substr($raw, 14, 16);
        $ct = substr($raw, 30);
        $plain = openssl_decrypt($ct, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? null : $plain;
    }
}
