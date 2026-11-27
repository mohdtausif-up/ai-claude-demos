<?php
declare(strict_types=1);

use App\Services\Marketplace;
use App\Services\Money;
use App\Services\Orders;
use App\Services\Tax;
use App\Services\Payments\PaypalGateway;
use App\Services\Payments\RazorpayGateway;

// ---------------------------------------------------------------- money & regional formatting
test('currency minor units', function () {
    eq(2, Money::minorUnits('USD'));
    eq(0, Money::minorUnits('JPY'));
    eq(3, Money::minorUnits('KWD'));
    eq(2, Money::minorUnits('XYZ'), 'unknown codes default to 2');
    eq(999, Money::toMinor(9.99, 'USD'), 'float rounding');
    eq(1200, Money::toMinor(1200, 'JPY'));
    eq(1500, Money::toMinor(1.5, 'BHD'));
    eq(9.99, Money::fromMinor(999, 'USD'));
});
test('currency formatting', function () {
    eq('$1,234.00', Money::format(1234, 'USD'));
    eq('₹12,34,567.50', Money::format(1234567.5, 'INR'), 'lakh grouping for INR');
    eq('¥1,200', Money::format(1200, 'JPY'));
    eq('CHF 12.00', Money::format(12, 'CHF'));
    eq('Free', Money::format(0, 'EUR', true));
    eq('€9.50', Money::format(9.5, 'EUR'));
    eq(true, str_starts_with(Money::format(-5, 'USD'), '−'), 'negative sign');
    eq('1,000', Money::group('1000', true));
    eq('1,23,45,678', Money::group('12345678', true));
    eq('1,234,567.89', Money::group('1234567.89'));
    eq(true, Money::isValidCode('aed') && !Money::isValidCode('US'));
});

// ---------------------------------------------------------------- tax invoices
test('tax split is tax-inclusive', function () {
    $s = Tax::split(118, 18);
    eq(100.0, $s['net']);
    eq(18.0, $s['tax']);
    eq(['net' => 50.0, 'tax' => 0.0], Tax::split(50, 0));
    eq(true, Tax::split(10, 10)['net'] + Tax::split(10, 10)['tax'] === 10.0, 'net + tax = gross');
});
test('tax profile validation is loose and length/charset only', function () {
    [$clean, $errs] = Tax::validate(['legal_name' => 'Acme Foods LLP', 'registration_number' => '27ab cde1234f1z5', 'tax_rate' => '18', 'tax_label' => 'GST']);
    eq([], $errs);
    eq('27ABCDE1234F1Z5', $clean['registration_number'], 'normalised: upper-case, no spaces');
    eq(18.0, $clean['tax_rate']);
    [, $errs] = Tax::validate(['legal_name' => 'X', 'registration_number' => 'bad reg!', 'tax_rate' => 0]);
    eq(true, isset($errs['registration_number']));
    [, $errs] = Tax::validate(['legal_name' => 'X', 'tax_rate' => 150]);
    eq(true, isset($errs['tax_rate']));
    [, $errs] = Tax::validate(['tax_rate' => 5]);
    eq(true, isset($errs['legal_name']), 'a rate needs a legal name');
    [, $errs] = Tax::validate(['sac_code' => 'x y']);
    eq(true, isset($errs['sac_code']));
});

// ---------------------------------------------------------------- Razorpay webhook signatures (fixture bodies, no network)
test('razorpay signature verifies the raw body', function () {
    $body = '{"event":"subscription.charged","payload":{"subscription":{"entity":{"id":"sub_1"}}}}';
    $secret = 'whsec_test_123';
    $sig = hash_hmac('sha256', $body, $secret);
    eq(true, RazorpayGateway::verifySignature($body, $sig, $secret));
    eq(true, RazorpayGateway::verifySignature($body, strtoupper($sig), $secret), 'hex case-insensitive');
    eq(false, RazorpayGateway::verifySignature($body . ' ', $sig, $secret), 'tampered body');
    eq(false, RazorpayGateway::verifySignature($body, hash_hmac('sha256', $body, 'other'), $secret), 'wrong secret');
    eq(false, RazorpayGateway::verifySignature($body, '', $secret), 'missing header');
    eq(false, RazorpayGateway::verifySignature($body, $sig, ''), 'unconfigured secret never passes');
});
test('razorpay totals and plan limits', function () {
    eq(120, RazorpayGateway::totalCount('month'));
    eq(10, RazorpayGateway::totalCount('year'));
});

// ---------------------------------------------------------------- PayPal webhook helpers (no network)
test('paypal cert url must be paypal https', function () {
    eq(true, PaypalGateway::certUrlAllowed('https://api.paypal.com/v1/notifications/certs/CERT-1'));
    eq(true, PaypalGateway::certUrlAllowed('https://api.sandbox.paypal.com/v1/notifications/certs/CERT-1'));
    eq(false, PaypalGateway::certUrlAllowed('http://api.paypal.com/cert'), 'plain http');
    eq(false, PaypalGateway::certUrlAllowed('https://paypal.com.evil.net/cert'), 'look-alike host');
    eq(false, PaypalGateway::certUrlAllowed('https://evilpaypal.com/cert'), 'suffix without dot');
    eq(false, PaypalGateway::certUrlAllowed('not a url'));
});
test('paypal verification body requires all transmission headers', function () {
    $event = ['id' => 'WH-1', 'event_type' => 'BILLING.SUBSCRIPTION.CANCELLED'];
    $headers = [
        'paypal-auth-algo' => 'SHA256withRSA', 'paypal-cert-url' => 'https://api.paypal.com/v1/notifications/certs/C',
        'paypal-transmission-id' => 'tid', 'paypal-transmission-sig' => 'sig', 'paypal-transmission-time' => '2026-06-01T00:00:00Z',
    ];
    $body = PaypalGateway::verificationBody($headers, $event, 'WEBHOOK-ID');
    eq('WEBHOOK-ID', $body['webhook_id']);
    eq('tid', $body['transmission_id']);
    eq($event, $body['webhook_event']);
    $missing = $headers;
    unset($missing['paypal-transmission-sig']);
    $threw = false;
    try {
        PaypalGateway::verificationBody($missing, $event, 'W');
    } catch (RuntimeException) {
        $threw = true;
    }
    eq(true, $threw, 'missing signature header is rejected');
    $badCert = $headers;
    $badCert['paypal-cert-url'] = 'https://attacker.example/cert';
    $threw = false;
    try {
        PaypalGateway::verificationBody($badCert, $event, 'W');
    } catch (RuntimeException) {
        $threw = true;
    }
    eq(true, $threw, 'untrusted cert host is rejected');
});
test('paypal distinguishes the activation sale from renewals', function () {
    eq(true, PaypalGateway::isActivationSale('2026-01-01 00:05:00', '2026-01-01 00:00:00'), 'first payment');
    eq(false, PaypalGateway::isActivationSale('2026-02-01 00:00:00', '2026-01-01 00:00:00'), 'renewal at period end');
    eq(true, PaypalGateway::isActivationSale('2026-02-01 00:00:00', null), 'unknown subscription treated as activation');
});

// ---------------------------------------------------------------- gateway registry
test('live gateways are registered for selection', function () {
    eq(RazorpayGateway::class, \App\Services\Billing::LIVE_GATEWAYS['razorpay']);
    eq(PaypalGateway::class, \App\Services\Billing::LIVE_GATEWAYS['paypal']);
    eq(true, isset(\App\Services\Billing::LIVE_GATEWAYS['stripe']));
});

// ---------------------------------------------------------------- orders-lite
test('order reference format and normalisation', function () {
    $ref = Orders::newRef();
    eq(1, preg_match('/^OR-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{8}$/', $ref), 'shape and no look-alikes');
    eq('OR-7K2M9QXA', Orders::normaliseRef(' or-7k2m 9qxa '));
    eq('', Orders::normaliseRef('7K2M9QXA'), 'prefix required');
    eq('', Orders::normaliseRef('OR-1'));
});
test('phone digits and item line parsing', function () {
    eq('919876543210', Orders::phoneDigits('+91 98765-43210'));
    eq([
        ['title' => 'Chai', 'qty' => 2],
        ['title' => 'Samosa', 'qty' => 1],
        ['title' => 'Lassi', 'qty' => 3],
    ], Orders::parseItemLines("2× Chai\n\n Samosa \n3 x  Lassi"));
});
test('order validation covers catalog selection, free text and pickup', function () {
    $now = new DateTimeImmutable('2026-06-01 10:00:00', new DateTimeZone('UTC'));
    $settings = ['pickup' => true, 'notice_hours' => 2, 'use_catalog' => true];
    $catalog = [5 => ['title' => 'Masala dosa'], 7 => ['title' => 'Filter coffee']];
    $base = ['name' => 'Asha', 'phone' => '+91 98765 43210', 'catalog' => ['5' => '2', '7' => '0']];

    [$clean, $err] = Orders::validate($base, $settings, $catalog, $now);
    eq(null, $err);
    eq([['title' => 'Masala dosa', 'qty' => 2, 'catalog_item_id' => 5]], $clean['items'], 'zero-qty rows are skipped');
    eq(null, $clean['pickup_at']);

    [$clean, $err] = Orders::validate($base + ['items_text' => "1 x Extra chutney"], $settings, $catalog, $now);
    eq(2, count($clean['items']));
    eq(null, $clean['items'][1]['catalog_item_id']);

    [, $err] = Orders::validate(['name' => 'Asha', 'phone' => '98765 43210'], $settings, $catalog, $now);
    eq('Please choose at least one item.', $err);

    [, $err] = Orders::validate(array_merge($base, ['catalog' => ['99' => '1']]), $settings, $catalog, $now);
    eq(true, is_string($err), 'unknown catalog id is refused');

    [, $err] = Orders::validate($base + ['email' => 'not-an-email'], $settings, $catalog, $now);
    eq(true, is_string($err));

    [, $err] = Orders::validate(array_merge($base, ['phone' => '123']), $settings, $catalog, $now);
    eq('Please enter a phone number.', $err);

    [, $err] = Orders::validate($base + ['pickup_at' => '2026-06-01T11:00'], $settings, $catalog, $now);
    eq(true, is_string($err), 'inside the notice window');

    [$clean, $err] = Orders::validate($base + ['pickup_at' => '2026-06-01T13:00'], $settings, $catalog, $now);
    eq(null, $err);
    eq('2026-06-01 13:00:00', $clean['pickup_at']);

    [, $err] = Orders::validate($base + ['pickup_at' => '2026-07-01T13:00'], $settings, $catalog, $now);
    eq(true, is_string($err), 'beyond 14 days');

    [, $err] = Orders::validate($base, ['pickup' => true, 'notice_hours' => 0, 'use_catalog' => false], $catalog, $now);
    eq('Please choose at least one item.', $err, 'catalog disabled: selection ignored');
});
test('order status transitions', function () {
    eq(true, Orders::canTransition('new', 'confirmed'));
    eq(true, Orders::canTransition('ready', 'completed'));
    eq(false, Orders::canTransition('new', 'completed'), 'no skipping steps');
    eq(false, Orders::canTransition('completed', 'cancelled'), 'terminal');
    eq(false, Orders::canTransition('cancelled', 'new'));
    eq(false, Orders::canTransition('bogus', 'new'));
});

// ---------------------------------------------------------------- template marketplace
test('marketplace template validation', function () {
    [$clean, $errs] = Marketplace::validateTemplate(['title' => 'Cafe Warm', 'hero' => 'split', 'cards' => 'grid', 'tier' => 'free']);
    eq([], $errs);
    eq(['hero' => 'split', 'cards' => 'grid'], $clean['layout']);
    [, $errs] = Marketplace::validateTemplate(['title' => 'ab', 'hero' => 'diagonal', 'cards' => 'grid']);
    eq(true, isset($errs['title']) && isset($errs['hero']));
    [, $errs] = Marketplace::validateTemplate(['title' => 'Valid name', 'hero' => 'center', 'cards' => 'list', 'tier' => 'gold']);
    eq(true, isset($errs['tier']));
});
test('marketplace designer and revenue share validation', function () {
    [, $errs] = Marketplace::validateDesigner(['display_name' => 'A', 'contact_email' => 'x@example.com']);
    eq(true, isset($errs['display_name']));
    [, $errs] = Marketplace::validateDesigner(['display_name' => 'Studio Pine', 'contact_email' => 'x@example.com', 'website' => 'http://insecure.example']);
    eq(true, isset($errs['website']), 'https only');
    eq(null, Marketplace::validateShare(101));
    eq(70.5, Marketplace::validateShare('70.5'));
    eq(null, Marketplace::validateShare('lots'));
});
test('marketplace lifecycle guards and template key', function () {
    eq('mp-7', Marketplace::templateKey(7));
    eq(true, Marketplace::canAct('submitted', 'approve'));
    eq(false, Marketplace::canAct('draft', 'approve'), 'must be submitted first');
    eq(true, Marketplace::canAct('rejected', 'submit'), 'rejected items can be resubmitted');
    eq(true, Marketplace::canAct('unpublished', 'publish'));
    eq(false, Marketplace::canAct('published', 'submit'));
});
test('order lookups match phones with or without country code', function () {
    eq(true, Orders::phoneMatches('919876543210', '9876543210'), 'national number typed');
    eq(true, Orders::phoneMatches('919876543210', '919876543210'));
    eq(false, Orders::phoneMatches('919876543210', '9876543211'), 'different line');
    eq(false, Orders::phoneMatches('919876543210', '123456'), 'too short to trust');
    eq(false, Orders::phoneMatches('', '9876543210'));
});
