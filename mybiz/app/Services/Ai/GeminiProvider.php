<?php
declare(strict_types=1);

namespace App\Services\Ai;

use RuntimeException;

/**
 * Google Gemini API (prod). Key from GEMINI_API_KEY, sent only in the x-goog-api-key header
 * (never in the URL, logs or payloads). Model from GEMINI_MODEL, timeout from GEMINI_TIMEOUT.
 */
final class GeminiProvider implements Provider
{
    public const DEFAULT_MODEL = 'gemini-2.5-flash';
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = self::DEFAULT_MODEL,
        private readonly int $timeout = 20,
        private readonly ?HttpTransport $transport = null,
    ) {
    }

    public function key(): string
    {
        return 'gemini';
    }

    /** Pure: JSON body for generateContent. */
    public static function buildPayload(string $system, string $user, int $maxTokens): array
    {
        return [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
            'generationConfig' => ['maxOutputTokens' => max(16, min(1024, $maxTokens)), 'temperature' => 0.6],
        ];
    }

    /** Pure: endpoint for a model id; the id is restricted to safe characters. */
    public static function endpoint(string $model): string
    {
        $m = preg_match('/^[A-Za-z0-9._-]{1,80}$/', $model) ? $model : self::DEFAULT_MODEL;
        return sprintf(self::ENDPOINT, $m);
    }

    /** Pure: static headers. The key is passed in only at send time. */
    public static function headers(string $apiKey): array
    {
        return ['content-type: application/json', 'x-goog-api-key: ' . $apiKey];
    }

    /** Pure: extract text from a generateContent response. Throws on errors, safety blocks or empty output. */
    public static function parseResponse(int $code, string $raw): string
    {
        $data = json_decode($raw, true);
        if ($code !== 200 || !is_array($data)) {
            error_log("ai gemini http $code");
            throw new RuntimeException('The AI service could not complete the request. Please try again shortly.');
        }
        $text = '';
        foreach ((array)($data['candidates'][0]['content']['parts'] ?? []) as $part) {
            $text .= (string)($part['text'] ?? '');
        }
        if (trim($text) === '') {
            throw new RuntimeException('The AI service returned an empty draft. Please try again.');
        }
        return $text;
    }

    public function complete(string $system, string $user, int $maxTokens): string
    {
        if ($this->apiKey === '') {
            throw new AiException('The AI assistant is not available right now. Please try again later.', 503);
        }
        $body = json_encode(self::buildPayload($system, $user, $maxTokens), JSON_UNESCAPED_UNICODE);
        $t = $this->transport ?? new CurlTransport();
        $res = $t->post(self::endpoint($this->model), self::headers($this->apiKey), (string)$body, 3, max(5, $this->timeout));
        return self::parseResponse((int)$res['code'], (string)$res['body']);
    }
}
