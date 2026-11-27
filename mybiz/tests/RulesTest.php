<?php
declare(strict_types=1);

use App\Services\Contrast;
use App\Services\EventStatus;
use App\Services\Hours;
use App\Services\LimitText;
use App\Services\Profanity;
use App\Services\Slug;
use App\Services\Totp;

// ---------------------------------------------------------------- slug rules (FR-B1)
test('valid slugs', function () {
    foreach (['abc', 'blue-door-cafe', 'shop24', str_repeat('a', 40)] as $s) {
        eq(null, Slug::validate($s), $s);
    }
});
test('invalid slugs', function () {
    foreach (['ab', str_repeat('a', 41), 'Blue', 'a_b', '-abc', 'abc-', 'a--b', 'café', 'a b'] as $s) {
        eq(true, Slug::validate($s) !== null, $s);
    }
});
test('reserved slugs rejected', function () {
    foreach (['admin', 'login', 'api', 'plans', 'assets', 'www', 'dashboard'] as $s) {
        eq(true, str_contains((string)Slug::validate($s), 'reserved'), $s);
    }
    eq(true, Slug::validate('mybrand', ['mybrand']) !== null, 'admin-configured reserved');
});
test('slugify', function () {
    eq('blue-door-cafe', Slug::slugify('  Blue Door Café! '));
    eq('joe-s-pizza-co', Slug::slugify("Joe's Pizza & Co."));
});

// ---------------------------------------------------------------- event status (no cron dependency)
$tz = new DateTimeZone('Asia/Kolkata');
$now = new DateTimeImmutable('2026-06-01 18:00:00', $tz);
test('event upcoming / live / past', function () use ($now) {
    eq('upcoming', EventStatus::compute('2026-06-02 10:00:00', null, null, $now));
    eq('live', EventStatus::compute('2026-06-01 17:00:00', '2026-06-01 20:00:00', null, $now));
    eq('past', EventStatus::compute('2026-05-30 10:00:00', '2026-05-30 12:00:00', null, $now));
});
test('event without end lasts 3 hours', function () use ($now) {
    eq('live', EventStatus::compute('2026-06-01 15:30:00', null, null, $now));
    eq('past', EventStatus::compute('2026-06-01 14:59:00', null, null, $now));
});
test('event override and cancellation', function () use ($now) {
    eq('cancelled', EventStatus::compute('2026-06-02 10:00:00', null, 'cancelled', $now));
    eq('live', EventStatus::compute('2026-06-02 10:00:00', null, 'live', $now));
});
test('past event visibility: hidden on free, archived on premium', function () use ($now) {
    eq(false, EventStatus::isVisible('past', false, null, $now));
    eq(true, EventStatus::isVisible('past', true, null, $now));
    eq(false, EventStatus::isVisible('past', true, '2026-06-01 10:00:00', $now), 'archive expiry');
    eq(true, EventStatus::isVisible('upcoming', false, null, $now));
});

// ---------------------------------------------------------------- opening hours (timezone-aware)
$week = [];
foreach (range(1, 7) as $d) {
    $week[$d] = ['opens' => '09:00:00', 'closes' => '18:00:00', 'is_closed' => $d === 7 ? 1 : 0];
}
test('open now / closing soon / closed', function () use ($week, $tz) {
    // 2026-06-01 is a Monday
    eq(true, Hours::status($week, [], new DateTimeImmutable('2026-06-01 10:00', $tz))['open']);
    $soon = Hours::status($week, [], new DateTimeImmutable('2026-06-01 17:45', $tz));
    eq(true, $soon['closing_soon']);
    eq(false, Hours::status($week, [], new DateTimeImmutable('2026-06-01 19:00', $tz))['open']);
    eq('Closed · opens tomorrow at 9:00 AM', Hours::status($week, [], new DateTimeImmutable('2026-06-01 19:00', $tz))['label']);
    eq('Closed · opens today at 9:00 AM', Hours::status($week, [], new DateTimeImmutable('2026-06-01 07:00', $tz))['label']);
});
test('sunday closed → next opening monday', function () use ($week, $tz) {
    $r = Hours::status($week, [], new DateTimeImmutable('2026-06-06 19:00', $tz)); // Saturday evening
    eq('Closed · opens Mon at 9:00 AM', $r['label']);
});
test('overnight hours (18:00–02:00)', function () use ($tz) {
    $w = [];
    foreach (range(1, 7) as $d) {
        $w[$d] = ['opens' => '18:00', 'closes' => '02:00', 'is_closed' => 0];
    }
    eq(true, Hours::status($w, [], new DateTimeImmutable('2026-06-02 01:00', $tz))['open'], 'after midnight');
    eq(true, Hours::status($w, [], new DateTimeImmutable('2026-06-01 23:00', $tz))['open'], 'before midnight');
    eq(false, Hours::status($w, [], new DateTimeImmutable('2026-06-02 03:00', $tz))['open']);
});
test('special day closure overrides weekly hours', function () use ($week, $tz) {
    $special = ['2026-06-01' => ['opens' => null, 'closes' => null, 'is_closed' => 1]];
    eq(false, Hours::status($week, $special, new DateTimeImmutable('2026-06-01 10:00', $tz))['open']);
});
test('no hours configured → null', function () use ($tz) {
    eq(null, Hours::status([], [], new DateTimeImmutable('now', $tz)));
});

// ---------------------------------------------------------------- misc
test('TOTP matches RFC 6238 test vector', function () {
    $secret = Totp::base32Encode('12345678901234567890');
    eq('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
    eq('287082', Totp::code($secret, intdiv(59, 30)));
    eq(true, Totp::verify($secret, '287082', 1, 59));
    eq(false, Totp::verify($secret, '000000', 1, 59));
});
test('limit text', function () {
    eq('Up to 10 items · Up to 3 categories', LimitText::describe(['items' => 10, 'categories' => 3], ['items' => 'items', 'categories' => 'categories']));
    eq('Unlimited active events · past events archive', LimitText::describe(['active' => -1, 'archive' => true], ['active' => 'active events', 'archive' => 'past events archive']));
    eq('', LimitText::describe(['archive' => false], ['archive' => 'past events archive']));
});
test('contrast check (WCAG)', function () {
    eq(21.0, round(Contrast::ratio('#000000', '#ffffff'), 1));
    eq(true, Contrast::inkFor('#0b6bcb')[1], 'ocean primary is AA with white');
    eq(false, Contrast::inkFor('#ffff66')[0] === '#ffffff', 'yellow gets dark ink');
});
test('profanity mask', function () {
    eq('This is s***', Profanity::clean('This is shit'));
    eq('Great food!', Profanity::clean('Great food!'));
});
