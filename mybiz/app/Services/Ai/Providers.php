<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Chooses the text provider from configuration.
 *   AI_PROVIDER=ollama|gemini|template   (explicit)
 *   unset: APP_ENV=local → ollama (dev), anything else → gemini (prod)
 * Missing configuration never causes a 500: status() reports it and make() raises AiException(503).
 */
final class Providers
{
    public const NAMES = ['ollama', 'gemini', 'template'];

    /** @param callable|null $env fn(string $key, string $default): string; defaults to env() */
    public static function name(?callable $env = null): string
    {
        $env ??= self::defaultEnv();
        $v = strtolower(trim($env('AI_PROVIDER', '')));
        if ($v === '') {
            return strtolower($env('APP_ENV', 'production')) === 'local' ? 'ollama' : 'gemini';
        }
        return $v;
    }

    /** @return array{provider:string, configured:bool, reason:string} never contains secrets */
    public static function status(?callable $env = null): array
    {
        $env ??= self::defaultEnv();
        $name = self::name($env);
        if (!in_array($name, self::NAMES, true)) {
            return ['provider' => $name, 'configured' => false, 'reason' => 'AI_PROVIDER must be ollama, gemini or template.'];
        }
        if ($name === 'gemini' && trim($env('GEMINI_API_KEY', '')) === '') {
            return ['provider' => $name, 'configured' => false, 'reason' => 'GEMINI_API_KEY is not set.'];
        }
        return ['provider' => $name, 'configured' => true, 'reason' => ''];
    }

    /** @throws AiException 503 when the configured provider cannot be used */
    public static function make(?callable $env = null, ?HttpTransport $transport = null): Provider
    {
        $env ??= self::defaultEnv();
        $st = self::status($env);
        if (!$st['configured']) {
            error_log('ai not configured: ' . $st['reason']);
            throw new AiException('The AI assistant is not available right now. Please try again later.', 503);
        }
        return match ($st['provider']) {
            'ollama' => new OllamaProvider(
                rtrim($env('OLLAMA_URL', OllamaProvider::DEFAULT_URL), '/'),
                $env('OLLAMA_MODEL', OllamaProvider::DEFAULT_MODEL),
                (int)$env('OLLAMA_TIMEOUT', '60'),
                $transport,
            ),
            'gemini' => new GeminiProvider(
                $env('GEMINI_API_KEY', ''),
                $env('GEMINI_MODEL', GeminiProvider::DEFAULT_MODEL),
                (int)$env('GEMINI_TIMEOUT', '20'),
                $transport,
            ),
            default => new TemplateProvider(),
        };
    }

    private static function defaultEnv(): callable
    {
        return static fn (string $k, string $d): string => (string)env($k, $d);
    }
}
