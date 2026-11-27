<?php
declare(strict_types=1);

use App\Services\ApiKeys;
use App\Services\Webhooks;

// Pure logic only (no database): token format & hashing, scopes, signing, SSRF guard, retry schedule, payloads.

// ---------------------------------------------------------------- API keys (M15)
test('api key token format and parsing', function () {
    $t = ApiKeys::generate();
    eq(1, preg_match('/^bzk_[0-9a-f]{8}_[0-9a-f]{40}$/', $t), 'token shape');
    $p = ApiKeys::parse($t);
    eq(8, strlen($p['prefix']));
    eq(40, strlen($p['secret']));
    eq(null, ApiKeys::parse('bzk_short_secret'), 'malformed rejected');
    eq(null, ApiKeys::parse('Bearer ' . $t), 'no scheme prefix');
    eq(true, ApiKeys::generate() !== $t, 'tokens are random');
});
test('api key hashing and constant-time verification', function () {
    $t = ApiKeys::generate();
    $hash = ApiKeys::hash($t);
    eq(64, strlen($hash), 'sha256 hex');
    eq(false, str_contains($hash, $t), 'hash does not contain the token');
    eq(true, ApiKeys::verify($t, $hash));
    eq(false, ApiKeys::verify($t . 'x', $hash));
    eq(false, ApiKeys::verify($t, ''), 'empty stored hash never matches');
});
test('api key scopes: exact match, normalised input', function () {
    $scopes = ['read:site', 'write:leads'];
    eq(true, ApiKeys::allows($scopes, 'write:leads'));
    eq(false, ApiKeys::allows($scopes, 'read:catalog'));
    eq(false, ApiKeys::allows($scopes, 'read'), 'no prefix matching');
    eq(false, ApiKeys::allows([], 'read:site'));
    eq(['read:site', 'read:catalog'], ApiKeys::normalizeScopes(['read:catalog', 'bogus', 'read:site', 'read:site']), 'unknown dropped, deduped, catalogue order');
    eq([], ApiKeys::normalizeScopes(['admin:*']));
    eq(6, count(ApiKeys::SCOPES));
});

// ---------------------------------------------------------------- signing (M15)
test('webhook signature round trip', function () {
    $secret = Webhooks::newSecret();
    eq(true, str_starts_with($secret, 'whsec_'));
    $body = '{"id":"evt_1","type":"lead.created"}';
    $now = 1767225600;
    $header = Webhooks::signatureHeader($secret, $now, $body);
    eq(1, preg_match('/^t=\d+,v1=[0-9a-f]{64}$/', $header), 'header shape');
    eq(true, Webhooks::verifySignature($secret, $header, $body, $now));
    eq(true, Webhooks::verifySignature($secret, $header, $body, $now + 299), 'within tolerance');
});
test('webhook signature rejects tampering, wrong secret and replays', function () {
    $secret = Webhooks::newSecret();
    $body = '{"a":1}';
    $now = 1767225600;
    $header = Webhooks::signatureHeader($secret, $now, $body);
    eq(false, Webhooks::verifySignature($secret, $header, '{"a":2}', $now), 'tampered body');
    eq(false, Webhooks::verifySignature(Webhooks::newSecret(), $header, $body, $now), 'wrong secret');
    eq(false, Webhooks::verifySignature($secret, $header, $body, $now + 301), 'stale timestamp');
    eq(false, Webhooks::verifySignature($secret, 'v1=abc', $body, $now), 'malformed header');
    eq(false, Webhooks::verifySignature($secret, str_replace('t=' . $now, 't=' . ($now + 1), $header), $body, $now + 1), 'timestamp is covered by the MAC');
    eq(Webhooks::sign($secret, $now, $body), hash_hmac('sha256', $now . '.' . $body, $secret), 'MAC definition');
});

// ---------------------------------------------------------------- secret storage (M15)
test('webhook secrets are encrypted at rest and round-trip', function () {
    $secret = Webhooks::newSecret();
    $a = Webhooks::encryptSecret($secret);
    $b = Webhooks::encryptSecret($secret);
    eq(false, str_contains($a, $secret), 'plaintext not stored');
    eq(true, $a !== $b, 'random IV per encryption');
    eq($secret, Webhooks::decryptSecret($a));
    eq(null, Webhooks::decryptSecret(base64_encode(str_repeat('x', 40))), 'wrong key / garbage fails closed');
    $tampered = base64_decode($a);
    $tampered[strlen($tampered) - 1] = $tampered[strlen($tampered) - 1] === 'A' ? 'B' : 'A';
    eq(null, Webhooks::decryptSecret(base64_encode($tampered)), 'GCM tag detects tampering');
    eq(null, Webhooks::decryptSecret('%%%'), 'invalid base64');
});

// ---------------------------------------------------------------- SSRF guard (M15)
test('webhook url guard accepts public https targets', function () {
    $pub = fn(string $h): array => ['93.184.216.34'];
    [$url, $err, $ip] = Webhooks::guardUrl('https://example.com/hooks/bizpage', $pub, false);
    eq('https://example.com/hooks/bizpage', $url);
    eq(null, $err);
    eq('93.184.216.34', $ip, 'validated IP is returned for pinning');
});
test('webhook url guard rejects unsafe targets', function () {
    $pub = fn(string $h): array => ['93.184.216.34'];
    $priv = fn(string $h): array => ['10.0.0.5'];
    $cases = [
        ['http://example.com/x', $pub],                 // not https
        ['ftp://example.com/x', $pub],
        ['https://user:pw@example.com/x', $pub],        // credentials
        ['https://example.com:8443/x', $pub],           // non-standard port
        ['https://example.com/a b', $pub],              // whitespace
        ['https://localhost/x', $pub],
        ['https://intranet.internal/x', $pub],
        ['https://printer.local/x', $pub],
        ['https://127.0.0.1/x', $pub],                  // loopback literal
        ['https://169.254.169.254/latest', fn($h) => ['169.254.169.254']], // cloud metadata
        ['https://10.0.0.5/x', fn($h) => ['10.0.0.5']],
        ['https://mixed.example/x', fn($h) => ['93.184.216.34', '192.168.1.10']], // any private IP fails
        ['https://nowhere.example/x', fn($h) => []],    // does not resolve
        ['https://ipv6.example/x', fn($h) => ['::1']],
        ['https://ula.example/x', fn($h) => ['fd00::5']],
        ['not a url', $pub],
        ['', $pub],
    ];
    foreach ($cases as [$u, $resolver]) {
        [$ok, $err] = Webhooks::guardUrl($u, $resolver, false);
        eq(null, $ok, "rejected: $u");
    }
    [$ok] = Webhooks::guardUrl('https://example.com/x', $priv, false);
    eq(null, $ok, 'private resolution rejected');
});
test('webhook url guard allows private targets only when explicitly enabled', function () {
    [$ok, $err] = Webhooks::guardUrl('http://localhost:8080/hook', fn($h) => ['127.0.0.1'], true);
    eq('http://localhost:8080/hook', $ok, 'local dev receiver');
    eq(null, $err);
});
test('public ip classification', function () {
    eq(true, Webhooks::isPublicIp('8.8.8.8'));
    eq(true, Webhooks::isPublicIp('2606:4700:4700::1111'));
    eq(false, Webhooks::isPublicIp('127.0.0.1'));
    eq(false, Webhooks::isPublicIp('10.1.2.3'));
    eq(false, Webhooks::isPublicIp('192.168.0.1'));
    eq(false, Webhooks::isPublicIp('172.16.5.5'));
    eq(false, Webhooks::isPublicIp('169.254.169.254'));
    eq(false, Webhooks::isPublicIp('::1'));
    eq(false, Webhooks::isPublicIp('fe80::1'));
    eq(false, Webhooks::isPublicIp('not-an-ip'));
});

// ---------------------------------------------------------------- retry schedule (M15)
test('webhook retry schedule: six attempts, then give up', function () {
    eq(60, Webhooks::retryDelay(1));
    eq(300, Webhooks::retryDelay(2));
    eq(1800, Webhooks::retryDelay(3));
    eq(7200, Webhooks::retryDelay(4));
    eq(43200, Webhooks::retryDelay(5));
    eq(null, Webhooks::retryDelay(6), 'attempt 6 failed → dead');
    eq(null, Webhooks::retryDelay(0));
    eq(true, Webhooks::retryDelay(1) < Webhooks::retryDelay(2) && Webhooks::retryDelay(4) < Webhooks::retryDelay(5), 'strictly increasing');
});

// ---------------------------------------------------------------- payload shape (M15/M16)
test('webhook envelope and sample payloads', function () {
    $site = ['id' => 7, 'slug' => 'example-cafe', 'name' => 'Example Cafe'];
    $env = Webhooks::envelope($site, 'lead.created', ['id' => 1], 'evt_abc');
    eq(['id', 'type', 'created_at', 'site', 'data'], array_keys($env));
    eq('lead.created', $env['type']);
    eq(['id' => 7, 'slug' => 'example-cafe', 'name' => 'Example Cafe'], $env['site']);
    eq(true, (bool)preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $env['created_at']), 'UTC ISO timestamp');
    foreach (array_keys(Webhooks::EVENTS) as $ev) {
        $s = Webhooks::samplePayload($site, $ev);
        eq($ev, $s['type']);
        eq(true, $s['sample'] ?? false, "$ev sample flagged");
        eq(true, (bool)preg_match('/^evt_[0-9a-f]{24}$/', $s['id']), "$ev event id format");
        eq(true, is_array($s['data']) && $s['data'] !== [], "$ev has data");
    }
    $threw = false;
    try {
        Webhooks::samplePayload($site, 'user.deleted');
    } catch (\InvalidArgumentException) {
        $threw = true;
    }
    eq(true, $threw, 'unknown event rejected');
    eq(['lead.created', 'review.created', 'booking.created', 'offer.published'], array_keys(Webhooks::EVENTS));
});
test('webhook payloads never include internal columns', function () {
    $site = ['id' => 1, 'slug' => 's', 'name' => 'S'];
    $json = json_encode(Webhooks::samplePayload($site, 'booking.created'));
    eq(false, str_contains($json, 'ip_hash'));
    eq(false, str_contains($json, 'secret'));
});
