<?php
declare(strict_types=1);

use App\Services\AdminAcl;
use App\Services\Booking;
use App\Services\CatalogCsv;
use App\Services\CategoryPack;
use App\Services\Contrast;
use App\Services\Embeds;
use App\Services\Referrals;
use App\Services\SeoAudit;
use App\Services\Sites;

// ---------------------------------------------------------------- design system: every theme passes WCAG AA
$design = require APP_PATH . '/Data/design.php';
test('8 templates and 18 themes; every template has a stylesheet', function () use ($design) {
    eq(8, count($design['templates']));
    eq(18, count($design['themes']));
    foreach ($design['templates'] as [$key]) {
        eq(true, is_file(PUBLIC_PATH . "/assets/css/templates/$key.css"), "$key.css");
    }
});
test('theme contrast (text/bg, muted/bg, ink/primary ≥ 4.5:1)', function () use ($design) {
    foreach ($design['themes'] as [$key, , , $t]) {
        eq(true, Contrast::ratio($t['--text'], $t['--bg']) >= 4.5, "$key text/bg");
        eq(true, Contrast::ratio($t['--text'], $t['--surface']) >= 4.5, "$key text/surface");
        eq(true, Contrast::ratio($t['--muted'], $t['--bg']) >= 4.5, "$key muted/bg " . round(Contrast::ratio($t['--muted'], $t['--bg']), 2));
        eq(true, Contrast::ratio($t['--primary-ink'], $t['--primary']) >= 4.5, "$key ink/primary " . round(Contrast::ratio($t['--primary-ink'], $t['--primary']), 2));
    }
});

// ---------------------------------------------------------------- category packs
$packs = CategoryPack::defaults();
test('six category packs v1', function () use ($packs) {
    foreach (['restaurant', 'hotel', 'sports', 'flowers', 'salon', 'gym'] as $k) {
        eq(true, isset($packs[$k]['labels'], $packs[$k]['booking']['mode'], $packs[$k]['order']), $k);
    }
});
test('pack applied to a collection spec', function () use ($packs) {
    $spec = ['name' => 'catalog_items', 'fields' => [
        ['name' => 'title', 'type' => 'text'], ['name' => 'tags', 'type' => 'tags', 'options' => [['value' => 'veg', 'label' => 'Veg']]],
    ]];
    $hotel = CategoryPack::applySpec($spec, $packs['hotel']);
    eq(true, in_array('wifi', array_column($hotel['fields'][1]['options'], 'value'), true), 'room amenities replace tags');
    $cap = array_values(array_filter($hotel['fields'], fn($f) => $f['name'] === 'capacity'))[0];
    eq(true, $cap['attr'], 'extra field stored in attrs');
    eq($spec, CategoryPack::applySpec($spec, []), 'no pack → unchanged');
});
test('describe attrs for public rendering', function () use ($packs) {
    eq(['Spice level' => 'Hot 🌶🌶🌶', 'Allergens' => 'nuts'], CategoryPack::describeAttrs($packs['restaurant'], 'catalog_items', ['spice_level' => 'hot', 'allergens' => 'nuts', 'junk' => 'x']));
    eq([], CategoryPack::describeAttrs($packs['restaurant'], 'catalog_items', null));
});

// ---------------------------------------------------------------- embeds (only parsed IDs, never raw HTML)
test('video URL parsing', function () {
    eq('dQw4w9WgXcQ', Embeds::video('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10')['id']);
    eq('dQw4w9WgXcQ', Embeds::video('https://youtu.be/dQw4w9WgXcQ')['id']);
    eq('dQw4w9WgXcQ', Embeds::video('https://youtube.com/shorts/dQw4w9WgXcQ')['id']);
    eq('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0', Embeds::video('https://m.youtube.com/watch?v=dQw4w9WgXcQ')['embed']);
    eq('76979871', Embeds::video('https://vimeo.com/76979871')['id']);
    eq(null, Embeds::video('https://evil.example/watch?v=dQw4w9WgXcQ'));
    eq(null, Embeds::video('javascript:alert(1)'));
    eq(null, Embeds::video('https://www.youtube.com/watch?v=short'));
});
test('instagram & facebook embeds', function () {
    eq('https://www.instagram.com/p/CxYz123AbC/embed', Embeds::instagram('https://www.instagram.com/p/CxYz123AbC/?igsh=1'));
    eq(null, Embeds::instagram('https://instagram.com.evil.com/p/abc123/'));
    eq(true, str_starts_with((string)Embeds::facebookPage('https://facebook.com/bluedoorcafe'), 'https://www.facebook.com/plugins/page.php?href=https%3A%2F%2Fwww.facebook.com%2Fbluedoorcafe'));
    eq(null, Embeds::facebookPage('https://facebook.com/'));
});

// ---------------------------------------------------------------- bookings
$tz = new DateTimeZone('Asia/Kolkata');
$now = new DateTimeImmutable('2026-06-01 10:00:00', $tz);
$table = ['mode' => 'table', 'notice_hours' => 2, 'max_days_ahead' => 60, 'max_party' => 10, 'services' => [], 'cta' => '', 'intro' => ''];
test('table booking validation', function () use ($table, $now) {
    [$ok] = Booking::validate(['date' => '2026-06-01', 'time' => '19:30', 'party_size' => 4], $table, $now);
    eq(['date' => '2026-06-01', 'time' => '19:30', 'end_date' => null, 'party_size' => 4, 'service' => ''], $ok);
    eq(true, Booking::validate(['date' => '2026-06-01', 'time' => '11:00', 'party_size' => 2], $table, $now)[1] !== null, 'inside notice window');
    eq(true, Booking::validate(['date' => '2026-06-02', 'time' => '19:00', 'party_size' => 11], $table, $now)[1] !== null, 'party too big');
    eq(true, Booking::validate(['date' => '2026-09-01', 'time' => '19:00', 'party_size' => 2], $table, $now)[1] !== null, 'too far ahead');
    eq(true, Booking::validate(['date' => 'nope', 'time' => '19:00'], $table, $now)[1] !== null, 'bad date');
    eq(true, Booking::validate(['date' => '2026-06-02', 'party_size' => 2], $table, $now)[1] !== null, 'time required');
});
test('stay & appointment validation', function () use ($table, $now) {
    $stay = ['mode' => 'stay'] + $table;
    eq('2026-06-12', Booking::validate(['date' => '2026-06-10', 'end_date' => '2026-06-12', 'party_size' => 2], $stay, $now)[0]['end_date']);
    eq(true, Booking::validate(['date' => '2026-06-10', 'end_date' => '2026-06-10', 'party_size' => 2], $stay, $now)[1] !== null, 'checkout after checkin');
    $appt = ['mode' => 'appointment', 'services' => ['Haircut', 'Facial']] + $table;
    eq('Facial', Booking::validate(['date' => '2026-06-03', 'time' => '15:00', 'service' => 'Facial'], $appt, $now)[0]['service']);
    eq(true, Booking::validate(['date' => '2026-06-03', 'time' => '15:00', 'service' => 'Massage'], $appt, $now)[1] !== null, 'unknown service');
});

// ---------------------------------------------------------------- SEO, CSV, scheduling, ACL, referrals
test('SEO score', function () {
    $perfect = ['title' => str_repeat('a', 40), 'description' => str_repeat('b', 120), 'has_image' => true, 'about_len' => 300, 'has_address' => true,
        'has_phone' => true, 'has_hours' => true, 'reviews' => 5, 'photos' => 10, 'captioned' => 9, 'social' => 2, 'published' => true];
    eq(100, SeoAudit::score($perfect)['score']);
    $r = SeoAudit::score(['title' => 'Cafe'] + $perfect);
    eq(88, $r['score']);
    eq(false, $r['checks'][0]['ok']);
});
test('catalog CSV parsing', function () {
    $csv = "\xEF\xBB\xBFTitle,Price,Category,Tags,Available,Description\nMasala Dosa,\"₹ 1,200\",Breakfast,veg|bestseller|bogus,yes,Crispy\n,,,,,\nFilter Coffee,abc,Drinks,,no,\n";
    $p = CatalogCsv::parse($csv, ['veg', 'bestseller']);
    eq(2, count($p['rows']));
    eq(1200.0, $p['rows'][0]['price']);
    eq(['veg', 'bestseller'], $p['rows'][0]['tags']);
    eq(null, $p['rows'][1]['price'], 'invalid price dropped');
    eq(0, $p['rows'][1]['is_available']);
    eq(1, count($p['errors']));
    eq(true, CatalogCsv::parse("name,price\nX,1", [])['errors'] !== [], 'title column required');
});
test('section schedule window', function () {
    eq(true, Sites::inSchedule([], '2026-06-01 10:00:00'));
    eq(false, Sites::inSchedule(['show_from' => '2026-06-02 00:00:00'], '2026-06-01 10:00:00'));
    eq(true, Sites::inSchedule(['show_from' => '2026-05-01 00:00:00', 'show_until' => '2026-06-02 00:00:00'], '2026-06-01 10:00:00'));
    eq(false, Sites::inSchedule(['show_until' => '2026-06-01 10:00:00'], '2026-06-01 10:00:00'), 'until is exclusive');
});
test('admin role permissions', function () {
    eq(true, AdminAcl::can('super', 'backups.write'));
    eq(true, AdminAcl::can('finance', 'billing.write'));
    eq(false, AdminAcl::can('finance', 'users.write'));
    eq(true, AdminAcl::can('moderator', 'reports.write'));
    eq(false, AdminAcl::can('moderator', 'billing.read'));
    eq(true, AdminAcl::can('support', 'users.write'));
    eq(false, AdminAcl::can('support', 'plans.write'));
    eq(false, AdminAcl::can('nobody', 'dashboard.read'));
    eq('billing', AdminAcl::areaForPath('/admin/coupons'));
});
test('referral domain rules', function () {
    eq('acme.in', Referrals::domain('a@Acme.in'));
    eq(true, Referrals::isPublicMail('x@gmail.com'));
    eq(false, Referrals::isPublicMail('x@acme.in'));
});
