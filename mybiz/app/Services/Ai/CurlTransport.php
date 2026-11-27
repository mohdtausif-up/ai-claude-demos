<?php
declare(strict_types=1);

namespace App\Services\Ai;

use RuntimeException;

/** Production transport (curl). Never logs URLs with keys, headers or bodies. */
final class CurlTransport implements HttpTransport
{
    public function post(string $url, array $headers, string $body, int $connectTimeout, int $timeout): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            // Only curl's short message; the URL and headers (which carry the key) are never logged.
            error_log('ai transport failure' . ($err !== '' ? ': ' . substr($err, 0, 80) : ''));
            throw new RuntimeException('The AI service is unreachable. Please try again shortly.');
        }
        return ['code' => $code, 'body' => (string)$raw];
    }
}
