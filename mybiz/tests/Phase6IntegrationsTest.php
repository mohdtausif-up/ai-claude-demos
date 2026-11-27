<?php
declare(strict_types=1);

use App\Services\SocialLogin\Jwt;
use App\Services\SocialLogin\SocialLogin;
use App\Services\SocialLogin\SocialLoginException;
use App\Services\Social\InstagramGraphPoster;
use App\Services\Social\PosterException;

if (!function_exists('phase6_throws')) {
    /** Returns the exception message thrown by $fn, or null when nothing was thrown. */
    function phase6_throws(callable $fn): ?string
    {
        try {
            $fn();
            return null;
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    function phase6_b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /** Signs an RS256 ID token with $priv (OpenSSL key) and header kid. */
    function phase6_rs256(array $claims, $priv, string $kid = 'k1', string $alg = 'RS256'): string
    {
        $h = phase6_b64((string)json_encode(['alg' => $alg, 'kid' => $kid, 'typ' => 'JWT']));
        $p = phase6_b64((string)json_encode($claims));
        $sig = '';
        openssl_sign($h . '.' . $p, $sig, $priv, OPENSSL_ALGO_SHA256);
        return $h . '.' . $p . '.' . phase6_b64($sig);
    }
}

// Provider credentials for the test process only (Env reads the process environment first).
putenv('FACEBOOK_APP_ID=test-fb-app');
putenv('FACEBOOK_APP_SECRET=test-fb-secret');
putenv('APPLE_CLIENT_ID=com.example.signin');
putenv('APPLE_CLIENT_SECRET=test-apple-secret');
putenv('MICROSOFT_CLIENT_ID=test-ms-client');
putenv('MICROSOFT_CLIENT_SECRET=test-ms-secret');
putenv('MICROSOFT_TENANT=common');
putenv('APP_URL=http://bizpage.test');
if (strlen((string)getenv('APP_KEY')) < 16) {
    putenv('APP_KEY=phase6-test-app-key-0123456789abcdef');
}

// ---------------------------------------------------------------- base64url, RSA PEM, ASN.1
test('base64url round trip, no padding', function () {
    $raw = random_bytes(33);
    $enc = Jwt::b64urlEncode($raw);
    eq(false, str_contains($enc, '=') || str_contains($enc, '+') || str_contains($enc, '/'), 'alphabet');
    eq($raw, Jwt::b64urlDecode($enc));
});

test('RSA JWK converts to a PEM that OpenSSL accepts with the same modulus', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $d = openssl_pkey_get_details($key);
    $pem = Jwt::rsaPem(Jwt::b64urlEncode($d['rsa']['n']), Jwt::b64urlEncode($d['rsa']['e']));
    $pub = openssl_pkey_get_public($pem);
    eq(true, $pub !== false, 'PEM parses');
    eq($d['rsa']['n'], openssl_pkey_get_details($pub)['rsa']['n'], 'modulus preserved');
});

test('ECDSA DER <-> raw conversion round trips and pads short integers', function () {
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $der = '';
    openssl_sign('payload', $der, $key, OPENSSL_ALGO_SHA256);
    $raw = Jwt::derToRawEcdsa($der);
    eq(64, strlen($raw));
    eq(1, openssl_verify('payload', Jwt::rawEcdsaToDer($raw), openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA256));
    // r with a leading 0x00 (high bit set) and s shorter than 32 bytes must still produce 64 bytes.
    $der2 = Jwt::asn1(0x30, Jwt::asn1(0x02, "\x00" . str_repeat("\xff", 32)) . Jwt::asn1(0x02, "\x01"));
    eq(64, strlen(Jwt::derToRawEcdsa($der2)));
});

// ---------------------------------------------------------------- Apple client secret
test('Apple client secret is a verifiable ES256 JWT with the right claims', function () {
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $p8 = '';
    openssl_pkey_export($key, $p8);
    $jwt = Jwt::appleClientSecret('TEAM123456', 'KEY7890ABC', 'com.example.signin', $p8, 1_700_000_000);
    $parts = explode('.', $jwt);
    eq(3, count($parts));
    $head = json_decode(Jwt::b64urlDecode($parts[0]), true);
    eq('ES256', $head['alg']);
    eq('KEY7890ABC', $head['kid']);
    $claims = json_decode(Jwt::b64urlDecode($parts[1]), true);
    eq('TEAM123456', $claims['iss']);
    eq('com.example.signin', $claims['sub']);
    eq('https://appleid.apple.com', $claims['aud']);
    eq(1_700_003_600, $claims['exp'], 'one hour lifetime');
    $der = Jwt::rawEcdsaToDer(Jwt::b64urlDecode($parts[2]));
    eq(1, openssl_verify($parts[0] . '.' . $parts[1], $der, openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA256));
});

// ---------------------------------------------------------------- ID token verification
test('ID token: valid RS256 token passes all claim checks', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $d = openssl_pkey_get_details($key);
    $url = 'https://idp.test/keys-valid';
    Jwt::$keysOverride[$url] = ['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'n' => Jwt::b64urlEncode($d['rsa']['n']), 'e' => Jwt::b64urlEncode($d['rsa']['e'])]]];
    $now = time();
    $jwt = phase6_rs256(['iss' => 'https://idp.test', 'aud' => 'client-1', 'sub' => 'u-42', 'exp' => $now + 600, 'iat' => $now, 'nonce' => 'n-1'], $key);
    $claims = Jwt::verifyIdToken($jwt, $url, 'client-1', fn($iss) => $iss === 'https://idp.test', 'n-1');
    eq('u-42', $claims['sub']);
});

test('ID token: rejects audience, expiry, nonce, issuer, subject and bad signatures', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $d = openssl_pkey_get_details($key);
    $url = 'https://idp.test/keys-neg';
    Jwt::$keysOverride[$url] = ['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'n' => Jwt::b64urlEncode($d['rsa']['n']), 'e' => Jwt::b64urlEncode($d['rsa']['e'])]]];
    $now = time();
    $base = ['iss' => 'https://idp.test', 'aud' => 'client-1', 'sub' => 'u-42', 'exp' => $now + 600, 'iat' => $now, 'nonce' => 'n-1'];
    $ok = fn($iss) => $iss === 'https://idp.test';

    $wrongAud = phase6_rs256(['aud' => 'other-client'] + $base, $key);
    eq(true, phase6_throws(fn() => Jwt::verifyIdToken($wrongAud, $url, 'client-1', $ok, 'n-1')) !== null, 'audience');

    $expired = phase6_rs256(['exp' => $now - 3600] + $base, $key);
    eq(true, phase6_throws(fn() => Jwt::verifyIdToken($expired, $url, 'client-1', $ok, 'n-1')) !== null, 'expiry');

    $wrongNonce = phase6_rs256(['nonce' => 'other'] + $base, $key);
    eq(true, phase6_throws(fn() => Jwt::verifyIdToken($wrongNonce, $url, 'client-1', $ok, 'n-1')) !== null, 'nonce');

    $badIss = phase6_rs256(['iss' => 'https://evil.test'] + $base, $key);
    eq(true, phase6_throws(fn() => Jwt::verifyIdToken($badIss, $url, 'client-1', $ok, 'n-1')) !== null, 'issuer');

    $noSub = phase6_rs256(['sub' => ''] + $base, $key);
    eq(true, phase6_throws(fn() => Jwt::verifyIdToken($noSub, $url, 'client-1', $ok, 'n-1')) !== null, 'subject');

    $good = phase6_rs256($base, $key);
    [$h, $p, $s] = explode('.', $good);
    $tampered = $h . '.' . phase6_b64((string)json_encode(['sub' => 'attacker'] + $base)) . '.' . $s;
    eq(true, str_contains((string)phase6_throws(fn() => Jwt::verifyIdToken($tampered, $url, 'client-1', $ok, 'n-1')), 'signature'), 'tampered payload');

    $alg = phase6_rs256($base, $key, 'k1', 'none');
    eq(true, phase6_throws(fn() => Jwt::verifyIdToken($alg, $url, 'client-1', $ok, 'n-1')) !== null, 'alg none');

    $otherKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $forged = phase6_rs256($base, $otherKey);
    eq(true, phase6_throws(fn() => Jwt::verifyIdToken($forged, $url, 'client-1', $ok, 'n-1')) !== null, 'signed by another key');

    $unknownKid = phase6_rs256($base, $key, 'k-missing');
    eq(true, phase6_throws(fn() => Jwt::verifyIdToken($unknownKid, $url, 'client-1', $ok, 'n-1')) !== null, 'unknown kid');
});

// ---------------------------------------------------------------- state and PKCE
test('state seal/open round-trips and rejects tampering and expiry', function () {
    $sealed = SocialLogin::sealState(['p' => 'facebook', 'purpose' => 'owner', 'slug' => '', 'v' => 'verifier', 'n' => 'nonce', 'exp' => time() + 600]);
    $st = SocialLogin::openState($sealed);
    eq('facebook', $st['p']);
    eq('verifier', $st['v']);
    // Flip a middle character so the change lands in ciphertext/tag bits, not base64 padding bits.
    $flipped = substr($sealed, 0, 10) . ($sealed[10] === 'A' ? 'B' : 'A') . substr($sealed, 11);
    eq(true, phase6_throws(fn() => SocialLogin::openState($flipped)) !== null, 'tampered');
    $old = SocialLogin::sealState(['p' => 'apple', 'exp' => time() - 1]);
    eq(true, phase6_throws(fn() => SocialLogin::openState($old)) !== null, 'expired');
    eq(true, phase6_throws(fn() => SocialLogin::openState('not-a-state')) !== null, 'garbage');
    eq(true, phase6_throws(fn() => SocialLogin::openState('')) !== null, 'empty');
});

test('authorisation URL carries PKCE S256 challenge derived from the sealed verifier', function () {
    foreach (['facebook', 'apple', 'microsoft'] as $p) {
        $url = SocialLogin::authUrl($p, 'owner');
        parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
        eq('S256', $q['code_challenge_method']);
        $st = SocialLogin::openState($q['state']);
        $expected = Jwt::b64urlEncode(hash('sha256', $st['v'], true));
        eq($expected, $q['code_challenge'], "$p challenge matches verifier");
        eq('http://bizpage.test/auth/social/' . $p . '/callback', $q['redirect_uri']);
        if ($p !== 'facebook') {
            eq(true, strlen((string)($q['nonce'] ?? '')) >= 16, "$p nonce");
        }
    }
});

test('authorisation URLs go to the right endpoints and request the right response mode', function () {
    $fb = SocialLogin::authUrl('facebook', 'owner');
    eq(true, str_starts_with($fb, 'https://www.facebook.com/v'), 'facebook dialog');
    $ap = SocialLogin::authUrl('apple', 'owner');
    eq(true, str_starts_with($ap, 'https://appleid.apple.com/auth/authorize?'));
    parse_str((string)parse_url($ap, PHP_URL_QUERY), $q);
    eq('form_post', $q['response_mode'], 'Apple name/email scopes need form_post');
    $ms = SocialLogin::authUrl('microsoft', 'visitor', 'bluedoor');
    eq(true, str_starts_with($ms, 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize?'));
    parse_str((string)parse_url($ms, PHP_URL_QUERY), $q);
    $st = SocialLogin::openState($q['state']);
    eq('visitor', $st['purpose']);
    eq('bluedoor', $st['slug']);
});

test('unconfigured providers are refused and hidden', function () {
    putenv('FACEBOOK_APP_SECRET=');
    eq(false, SocialLogin::configured('facebook'), 'no secret, not configured');
    eq(false, in_array('facebook', SocialLogin::enabledProviders(), true));
    eq(true, phase6_throws(fn() => SocialLogin::authUrl('facebook', 'owner')) !== null);
    putenv('FACEBOOK_APP_SECRET=test-fb-secret');
    eq(true, SocialLogin::configured('facebook'));
    eq(true, in_array('facebook', SocialLogin::enabledProviders(), true));
    eq(true, in_array('apple', SocialLogin::enabledProviders(), true), 'apple via client secret');
});

// ---------------------------------------------------------------- callback handling (no network)
test('callback rejects a state issued for another provider and a cancelled login', function () {
    parse_str((string)parse_url(SocialLogin::authUrl('facebook', 'owner'), PHP_URL_QUERY), $q);
    eq('facebook', SocialLogin::openState($q['state'])['p']);
    $mismatch = phase6_throws(fn() => SocialLogin::complete('microsoft', ['state' => $q['state'], 'code' => 'x']));
    eq(true, str_contains((string)$mismatch, 'another provider'), 'provider mismatch');
    $cancelled = phase6_throws(fn() => SocialLogin::complete('facebook', ['error' => 'access_denied']));
    eq('Sign-in was cancelled.', $cancelled);
    eq(true, phase6_throws(fn() => SocialLogin::complete('facebook', ['state' => SocialLogin::sealState(['p' => 'facebook', 'exp' => time() + 60, 'v' => 'v']), 'code' => ''])) !== null, 'missing code');
});

test('Facebook completes via the transport seam and never marks its email verified', function () {
    $calls = [];
    SocialLogin::$transport = function (string $method, string $url, ?array $form, array $headers) use (&$calls) {
        $calls[] = [$method, $url, $headers];
        if (str_contains($url, '/oauth/access_token')) {
            return ['code' => 200, 'body' => json_encode(['access_token' => 'AT-123'])];
        }
        return ['code' => 200, 'body' => json_encode(['id' => '777', 'name' => 'Asha', 'email' => 'Asha@Example.com', 'picture' => ['data' => ['url' => 'https://img.test/a.jpg']]])];
    };
    try {
        parse_str((string)parse_url(SocialLogin::authUrl('facebook', 'owner'), PHP_URL_QUERY), $q);
        $id = SocialLogin::complete('facebook', ['state' => $q['state'], 'code' => 'CODE-1']);
    } finally {
        SocialLogin::$transport = null;
    }
    eq('777', $id['subject']);
    eq('asha@example.com', $id['email'], 'normalised');
    eq(false, $id['email_verified']);
    eq(true, str_contains($calls[1][1], 'appsecret_proof='), 'proof sent');
    eq(false, str_contains($calls[1][1], 'AT-123'), 'token not in URL');
    eq(['Authorization: Bearer AT-123'], $calls[1][2], 'token in header');
});

test('Microsoft completes with a signed ID token and enforces the tenant issuer rule', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $d = openssl_pkey_get_details($key);
    $keysUrl = 'https://login.microsoftonline.com/common/discovery/v2.0/keys';
    Jwt::$keysOverride[$keysUrl] = ['keys' => [['kty' => 'RSA', 'kid' => 'm1', 'n' => Jwt::b64urlEncode($d['rsa']['n']), 'e' => Jwt::b64urlEncode($d['rsa']['e'])]]];
    $tid = '9188040d-6c67-4c5b-b112-36a304b66dad';
    $now = time();
    parse_str((string)parse_url(SocialLogin::authUrl('microsoft', 'owner'), PHP_URL_QUERY), $q);
    $st = SocialLogin::openState($q['state']);
    $claims = ['iss' => "https://login.microsoftonline.com/$tid/v2.0", 'aud' => 'test-ms-client', 'sub' => 'ms-sub-1', 'tid' => $tid,
        'exp' => $now + 600, 'iat' => $now, 'nonce' => $st['n'], 'email' => 'Dev@Contoso.com', 'email_verified' => true];
    $idToken = phase6_rs256($claims, $key, 'm1');
    SocialLogin::$transport = fn() => ['code' => 200, 'body' => json_encode(['id_token' => $idToken])];
    try {
        $id = SocialLogin::complete('microsoft', ['state' => $q['state'], 'code' => 'C']);
    } finally {
        SocialLogin::$transport = null;
    }
    eq('ms-sub-1', $id['subject']);
    eq(true, $id['email_verified']);
    eq('dev@contoso.com', $id['email']);
    // A foreign issuer whose iss does not match its own tid is refused.
    $spoof = phase6_rs256(['iss' => 'https://login.microsoftonline.com/other-tenant/v2.0'] + $claims, $key, 'm1');
    SocialLogin::$transport = fn() => ['code' => 200, 'body' => json_encode(['id_token' => $spoof])];
    try {
        $err = phase6_throws(fn() => SocialLogin::complete('microsoft', ['state' => $q['state'], 'code' => 'C']));
    } finally {
        SocialLogin::$transport = null;
    }
    eq(true, $err !== null, 'issuer tid mismatch refused');
});

test('Apple completes: name comes from the first-login user field, email verified as string or bool', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $d = openssl_pkey_get_details($key);
    $keysUrl = 'https://appleid.apple.com/auth/keys';
    Jwt::$keysOverride[$keysUrl] = ['keys' => [['kty' => 'RSA', 'kid' => 'a1', 'n' => Jwt::b64urlEncode($d['rsa']['n']), 'e' => Jwt::b64urlEncode($d['rsa']['e'])]]];
    parse_str((string)parse_url(SocialLogin::authUrl('apple', 'owner'), PHP_URL_QUERY), $q);
    $st = SocialLogin::openState($q['state']);
    $now = time();
    $idToken = phase6_rs256(['iss' => 'https://appleid.apple.com', 'aud' => 'com.example.signin', 'sub' => 'apple-1', 'exp' => $now + 600,
        'iat' => $now, 'nonce' => $st['n'], 'email' => 'p@privaterelay.appleid.com', 'email_verified' => 'true'], $key, 'a1');
    SocialLogin::$transport = fn() => ['code' => 200, 'body' => json_encode(['id_token' => $idToken])];
    try {
        $id = SocialLogin::complete('apple', [
            'state' => $q['state'], 'code' => 'C',
            'user' => json_encode(['name' => ['firstName' => 'Meera', 'lastName' => 'Rao']]),
        ]);
    } finally {
        SocialLogin::$transport = null;
    }
    eq('apple-1', $id['subject']);
    eq('Meera Rao', $id['name']);
    eq(true, $id['email_verified'], 'string "true" accepted');
});

// ---------------------------------------------------------------- account linking rules
test('owner linking matrix: identity, verified email, unverified email, new account, no email', function () {
    eq('use_identity', SocialLogin::decideLink(true, true, true, true), 'known identity always wins');
    eq('use_identity', SocialLogin::decideLink(true, false, false, false));
    eq('link_existing', SocialLogin::decideLink(false, true, true, true), 'verified email links');
    eq('reject_unverified_email_in_use', SocialLogin::decideLink(false, true, false, true), 'unverified email cannot take over');
    eq('create', SocialLogin::decideLink(false, true, true, false));
    eq('create', SocialLogin::decideLink(false, true, false, false), 'unverified but new address creates');
    eq('reject_no_email', SocialLogin::decideLink(false, false, false, false));
});

test('Facebook email can never link to an existing owner account', function () {
    // Facebook always reports emailVerified=false, so the decision is reject for an existing address.
    eq('reject_unverified_email_in_use', SocialLogin::decideLink(false, true, false, true));
});

test('social login exception messages are user-safe', function () {
    eq(true, str_contains(SocialLogin::MSG['email_in_use'], 'already exists'));
    eq(true, str_contains(SocialLogin::MSG['no_email'], 'did not share'));
    eq(true, new SocialLoginException('x') instanceof RuntimeException);
});

// ---------------------------------------------------------------- Instagram (request building only)
test('Instagram valid image URLs: https JPEG only, no credentials', function () {
    eq(true, InstagramGraphPoster::validImageUrl('https://cdn.example.com/uploads/offer-1.jpg'));
    eq(true, InstagramGraphPoster::validImageUrl('https://cdn.example.com/a/b.JPEG'));
    eq(false, InstagramGraphPoster::validImageUrl('http://cdn.example.com/a.jpg'), 'http refused');
    eq(false, InstagramGraphPoster::validImageUrl('https://cdn.example.com/a.png'), 'png refused');
    eq(false, InstagramGraphPoster::validImageUrl('https://user:pw@cdn.example.com/a.jpg'), 'credentials refused');
    eq(false, InstagramGraphPoster::validImageUrl('https://cdn.example.com/a.png?x=1.jpg'), 'extension must be the path, not the query');
    eq(true, InstagramGraphPoster::validImageUrl('https://cdn.example.com/a.jpg?x=1.png'), 'a .jpg path with a query is fine');
    eq(false, InstagramGraphPoster::validImageUrl('https:///a.jpg'));
});

test('Instagram request plan: container, status check, then publish, with the caption capped at 2200', function () {
    $plan = InstagramGraphPoster::requestPlan('178 4 1', str_repeat('x', 3000), 'https://cdn.example.com/a.jpg');
    eq(3, count($plan));
    eq('POST', $plan[0]['method']);
    eq('/178%204%201/media', $plan[0]['path'], 'ig id is encoded');
    eq('https://cdn.example.com/a.jpg', $plan[0]['fields']['image_url']);
    eq(2200, mb_strlen($plan[0]['fields']['caption']), 'caption cap');
    eq('GET', $plan[1]['method']);
    eq('{creation_id}', $plan[2]['fields']['creation_id'], 'publish uses the container id');
    eq('/178%204%201/media_publish', $plan[2]['path']);
    eq(true, phase6_throws(fn() => InstagramGraphPoster::requestPlan('1', 'hi', 'http://x/a.png')) !== null, 'bad image refused');
});

test('Instagram publish sends create, status, publish with the token in the form body only', function () {
    $seen = [];
    InstagramGraphPoster::$transport = function (string $method, string $url, ?array $form, ?string $bearer) use (&$seen) {
        $seen[] = [$method, $url, $form];
        if (str_contains($url, '/media_publish')) {
            return ['status' => 200, 'code' => 200, 'body' => json_encode(['id' => 'IG-POST-9'])];
        }
        if (str_contains($url, 'status_code')) {
            return ['code' => 200, 'body' => json_encode(['status_code' => 'FINISHED'])];
        }
        return ['code' => 200, 'body' => json_encode(['id' => 'CONT-5'])];
    };
    try {
        $p = new InstagramGraphPoster();
        $res = $p->post('178', 'TOKEN-XYZ', 'Summer sale', 'https://cdn.example.com/s.jpg');
    } finally {
        InstagramGraphPoster::$transport = null;
    }
    eq(['status' => 'sent', 'external_id' => 'IG-POST-9'], $res);
    eq('POST', $seen[0][0]);
    eq('TOKEN-XYZ', $seen[0][2]['access_token'], 'token in body');
    eq(false, str_contains($seen[0][1], 'TOKEN'), 'token not in URL');
    eq('CONT-5', $seen[2][2]['creation_id']);
    // The status check is a GET: the token must be in the Bearer header, never in the query string.
    eq(false, str_contains($seen[1][1], 'access_token'), 'status URL has no token');
    eq(true, str_contains($seen[1][1], 'fields=status_code'));
});

test('Instagram: media still processing is retryable, ERROR is not', function () {
    $run = function (string $status): PosterException {
        InstagramGraphPoster::$transport = function (string $method, string $url) use ($status) {
            if (str_contains($url, 'fields=status_code')) {
                return ['code' => 200, 'body' => json_encode(['status_code' => $status])];
            }
            return ['code' => 200, 'body' => json_encode(['id' => 'CONT-1'])];
        };
        try {
            (new InstagramGraphPoster())->post('1', 't', 'm', 'https://cdn.example.com/a.jpg');
        } catch (PosterException $e) {
            return $e;
        } finally {
            InstagramGraphPoster::$transport = null;
        }
        throw new RuntimeException('expected a PosterException');
    };
    eq(true, $run('IN_PROGRESS')->retryable());
    eq(false, $run('ERROR')->retryable());
});

test('Instagram: token errors are not retried; rate limits are', function () {
    $fail = function (int $code, int $fbCode) {
        InstagramGraphPoster::$transport = fn() => ['code' => $code, 'body' => json_encode(['error' => ['code' => $fbCode, 'message' => 'nope']])];
        try {
            (new InstagramGraphPoster())->checkConnection('1', 't');
        } catch (PosterException $e) {
            return $e->retryable();
        } finally {
            InstagramGraphPoster::$transport = null;
        }
        return null;
    };
    eq(false, $fail(400, 190), 'expired token');
    eq(true, $fail(400, 4), 'rate limit');
});

test('SocialPoster registers the instagram_graph driver', function () {
    putenv('SOCIAL_DRIVER=instagram_graph');
    eq('instagram_graph', App\Services\Social\SocialPoster::driver()->key());
    putenv('SOCIAL_DRIVER=log');
    eq('log', App\Services\Social\SocialPoster::driver()->key(), 'log stays the default');
});

// ---------------------------------------------------------------- legal pages
test('legal pages render with the draft banner and placeholders', function () {
    foreach (['terms' => 'Terms of Service', 'privacy' => 'Privacy Policy', 'content' => 'Content Policy'] as $page => $title) {
        $html = view('legal', ['page' => $page, 'title' => $title], null);
        eq(true, str_contains($html, '<h1>' . $title . '</h1>'), "$page heading");
        eq(true, str_contains($html, 'Draft — requires legal review'), "$page banner");
        eq(true, str_contains($html, '[Company legal name]') || $page === 'content', "$page placeholder");
        eq(true, str_contains($html, 'Note for counsel'), "$page counsel note");
        eq(false, str_contains($html, 'Draft placeholder'), "$page old placeholder gone");
    }
    $terms = view('legal', ['page' => 'terms', 'title' => 'Terms of Service'], null);
    eq(true, str_contains($terms, 'href="/contact"'), 'terms point paid plans at Contact us');
    $privacy = view('legal', ['page' => 'privacy', 'title' => 'Privacy Policy'], null);
    eq(true, str_contains($privacy, 'Gemini'), 'privacy names the production AI provider');
    eq(true, str_contains($privacy, 'Apple') && str_contains($privacy, 'Microsoft'), 'privacy lists sign-in providers');
    $fallback = view('legal', ['page' => 'nope', 'title' => 'x'], null);
    eq(true, str_contains($fallback, 'Terms of Service') || str_contains($fallback, 'Draft'), 'unknown page falls back safely');
});
