<?php
declare(strict_types=1);

namespace App\Services\Ai;

use RuntimeException;

/**
 * Local Ollama server (dev). POST {base}/api/chat, non-streaming.
 * Config: OLLAMA_URL (default http://127.0.0.1:11434), OLLAMA_MODEL (default llama3.2:3b), OLLAMA_TIMEOUT seconds.
 */
final class OllamaProvider implements Provider
{
    public const DEFAULT_MODEL = 'llama3.2:3b';
    public const DEFAULT_URL = 'http://127.0.0.1:11434';

    public function __construct(
        private readonly string $baseUrl = self::DEFAULT_URL,
        private readonly string $model = self::DEFAULT_MODEL,
        private readonly int $timeout = 60,
        private readonly ?HttpTransport $transport = null,
    ) {
    }

    public function key(): string
    {
        return 'ollama';
    }

    /** Pure: JSON body for /api/chat. */
    public static function buildPayload(string $model, string $system, string $user, int $maxTokens): array
    {
        return [
            'model' => $model !== '' ? $model : self::DEFAULT_MODEL,
            'stream' => false,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
            'options' => ['num_predict' => max(16, min(1024, $maxTokens)), 'temperature' => 0.6],
        ];
    }

    /** Pure: extract the assistant text from a /api/chat response. Throws on errors or empty output. */
    public static function parseResponse(int $code, string $raw): string
    {
        $data = json_decode($raw, true);
        if ($code !== 200 || !is_array($data)) {
            error_log("ai ollama http $code");
            throw new RuntimeException('The AI service could not complete the request. Please try again shortly.');
        }
        $text = (string)($data['message']['content'] ?? '');
        if (trim($text) === '') {
            throw new RuntimeException('The AI service returned an empty draft. Please try again.');
        }
        return $text;
    }

    /** Pure: chat endpoint for a base URL. */
    public static function endpoint(string $baseUrl): string
    {
        return rtrim($baseUrl !== '' ? $baseUrl : self::DEFAULT_URL, '/') . '/api/chat';
    }

    public function complete(string $system, string $user, int $maxTokens): string
    {
        $body = json_encode(self::buildPayload($this->model, $system, $user, $maxTokens), JSON_UNESCAPED_UNICODE);
        $t = $this->transport ?? new CurlTransport();
        $res = $t->post(self::endpoint($this->baseUrl), ['content-type: application/json'], (string)$body, 3, max(5, $this->timeout));
        return self::parseResponse((int)$res['code'], (string)$res['body']);
    }
}
