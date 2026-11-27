<?php
declare(strict_types=1);

use App\Services\Ai\AiException;
use App\Services\Ai\GeminiProvider;
use App\Services\Ai\HttpTransport;
use App\Services\Ai\OllamaProvider;
use App\Services\Ai\Providers;
use App\Services\Ai\TemplateProvider;
use App\Services\Billing;
use App\Services\ContactRequests;

/** Records calls instead of touching the network. */
final class Phase6FakeTransport implements HttpTransport
{
    public array $calls = [];

    public function __construct(private array $responses = [], private ?Throwable $throw = null)
    {
    }

    public function post(string $url, array $headers, string $body, int $connectTimeout, int $timeout): array
    {
        $this->calls[] = ['url' => $url, 'headers' => $headers, 'body' => $body, 'timeout' => $timeout];
        if ($this->throw) {
            throw $this->throw;
        }
        return array_shift($this->responses) ?? ['code' => 500, 'body' => ''];
    }
}

/** Build an env reader from a map (mirrors env($key, $default)). */
function phase6_env(array $vars): callable
{
    return static fn (string $k, string $d = ''): string => (string)($vars[$k] ?? $d);
}

// ---------------------------------------------------------------- provider selection (AI_PROVIDER / APP_ENV)
test('dev defaults to ollama, production defaults to gemini', function () {
    eq('ollama', Providers::name(phase6_env(['APP_ENV' => 'local'])), 'local → ollama');
    eq('gemini', Providers::name(phase6_env(['APP_ENV' => 'production'])), 'production → gemini');
    eq('gemini', Providers::name(phase6_env([])), 'unset env → gemini');
});
test('AI_PROVIDER overrides the environment default and is case-insensitive', function () {
    eq('gemini', Providers::name(phase6_env(['APP_ENV' => 'local', 'AI_PROVIDER' => 'gemini'])));
    eq('ollama', Providers::name(phase6_env(['APP_ENV' => 'production', 'AI_PROVIDER' => ' OLLAMA '])));
    eq('template', Providers::name(phase6_env(['AI_PROVIDER' => 'template'])));
});

// ---------------------------------------------------------------- graceful degradation (no 500s)
test('gemini without a key reports not configured, without echoing secrets', function () {
    $st = Providers::status(phase6_env(['AI_PROVIDER' => 'gemini']));
    eq(false, $st['configured']);
    eq(true, str_contains($st['reason'], 'GEMINI_API_KEY'), 'names the missing setting');
    $st2 = Providers::status(phase6_env(['AI_PROVIDER' => 'gemini', 'GEMINI_API_KEY' => 'AIza-secret-value']));
    eq(true, $st2['configured']);
    eq(false, str_contains(json_encode($st2), 'AIza-secret-value'), 'status never contains the key');
});
test('unknown AI_PROVIDER is reported, not thrown on status()', function () {
    $st = Providers::status(phase6_env(['AI_PROVIDER' => 'openai']));
    eq(false, $st['configured']);
    eq(true, str_contains($st['reason'], 'ollama, gemini or template'));
});
test('make() raises a 503 AiException when the provider is not configured', function () {
    try {
        Providers::make(phase6_env(['AI_PROVIDER' => 'gemini']));
        eq(true, false, 'expected AiException');
    } catch (AiException $e) {
        eq(503, $e->getCode());
        eq(false, str_contains($e->getMessage(), 'GEMINI'), 'owner-facing text is generic');
    }
});
test('make() returns the right driver for each name', function () {
    eq('ollama', Providers::make(phase6_env(['APP_ENV' => 'local']))->key());
    eq('gemini', Providers::make(phase6_env(['AI_PROVIDER' => 'gemini', 'GEMINI_API_KEY' => 'k']))->key());
    eq(true, Providers::make(phase6_env(['AI_PROVIDER' => 'template'])) instanceof TemplateProvider);
});

// ---------------------------------------------------------------- Ollama driver
test('ollama sends a non-streaming chat request to /api/chat', function () {
    $t = new Phase6FakeTransport([['code' => 200, 'body' => json_encode(['message' => ['role' => 'assistant', 'content' => 'Warm, family-run cafe.']])]]);
    $p = new OllamaProvider('http://ollama:11434/', 'llama3.2:3b', 60, $t);
    eq('Warm, family-run cafe.', $p->complete('sys', 'user', 200));
    eq('http://ollama:11434/api/chat', $t->calls[0]['url'], 'trailing slash handled by the factory; endpoint built here');
    $body = json_decode($t->calls[0]['body'], true);
    eq(false, $body['stream']);
    eq('llama3.2:3b', $body['model']);
    eq(true, $t->calls[0]['timeout'] >= 5);
});
test('ollama surfaces HTTP errors and empty output as RuntimeException', function () {
    $bad = new OllamaProvider('http://x', 'm', 5, new Phase6FakeTransport([['code' => 500, 'body' => '{"error":"model not found"}']]));
    $threw = false;
    try {
        $bad->complete('s', 'u', 100);
    } catch (RuntimeException $e) {
        $threw = true;
        eq(false, str_contains($e->getMessage(), 'model not found'), 'upstream error text is not shown to owners');
    }
    eq(true, $threw, 'http 500 throws');

    $empty = new OllamaProvider('http://x', 'm', 5, new Phase6FakeTransport([['code' => 200, 'body' => '{"message":{"content":"  "}}']]));
    $threw = false;
    try {
        $empty->complete('s', 'u', 100);
    } catch (RuntimeException) {
        $threw = true;
    }
    eq(true, $threw, 'empty content throws');
});
test('ollama transport failure propagates as RuntimeException (credits are refunded by Assistant)', function () {
    $p = new OllamaProvider('http://x', 'm', 5, new Phase6FakeTransport([], new RuntimeException('unreachable')));
    $threw = false;
    try {
        $p->complete('s', 'u', 100);
    } catch (RuntimeException) {
        $threw = true;
    }
    eq(true, $threw);
});

// ---------------------------------------------------------------- Gemini driver
test('gemini posts to generateContent with the key only in a header', function () {
    $secret = 'AIza-TEST-KEY-123';
    $t = new Phase6FakeTransport([['code' => 200, 'body' => json_encode(['candidates' => [['content' => ['parts' => [['text' => 'Fresh flowers daily.']]]]]])]]);
    $p = new GeminiProvider($secret, 'gemini-2.5-flash', 20, $t);
    eq('Fresh flowers daily.', $p->complete('sys', 'user', 300));
    $call = $t->calls[0];
    eq('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent', $call['url']);
    eq(false, str_contains($call['url'], $secret), 'key not in URL');
    eq(false, str_contains($call['body'], $secret), 'key not in body');
    eq(true, in_array('x-goog-api-key: ' . $secret, $call['headers'], true), 'key sent as header');
});
test('gemini endpoint refuses unsafe model ids', function () {
    eq('https://generativelanguage.googleapis.com/v1beta/models/' . GeminiProvider::DEFAULT_MODEL . ':generateContent', GeminiProvider::endpoint('../evil?x=1'));
    eq('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-pro:generateContent', GeminiProvider::endpoint('gemini-2.5-pro'));
});
test('gemini payload has system instruction, user content and clamped output', function () {
    $b = GeminiProvider::buildPayload('be brief', 'write a line', 9999);
    eq('be brief', $b['systemInstruction']['parts'][0]['text']);
    eq('write a line', $b['contents'][0]['parts'][0]['text']);
    eq(1024, $b['generationConfig']['maxOutputTokens']);
});
test('gemini safety blocks and HTTP errors are handled without leaking details', function () {
    $blocked = json_encode(['candidates' => [['finishReason' => 'SAFETY']]]);
    $threw = 0;
    foreach ([[200, $blocked], [403, '{"error":{"message":"API key invalid"}}']] as [$code, $raw]) {
        try {
            GeminiProvider::parseResponse($code, $raw);
        } catch (RuntimeException $e) {
            $threw++;
            eq(false, str_contains($e->getMessage(), 'API key'), 'no upstream detail to the owner');
        }
    }
    eq(2, $threw);
});
test('gemini without a key never calls out and returns 503', function () {
    $t = new Phase6FakeTransport();
    $p = new GeminiProvider('', 'gemini-2.5-flash', 20, $t);
    try {
        $p->complete('s', 'u', 100);
        eq(true, false, 'expected AiException');
    } catch (AiException $e) {
        eq(503, $e->getCode());
    }
    eq(0, count($t->calls), 'no network call attempted');
});

// ---------------------------------------------------------------- payments are OFF
test('payments default to none; sandbox only when explicitly chosen in local dev', function () {
    $saved = [getenv('PAYMENT_GATEWAY'), getenv('APP_ENV')];
    try {
        putenv('PAYMENT_GATEWAY');
        putenv('APP_ENV=production');
        eq('none', Billing::gatewayKey(), 'unset → none');
        eq(false, Billing::paymentsEnabled());

        putenv('PAYMENT_GATEWAY=sandbox');
        eq('none', Billing::gatewayKey(), 'sandbox outside local is refused');

        putenv('APP_ENV=local');
        eq('sandbox', Billing::gatewayKey(), 'sandbox allowed in local dev when explicit');

        putenv('PAYMENT_GATEWAY=stripe');
        eq('none', Billing::gatewayKey(), 'live gateway without credentials stays off');
    } finally {
        putenv($saved[0] === false ? 'PAYMENT_GATEWAY' : 'PAYMENT_GATEWAY=' . $saved[0]);
        putenv($saved[1] === false ? 'APP_ENV' : 'APP_ENV=' . $saved[1]);
    }
});

// ---------------------------------------------------------------- contact us
test('contact URL keeps only safe plan/feature keys', function () {
    eq('/contact?plan=premium&feature=ai_assistant', ContactRequests::ctaUrl('premium', 'ai_assistant'));
    eq('/contact', ContactRequests::ctaUrl());
    eq('/contact', ContactRequests::ctaUrl('<script>alert(1)</script>', ''), 'markup dropped');
    eq('/contact?plan=business', ContactRequests::ctaUrl(' Business ', ''), 'trimmed and lowercased');
});
test('contact validation accepts a good request and explains what is wrong', function () {
    $ok = ContactRequests::validate([
        'name' => 'Asha Rao', 'email' => 'asha@example.com', 'business_name' => 'Asha Cafe', 'phone' => '+91 98765 43210',
        'plan' => 'premium', 'feature' => 'ai_assistant', 'message' => 'Please activate Premium for our cafe page.',
    ]);
    eq([], $ok['errors']);
    eq('premium', $ok['data']['plan_key']);
    eq('ai_assistant', $ok['data']['feature_key']);

    $bad = ContactRequests::validate(['name' => 'A', 'email' => 'not-an-email', 'phone' => 'abc', 'message' => 'hi']);
    eq(['name', 'email', 'phone', 'message'], array_keys($bad['errors']));
});
test('contact validation accepts a blank optional phone and rejects over-long messages', function () {
    $r = ContactRequests::validate(['name' => 'Ravi K', 'email' => 'ravi@example.com', 'phone' => '', 'message' => str_repeat('x', 2001)]);
    eq(false, isset($r['errors']['phone']), 'blank phone allowed');
    eq(true, isset($r['errors']['message']), 'too long');
});
test('contact CTA renders as a link to the contact page, not a payment form', function () {
    $html = view('contact/cta', ['plan' => 'business', 'feature' => '', 'label' => 'Contact us about Business'], null);
    eq(true, str_contains($html, 'href="/contact?plan=business"'));
    eq(true, str_contains($html, 'Contact us about Business'));
    eq(false, str_contains($html, '<form'), 'no form');
    eq(false, str_contains(strtolower($html), 'checkout'), 'no checkout');
});
test('contact CTA for a paid feature carries the feature key', function () {
    $html = view('contact/cta', ['plan' => '', 'feature' => 'order_requests', 'label' => 'Contact us'], null);
    eq(true, str_contains($html, 'href="/contact?feature=order_requests"'));
});
