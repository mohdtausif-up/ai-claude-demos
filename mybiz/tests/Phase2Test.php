<?php
declare(strict_types=1);

use App\Services\Billing;
use App\Services\Captcha;
use App\Services\Coupons;
use App\Services\Flags;
use App\Services\Ics;
use App\Services\LeadForm;
use App\Services\Payments\StripeGateway;
use App\Services\Pdf;

$utc = new DateTimeZone('UTC');

// ---------------------------------------------------------------- billing math
test('proration credit = unused share of the period', function () use ($utc) {
    $now = new DateTimeImmutable('2026-06-16 00:00:00', $utc);
    eq(4.5, Billing::prorationCredit(9.0, '2026-06-01 00:00:00', '2026-07-01 00:00:00', $now), 'half a 30-day month');
    eq(9.0, Billing::prorationCredit(9.0, '2026-06-16 00:00:00', '2026-07-16 00:00:00', $now), 'period just started');
    eq(0.0, Billing::prorationCredit(9.0, '2026-05-01 00:00:00', '2026-06-01 00:00:00', $now), 'period over');
    eq(0.0, Billing::prorationCredit(0.0, '2026-06-01 00:00:00', '2026-07-01 00:00:00', $now), 'trial / free');
});
test('interval arithmetic', function () use ($utc) {
    $d = new DateTimeImmutable('2026-01-15 10:00:00', $utc);
    eq('2026-02-15 10:00:00', Billing::addInterval($d, 'month')->format('Y-m-d H:i:s'));
    eq('2027-01-15 10:00:00', Billing::addInterval($d, 'year')->format('Y-m-d H:i:s'));
});
test('invoice number', function () {
    eq('BP-2026-000042', Billing::invoiceNumber(42, '2026'));
});

// ---------------------------------------------------------------- coupons
test('coupon discounts', function () {
    eq(2.7, Coupons::discount(['type' => 'percent', 'value' => 30], 9.0));
    eq(9.0, Coupons::discount(['type' => 'fixed', 'value' => 20], 9.0), 'fixed never exceeds price');
    eq(0.0, Coupons::discount(['type' => 'trial', 'value' => 30], 9.0));
    eq(9.0, Coupons::discount(['type' => 'percent', 'value' => 150], 9.0), 'percent clamped to 100');
});
test('coupon validity rules', function () use ($utc) {
    $now = new DateTimeImmutable('2026-06-01 00:00:00', $utc);
    $c = ['is_active' => 1, 'expires_at' => null, 'max_redemptions' => null, 'redemptions' => 0, 'plan_id' => null];
    eq(null, Coupons::check($c, 2, false, $now));
    eq(true, Coupons::check(null, 2, false, $now) !== null, 'unknown');
    eq(true, Coupons::check(['is_active' => 0] + $c, 2, false, $now) !== null, 'inactive');
    eq(true, Coupons::check(['expires_at' => '2026-05-31 23:59:59'] + $c, 2, false, $now) !== null, 'expired');
    eq(true, Coupons::check(['max_redemptions' => 5, 'redemptions' => 5] + $c, 2, false, $now) !== null, 'used up');
    eq(true, Coupons::check(['plan_id' => 3] + $c, 2, false, $now) !== null, 'wrong plan');
    eq(true, Coupons::check($c, 2, true, $now) !== null, 'already redeemed by user');
});

// ---------------------------------------------------------------- webhooks
test('Stripe signature verification', function () {
    $secret = 'whsec_test';
    $body = '{"id":"evt_1","type":"invoice.paid"}';
    $t = 1700000000;
    $sig = hash_hmac('sha256', "$t.$body", $secret);
    eq(true, StripeGateway::verifySignature($body, "t=$t,v1=$sig", $secret, $t + 10));
    eq(false, StripeGateway::verifySignature($body . ' ', "t=$t,v1=$sig", $secret, $t + 10), 'tampered body');
    eq(false, StripeGateway::verifySignature($body, "t=$t,v1=$sig", 'other', $t + 10), 'wrong secret');
    eq(false, StripeGateway::verifySignature($body, "t=$t,v1=$sig", $secret, $t + 1000), 'replay outside tolerance');
    eq(true, StripeGateway::verifySignature($body, "t=$t,v1=bad,v1=$sig", $secret, $t), 'multiple v1 signatures');
});
test('minor units', function () {
    eq(900, StripeGateway::toMinor(9.0, 'usd'));
    eq(500, StripeGateway::toMinor(500.0, 'JPY'));
    eq(9.99, StripeGateway::fromMinor(999, 'usd'));
});

// ---------------------------------------------------------------- captcha (no consume → no DB)
test('captcha accepts the right answer and rejects tampering', function () {
    $c = Captcha::issue();
    preg_match('/(\d) \+ (\d)/', $c['question'], $m);
    $answer = (string)((int)$m[1] + (int)$m[2]);
    eq(true, Captcha::verify($c['token'], $answer, false));
    eq(false, Captcha::verify($c['token'], (string)((int)$answer + 1), false), 'wrong answer');
    eq(false, Captcha::verify($c['token'] . 'x', $answer, false), 'bad signature');
    eq(false, Captcha::verify('garbage', $answer, false));
});

// ---------------------------------------------------------------- flags
test('feature flag modes', function () {
    eq(true, Flags::decide(['key' => 'x', 'mode' => 'all', 'percent' => 0, 'user_ids' => null], null));
    eq(false, Flags::decide(['key' => 'x', 'mode' => 'off', 'percent' => 0, 'user_ids' => null], 1));
    eq(false, Flags::decide(null, 1));
    eq(true, Flags::decide(['key' => 'x', 'mode' => 'users', 'percent' => 0, 'user_ids' => '[3,7]'], 7));
    eq(false, Flags::decide(['key' => 'x', 'mode' => 'users', 'percent' => 0, 'user_ids' => '[3,7]'], 8));
    eq(true, Flags::decide(['key' => 'x', 'mode' => 'percent', 'percent' => 100, 'user_ids' => null], 5));
    eq(false, Flags::decide(['key' => 'x', 'mode' => 'percent', 'percent' => 0, 'user_ids' => null], 5));
});
test('percent rollout is stable and roughly proportional', function () {
    eq(Flags::bucket('beta', 42), Flags::bucket('beta', 42), 'deterministic');
    $in = 0;
    for ($u = 1; $u <= 2000; $u++) {
        $in += Flags::bucket('beta', $u) < 25 ? 1 : 0;
    }
    eq(true, $in > 400 && $in < 600, "25% bucket got $in/2000");
});

// ---------------------------------------------------------------- calendar
test('ics timezone conversion and folding', function () {
    eq('20261231T143000Z', Ics::utc('2026-12-31 20:00:00', 'Asia/Kolkata'));
    $ics = Ics::event(['id' => 1, 'title' => 'New Year, Party; Live', 'description' => str_repeat('x', 200), 'starts_at' => '2026-12-31 20:00:00', 'ends_at' => null, 'venue' => 'Hall'],
        ['name' => 'Café', 'timezone' => 'Asia/Kolkata'], 'https://example.test/cafe');
    eq(true, str_contains($ics, 'DTEND:20261231T173000Z'), '3h default duration');
    eq(true, str_contains($ics, 'SUMMARY:New Year\, Party\; Live'), 'escaped text');
    $max = max(array_map('strlen', explode("\r\n", $ics)));
    eq(true, $max <= 75, "lines folded (max $max)");
});

// ---------------------------------------------------------------- lead form + csv + pdf
test('lead custom field parser', function () {
    $f = LeadForm::parseFields("Party size | select | required | 2, 4, 6\nDate | date | optional\n\n | text\nNotes");
    eq(3, count($f));
    eq(['label' => 'Party size', 'type' => 'select', 'required' => true, 'options' => ['2', '4', '6']], $f[0]);
    eq('date', $f[1]['type']);
    eq(['label' => 'Notes', 'type' => 'text', 'required' => false, 'options' => []], $f[2]);
    eq('text', LeadForm::parseFields('X | select | required')[0]['type'], 'select without options → text');
});
test('csv injection guard', function () {
    eq("'=HYPERLINK(1)", LeadForm::csvCell('=HYPERLINK(1)'));
    eq('Hello', LeadForm::csvCell('Hello'));
    eq('+91 98765 43210', LeadForm::csvCell('+91 98765 43210'), 'phone numbers untouched');
    eq("'+1+cmd|' /C calc'!A0", LeadForm::csvCell("+1+cmd|' /C calc'!A0"), 'formula after + still escaped');
    eq("'-2+3", LeadForm::csvCell('-2+3'));
});
test('pdf writer produces a structurally valid file', function () {
    $pdf = (new Pdf())->text(50, 50, 'Invoice (test) € 9.00 — ok', 12, true)->line(50, 60, 300, 60)->rect(50, 70, 100, 20, [0, 0, 1])->output();
    eq('%PDF-1.4', substr($pdf, 0, 8));
    eq(true, str_ends_with($pdf, '%%EOF'));
    preg_match('/startxref\n(\d+)/', $pdf, $m);
    eq('xref', substr($pdf, (int)$m[1], 4), 'startxref points at xref table');
    eq(true, str_contains($pdf, '\\(test\\)'), 'parentheses escaped');
});
