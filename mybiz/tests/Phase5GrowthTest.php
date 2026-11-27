<?php
declare(strict_types=1);

use App\Services\Experiments;
use App\Services\Sponsorships;
use App\Services\VisitorReferrals;
use App\Services\WebPush;

/** Phase 5 growth: A/B bucketing & statistics, referral rules, web push crypto (RFC 8291/8292), sponsored windows. */

/** Fresh P-256 keypair as [rawPoint65, rawScalar32]. */
function p5_keypair(): array
{
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $d = openssl_pkey_get_details($k)['ec'];
    return ["\x04" . $d['x'] . $d['y'], str_pad($d['d'], 32, "\x00", STR_PAD_LEFT)];
}

// ---------------------------------------------------------------- G14 A/B test
test('bucketing is deterministic and roughly follows the split', function () {
    $ip = hash('sha256', 'example');
    eq(Experiments::bucket(5, $ip, 50), Experiments::bucket(5, $ip, 50), 'stable for same inputs');
    $b = 0;
    for ($i = 0; $i < 2000; $i++) {
        if (Experiments::bucket(9, hash('sha256', (string)$i), 30) === 'B') {
            $b++;
        }
    }
    eq(true, abs($b / 2000 - 0.30) < 0.04, "30% split gave $b/2000");
    eq(true, in_array(Experiments::bucket(1, 'x', 90), ['A', 'B'], true));
    eq('A', Experiments::bucket(9, 'x', 0), 'split 0 never shows B');
});
test('erfc matches known values', function () {
    eq(true, abs(Experiments::erfc(0.0) - 1.0) < 1e-6);
    eq(true, abs(Experiments::erfc(1.0) - 0.1572992) < 1e-5);
    eq(true, abs(Experiments::erfc(1.959964 / sqrt(2)) - 0.05) < 1e-4, 'two-sided 5% point');
    eq(true, abs(Experiments::erfc(-1.0) - 1.8427008) < 1e-5);
});
test('two-proportion z-test', function () {
    eq(true, abs(Experiments::ztest(50, 1000, 50, 1000)['p'] - 1.0) < 1e-6, 'no difference → p = 1');
    $t = Experiments::ztest(50, 1000, 80, 1000);
    eq(true, $t['z'] > 2.5 && $t['p'] < 0.01, 'clear lift is significant');
    eq(true, Experiments::ztest(5, 100, 6, 100)['p'] > 0.5, 'small lift is not');
    eq(1.0, Experiments::ztest(0, 0, 3, 10)['p'], 'empty arm');
});
test('winner is decided only with enough visitors and significance', function () {
    $s = fn(int $ca, int $na, int $cb, int $nb) => [
        'A' => ['visitors' => $na, 'converted' => $ca, 'rate' => $na ? $ca / $na : 0],
        'B' => ['visitors' => $nb, 'converted' => $cb, 'rate' => $nb ? $cb / $nb : 0],
    ];
    eq(null, Experiments::decide($s(50, 150, 80, 150), 200), 'below min sample');
    eq('B', Experiments::decide($s(50, 1000, 80, 1000), 200), 'significant lift → B');
    eq('A', Experiments::decide($s(80, 1000, 50, 1000), 200), 'significant drop → A');
    eq(null, Experiments::decide($s(50, 1000, 55, 1000), 200), 'not significant');
});
test('variant B overrides tagline and photo only when set', function () {
    $site = ['id' => 1, 'tagline' => 'Old', 'cover_media_id' => 7];
    $b = Experiments::withVariantB($site, ['b_tagline' => 'New', 'b_cover_media_id' => 9]);
    eq(['New', 9], [$b['tagline'], $b['cover_media_id']]);
    $keep = Experiments::withVariantB($site, ['b_tagline' => '', 'b_cover_media_id' => null]);
    eq(['Old', 7], [$keep['tagline'], $keep['cover_media_id']], 'empty B values keep A');
    eq('en|expB', Experiments::cacheVariant('en', 'B'));
    eq('en', Experiments::cacheVariant('en', null), 'no experiment keeps the plain cache key');
});

// ---------------------------------------------------------------- G11 visitor referrals
test('referral redemption rules', function () {
    $p = ['enabled' => true, 'require_sign_in' => true, 'per_code_limit' => 2, 'site_cap' => 10];
    eq('disabled', VisitorReferrals::decideRedeem(array_merge($p, ['enabled' => false]), 0, 0, false, false, true));
    eq('signin', VisitorReferrals::decideRedeem($p, 0, 0, false, false, false));
    eq('own', VisitorReferrals::decideRedeem($p, 0, 0, true, false, true));
    eq('used', VisitorReferrals::decideRedeem($p, 0, 0, false, true, true));
    eq('code_limit', VisitorReferrals::decideRedeem($p, 3, 2, false, false, true));
    eq('site_cap', VisitorReferrals::decideRedeem($p, 10, 0, false, false, true));
    eq(null, VisitorReferrals::decideRedeem($p, 9, 1, false, false, true), 'within limits');
    eq(null, VisitorReferrals::decideRedeem(array_merge($p, ['require_sign_in' => false]), 0, 0, false, false, false), 'sign-in optional');
});
test('referral codes are 8 unambiguous characters', function () {
    for ($i = 0; $i < 50; $i++) {
        $c = VisitorReferrals::randomCode();
        eq(8, strlen($c));
        eq(0, preg_match('/[0O1IL]/', $c), 'no look-alike characters');
    }
});

// ---------------------------------------------------------------- G20 sponsored windows
test('sponsored window validation', function () {
    $today = gmdate('Y-m-d');
    $tomorrow = gmdate('Y-m-d', time() + 86400);
    $in10 = gmdate('Y-m-d', time() + 10 * 86400);
    [, , $days] = Sponsorships::window($tomorrow, $in10);
    eq(9, $days);
    $throws = function (callable $f): bool {
        try { $f(); return false; } catch (RuntimeException $e) { return true; }
    };
    eq(true, $throws(fn() => Sponsorships::window('2030-02-31', '2030-03-05')), 'invalid calendar date');
    eq(true, $throws(fn() => Sponsorships::window('2000-01-01', '2000-02-01')), 'start in the past');
    eq(true, $throws(fn() => Sponsorships::window($tomorrow, $tomorrow)), 'end must be after start');
    eq(true, $throws(fn() => Sponsorships::window($tomorrow, gmdate('Y-m-d', time() + 400 * 86400))), 'too long');
    eq(true, str_contains(Sponsorships::activeSql('s'), 'sp.site_id = s.id'));
});

// ---------------------------------------------------------------- V06 web push: encoding & crypto
test('base64url round trip', function () {
    $bin = random_bytes(65);
    eq($bin, WebPush::unb64u(WebPush::b64u($bin)));
    eq(false, str_contains(WebPush::b64u($bin), '='));
});
test('ECDSA DER <-> raw signature conversion', function () {
    foreach ([[str_repeat("\x80", 32), str_repeat("\x01", 32)], [str_repeat("\x00", 31) . "\x05", str_repeat("\xff", 32)]] as [$r, $s]) {
        $raw = $r . $s;
        eq($raw, WebPush::derToRaw(WebPush::rawToDer($raw)));
    }
});
test('RFC 8291 aes128gcm encryption round trip', function () {
    [$ua, $uaD] = p5_keypair();
    $auth = random_bytes(16);
    $uaPub = WebPush::b64u($ua);
    $authB64 = WebPush::b64u($auth);
    $payload = json_encode(['title' => 'Lunch deal', 'body' => '20% off until 3pm', 'url' => '/']);
    $body = WebPush::encrypt($payload, $uaPub, $authB64);
    eq(4096, unpack('N', substr($body, 16, 4))[1], 'record size');
    eq(65, ord($body[20]), 'key id is the sender public key');
    eq($payload, WebPush::decrypt($body, $uaD, $uaPub, $authB64));
    // a different receiver key cannot read it
    [, $otherD] = p5_keypair();
    $threw = false;
    try { WebPush::decrypt($body, $otherD, $uaPub, $authB64); } catch (RuntimeException $e) { $threw = true; }
    eq(true, $threw, 'wrong key fails');
    // tampering is detected by the GCM tag
    $tampered = $body;
    $tampered[strlen($tampered) - 20] = $tampered[strlen($tampered) - 20] === 'a' ? 'b' : 'a';
    $threw = false;
    try { WebPush::decrypt($tampered, $uaD, $uaPub, $authB64); } catch (RuntimeException $e) { $threw = true; }
    eq(true, $threw, 'tampered ciphertext fails');
});
test('encryption rejects bad subscription keys and oversized payloads', function () {
    [$ua] = p5_keypair();
    $throws = function (callable $f): bool {
        try { $f(); return false; } catch (RuntimeException $e) { return true; }
    };
    eq(true, $throws(fn() => WebPush::encrypt('x', WebPush::b64u(str_repeat('a', 65)), WebPush::b64u(random_bytes(16)))), 'not a P-256 point');
    eq(true, $throws(fn() => WebPush::encrypt('x', WebPush::b64u($ua), WebPush::b64u(random_bytes(8)))), 'auth secret length');
    eq(true, $throws(fn() => WebPush::encrypt(str_repeat('x', 3001), WebPush::b64u($ua), WebPush::b64u(random_bytes(16)))), 'payload size');
});
test('VAPID ES256 JWT structure and signature', function () {
    [$pub, $d] = p5_keypair();
    $jwt = WebPush::vapidJwt('https://fcm.googleapis.com', 'mailto:ops@example.test', $d, $pub, 1900000000);
    $parts = explode('.', $jwt);
    eq(3, count($parts));
    eq(['typ' => 'JWT', 'alg' => 'ES256'], json_decode(WebPush::unb64u($parts[0]), true));
    $claims = json_decode(WebPush::unb64u($parts[1]), true);
    eq(['https://fcm.googleapis.com', 'mailto:ops@example.test', 1900000000], [$claims['aud'], $claims['sub'], $claims['exp']]);
    eq(64, strlen(WebPush::unb64u($parts[2])), 'raw r||s signature');
    $spki = "\x30\x59\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07\x03\x42\x00" . $pub;
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    $ok = openssl_verify($parts[0] . '.' . $parts[1], WebPush::rawToDer(WebPush::unb64u($parts[2])), $pem, OPENSSL_ALGO_SHA256);
    eq(1, $ok, 'signature verifies with the VAPID public key');
});
test('deliver() builds RFC 8291/8292 headers and an encrypted body, without network', function () {
    [$ua, $uaD] = p5_keypair();
    [$vpub, $vd] = p5_keypair();
    $auth = random_bytes(16);
    $captured = [];
    WebPush::$transport = function (string $url, array $headers, string $body) use (&$captured): int {
        $captured = ['url' => $url, 'headers' => $headers, 'body' => $body];
        return 201;
    };
    try {
        $status = WebPush::deliver(
            ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123', 'p256dh' => WebPush::b64u($ua), 'auth' => WebPush::b64u($auth)],
            '{"title":"Hi"}', 3600,
            ['public' => WebPush::b64u($vpub), 'private' => WebPush::b64u($vd), 'subject' => 'mailto:ops@example.test']
        );
    } finally {
        WebPush::$transport = null;
    }
    eq(201, $status);
    eq('https://fcm.googleapis.com/fcm/send/abc123', $captured['url']);
    eq(true, in_array('Content-Encoding: aes128gcm', $captured['headers'], true));
    eq(true, in_array('TTL: 3600', $captured['headers'], true));
    $auth_h = array_values(array_filter($captured['headers'], fn($h) => str_starts_with($h, 'Authorization: vapid t=')))[0] ?? '';
    eq(true, str_ends_with($auth_h, ', k=' . WebPush::b64u($vpub)), 'k= carries the VAPID public key');
    eq('{"title":"Hi"}', WebPush::decrypt($captured['body'], $uaD, WebPush::b64u($ua), WebPush::b64u($auth)));
});
test('push endpoints are restricted to known push services', function () {
    eq(true, WebPush::endpointAllowed('https://fcm.googleapis.com/fcm/send/x'));
    eq(true, WebPush::endpointAllowed('https://web.push.apple.com/abc'));
    eq(true, WebPush::endpointAllowed('https://updates.push.services.mozilla.com/wpush/v2/x'));
    eq(false, WebPush::endpointAllowed('http://fcm.googleapis.com/x'), 'https only');
    eq(false, WebPush::endpointAllowed('https://fcm.googleapis.com.evil.example/x'), 'no suffix spoofing');
    eq(false, WebPush::endpointAllowed('https://169.254.169.254/latest'), 'no internal targets');
});
test('campaign links: relative to the site, https only', function () {
    $site = ['id' => 1, 'slug' => 'cafe-test', 'user_id' => 1];
    eq(true, str_ends_with(WebPush::absoluteLink($site, '/menu'), '/menu'));
    eq(true, str_starts_with(WebPush::absoluteLink($site, 'https://example.test/x'), 'https://example.test/x'));
    $threw = false;
    try { WebPush::absoluteLink($site, 'javascript:alert(1)'); } catch (RuntimeException $e) { $threw = true; }
    eq(true, $threw, 'non-https link rejected');
});
