<?php
declare(strict_types=1);

use App\Services\Ai\Assistant;
use App\Services\Ai\GeminiProvider;
use App\Services\Ai\OllamaProvider;
use App\Services\Ai\Prompts;
use App\Services\Ai\TemplateProvider;
use App\Services\Social\LogPoster;
use App\Services\Social\SocialPoster;
use App\Services\Social\Vault;

// ---------------------------------------------------------------- encryption at rest (G18 tokens)
test('vault round-trip and no plaintext in the blob', function () {
    $secret = 'EAAB-test-page-token-' . bin2hex(random_bytes(8));
    $blob = Vault::encrypt($secret);
    eq($secret, Vault::decrypt($blob), 'round trip');
    eq(false, str_contains($blob, $secret) || str_contains(base64_decode($blob), $secret), 'plaintext not visible');
    eq(true, Vault::encrypt($secret) !== $blob, 'random IV per encryption');
});
test('vault rejects tampered or malformed blobs', function () {
    $blob = Vault::encrypt('token-value-1234567890');
    $raw = base64_decode($blob);
    $raw[strlen($raw) - 1] = $raw[strlen($raw) - 1] === 'A' ? 'B' : 'A'; // flip one ciphertext byte
    eq(null, Vault::decrypt(base64_encode($raw)), 'tampered ciphertext');
    eq(null, Vault::decrypt('not base64 !!'), 'garbage');
    eq(null, Vault::decrypt(base64_encode('v9' . str_repeat('x', 60))), 'unknown version');
    eq(null, Vault::decrypt(''), 'empty');
});

// ---------------------------------------------------------------- output sanitiser (G17)
test('assistant output is stripped of markup and scripts', function () {
    $out = Assistant::sanitize("Great food <b>today</b>. <script>alert(1)</script>Visit <a href='javascript:x'>us</a>\x07");
    eq('Great food today. Visit us', $out);
    eq(false, str_contains(Assistant::sanitize('<style>p{}</style>ok<iframe src=x></iframe>'), '<'), 'no tags left');
    eq("a\n\nb", Assistant::sanitize("a\n\n\n\nb"), 'blank lines collapse');
    eq(Assistant::MAX_OUTPUT_CHARS, mb_strlen(Assistant::sanitize(str_repeat('é', 5000))), 'length capped');
});

// ---------------------------------------------------------------- credit metering (G17)
test('credit gate: unlimited, within, exhausted, zero plan', function () {
    eq(['ok' => true, 'remaining' => -1], Assistant::creditDecision(-1, 9999, 1));
    eq(['ok' => true, 'remaining' => 4], Assistant::creditDecision(10, 6, 1));
    eq(['ok' => true, 'remaining' => 1], Assistant::creditDecision(10, 9, 1), 'last credit usable');
    eq(false, Assistant::creditDecision(10, 10, 1)['ok'], 'exhausted');
    eq(false, Assistant::creditDecision(0, 0, 1)['ok'], 'no allowance on plan');
    eq(false, Assistant::creditDecision(10, 0, 0)['ok'], 'zero-cost task never passes');
});
test('every task has a valid cost and output budget', function () {
    foreach (Prompts::TASKS as $key => [$label, $maxTokens, $cost]) {
        eq(true, $cost >= 1 && $maxTokens >= 50 && $label !== '', $key);
    }
});
test('request validation', function () {
    eq('Unknown writing task.', Assistant::validateRequest('nope', 'x'));
    eq(true, Assistant::validateRequest('translate', '') !== null, 'translate needs text');
    eq(null, Assistant::validateRequest('description', ''), 'about can start empty');
    eq(true, Assistant::validateRequest('faq', str_repeat('a', Prompts::MAX_INPUT + 1)) !== null, 'too long');
});

// ---------------------------------------------------------------- prompts & providers (G17)
test('prompt context is whitelisted: no contact details leave the platform', function () {
    $site = ['name' => 'Cafe Aroma', 'city' => 'Pune', 'email' => 'owner@example.com', 'phone' => '+91 98000 00000', 'user_id' => 42];
    [, $user] = Prompts::build('description', $site, 'Restaurant', 'Family-run since 1998', '');
    eq(false, str_contains($user, 'owner@example.com'), 'no email');
    eq(false, str_contains($user, '98000'), 'no phone');
    eq(true, str_contains($user, 'Cafe Aroma') && str_contains($user, 'Pune'), 'business + city included');
});
test('translation language is whitelisted', function () {
    [, $user, $ctx] = Prompts::build('translate', ['name' => 'X'], 'Gym', 'Hello', 'Klingon');
    eq('English', $ctx['language']);
    [, , $ctx2] = Prompts::build('translate', ['name' => 'X'], 'Gym', 'Hello', 'Tamil');
    eq('Tamil', $ctx2['language']);
});
test('template provider drafts deterministically, offline, plain text', function () {
    $p = new TemplateProvider();
    [$sys, $user] = Prompts::build('description', ['name' => 'Cafe Aroma', 'city' => 'Pune'], 'Restaurant', 'Family-run', '');
    $a = $p->complete($sys, $user, 300);
    eq($a, $p->complete($sys, $user, 300), 'deterministic');
    eq(true, str_contains($a, 'Cafe Aroma is a Restaurant in Pune'), 'uses context');
    eq(false, str_contains($a, '<'), 'plain text');
    [$s2, $u2] = Prompts::build('review_reply', ['name' => 'Cafe Aroma'], 'Restaurant', 'Loved the samosas', '');
    eq(true, str_contains($p->complete($s2, $u2, 250), 'Cafe Aroma'), 'reply mentions business');
});
test('ollama payload is non-streaming and clamps output', function () {
    $body = OllamaProvider::buildPayload('llama3.2:3b', 'sys', 'hi', 5000);
    eq('llama3.2:3b', $body['model']);
    eq(false, $body['stream'], 'non-streaming');
    eq(1024, $body['options']['num_predict'], 'clamped');
    eq('system', $body['messages'][0]['role']);
    eq('hi', $body['messages'][1]['content']);
});
test('gemini payload carries no key and clamps output', function () {
    $body = GeminiProvider::buildPayload('sys', 'hi', 5000);
    eq(1024, $body['generationConfig']['maxOutputTokens'], 'clamped');
    eq('hi', $body['contents'][0]['parts'][0]['text']);
    eq(false, str_contains(json_encode($body), 'x-goog-api-key'), 'no key header in body');
});

// ---------------------------------------------------------------- social (G18)
test('daily cap decision', function () {
    eq(true, SocialPoster::capDecision(3, 0));
    eq(true, SocialPoster::capDecision(3, 2));
    eq(false, SocialPoster::capDecision(3, 3), 'cap reached');
    eq(true, SocialPoster::capDecision(-1, 500), 'unlimited');
    eq(false, SocialPoster::capDecision(0, 0), 'no allowance');
});
test('retry back-off doubles and is capped at six hours', function () {
    eq([300, 600, 1200, 2400], array_map(fn($n) => SocialPoster::retryDelaySeconds($n), [1, 2, 3, 4]));
    eq(21600, SocialPoster::retryDelaySeconds(30), 'capped');
    eq(300, SocialPoster::retryDelaySeconds(0), 'floor');
});
test('auto-post text for offers and events', function () {
    $offer = SocialPoster::buildMessage('offers', ['title' => 'Diwali 20% off', 'description' => "Buy\n any   thali"], 'Cafe Aroma');
    eq('New offer at Cafe Aroma: Diwali 20% off. Buy any thali', $offer);
    $event = SocialPoster::buildMessage('events', ['title' => 'Open mic', 'starts_at' => '2026-12-05 18:30:00', 'venue' => 'Terrace'], 'Cafe Aroma');
    eq(true, str_starts_with($event, 'Upcoming at Cafe Aroma: Open mic on 5 Dec 2026') && str_contains($event, 'at Terrace'), $event);
    eq(true, mb_strlen(SocialPoster::buildMessage('offers', ['title' => str_repeat('x', 300), 'description' => str_repeat('y', 900)], 'A')) <= 480, 'length capped');
});
test('log driver never sends and reports simulated', function () {
    $res = (new LogPoster())->post('123456', 'token-not-used', 'hello', 'https://example.test/');
    eq('simulated', $res['status']);
    eq(true, str_starts_with((string)$res['external_id'], 'sim-'));
});
