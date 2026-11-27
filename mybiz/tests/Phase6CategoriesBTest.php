<?php
declare(strict_types=1);

use App\Services\CatModules;
use App\Services\FeatureRegistry;
use App\Services\Money;

/** Render a feature's public partial with the given data (no network, no DB). */
function cat_render(string $key, array $data, array $site = ['slug' => 'demo', 'name' => 'Demo'], array $ctx = []): string
{
    $file = FeatureRegistry::path($key, 'render.php');
    $ctx += ['preview' => false];
    ob_start();
    (static function (string $file, array $data, array $site, array $ctx): void {
        include $file;
    })($file, $data, $site, $ctx);
    return (string)ob_get_clean();
}

// ---------------------------------------------------------------- health badges (owner-chosen whitelist)
test('health badges keep only whitelisted keys, in list order', function () {
    eq(['sterilised_tools', 'single_use'], CatModules::cleanBadges(['single_use', 'bogus', 'sterilised_tools', 'sterilised_tools']));
    eq([], CatModules::cleanBadges('not-an-array'));
    eq([], CatModules::cleanBadges([]));
});
test('health badge rendering escapes and shows only chosen labels', function () {
    $html = cat_render('health_badges', ['badges' => [['key' => 'single_use', 'label' => CatModules::HEALTH_BADGES['single_use']]]], ['slug' => 'demo', 'name' => 'Demo']);
    eq(true, str_contains($html, 'Single-use disposables'));
    eq(false, str_contains($html, 'Female staff'), 'unchosen badges are not shown');
    eq(false, (bool)preg_match('#<script(?![^>]*\ssrc=)#i', $html), 'no inline script');
});

// ---------------------------------------------------------------- donation link (https only, no payments)
test('donation URL must be https', function () {
    eq('https://example.org/give', CatModules::cleanUrl(' https://example.org/give '));
    eq(null, CatModules::cleanUrl('http://example.org/give'));
    eq(null, CatModules::cleanUrl('javascript:alert(1)'));
    eq(null, CatModules::cleanUrl('data:text/html,hi'));
    eq(null, CatModules::cleanUrl('https://'));
    eq(null, CatModules::cleanUrl(''));
    eq('example.org', CatModules::urlHost('https://example.org/give'));
});
test('donation config validates the link and defaults the label', function () {
    $cfg = CatModules::cleanConfig('donation', ['url' => 'https://pay.example.org/temple', 'label' => '', 'intro' => 'Thank you']);
    eq('Donate', $cfg['label']);
    eq('https://pay.example.org/temple', $cfg['url']);
    $empty = CatModules::cleanConfig('donation', ['url' => '']);
    eq('', $empty['url'], 'empty link means no donation button');
    $threw = false;
    try {
        CatModules::cleanConfig('donation', ['url' => 'http://insecure.example.org']);
    } catch (InvalidArgumentException $e) {
        $threw = true;
    }
    eq(true, $threw, 'http link rejected');
});
test('donation renders the external link with safe rel and the host name', function () {
    $html = cat_render('donation', ['label' => 'Donate <now>', 'intro' => '', 'url' => 'https://pay.example.org/x', 'host' => 'pay.example.org']);
    eq(true, str_contains($html, 'href="https://pay.example.org/x"'));
    eq(true, str_contains($html, 'rel="noopener noreferrer nofollow"'));
    eq(true, str_contains($html, 'Donate &lt;now&gt;'), 'label escaped');
    eq(true, str_contains($html, 'BizPage does not process this donation'));
});

// ---------------------------------------------------------------- batches: sort, status, past
test('batches sort by start date, hide past ones, and derive full status', function () {
    $now = '2026-11-13 09:00:00';
    $rows = [
        ['id' => 3, 'title' => 'Late', 'start_date' => '2026-12-01 07:00:00', 'seats_left' => 5, 'status' => 'open'],
        ['id' => 1, 'title' => 'Past', 'start_date' => '2026-11-01 07:00:00', 'seats_left' => 5, 'status' => 'open'],
        ['id' => 2, 'title' => 'Soon', 'start_date' => '2026-11-20 07:00:00', 'seats_left' => 0, 'status' => 'open'],
        ['id' => 4, 'title' => 'Owner full', 'start_date' => '2026-11-25 07:00:00', 'seats_left' => 9, 'status' => 'full'],
        ['id' => 5, 'title' => 'One seat', 'start_date' => '2026-11-26 07:00:00', 'seats_left' => 1, 'status' => 'open'],
    ];
    $out = CatModules::batches($rows, $now);
    eq(['Soon', 'Owner full', 'One seat', 'Late'], array_column($out, 'title'));
    eq(['full', 'full', 'open', 'open'], array_column($out, 'display_status'));
    eq('No seats left', $out[0]['seats_text']);
    eq('1 seat left', $out[2]['seats_text']);
    eq('5 seats left', $out[3]['seats_text']);
});
test('batches with the same start are ordered by id', function () {
    $rows = [
        ['id' => 9, 'title' => 'B', 'start_date' => '2026-12-01 07:00:00', 'seats_left' => null, 'status' => 'open'],
        ['id' => 8, 'title' => 'A', 'start_date' => '2026-12-01 07:00:00', 'seats_left' => null, 'status' => 'open'],
    ];
    eq(['A', 'B'], array_column(CatModules::batches($rows, '2026-11-13 00:00:00'), 'title'));
});

// ---------------------------------------------------------------- property listing price formatting
test('listing price: price on request, rent suffix, note, currency grouping', function () {
    eq('Price on request', CatModules::listingPrice(null, 'INR', 'sale', ''));
    eq(Money::format(4500000.0, 'INR'), CatModules::listingPrice(4500000.0, 'INR', 'sale', ''));
    eq(true, str_contains(CatModules::listingPrice(1234567.0, 'INR', 'sale', ''), '12,34,567'), 'lakh grouping for INR');
    $rent = CatModules::listingPrice(25000.0, 'USD', 'rent', 'per month + maintenance');
    eq(true, str_ends_with($rent, ' rent · per month + maintenance'), 'rent suffix and note: ' . $rent);
});
test('property status and listing type labels are whitelisted', function () {
    eq(['available', 'under_offer', 'sold', 'let'], array_keys(CatModules::PROPERTY_STATUS));
    eq(['sale', 'rent'], array_keys(CatModules::LISTING_TYPES));
});

// ---------------------------------------------------------------- lead types: trial, volunteer, property
test('trial booking validation: name, contact, level', function () {
    [, $err] = CatModules::validateTrial(['name' => 'A', 'phone' => '9999'], CatModules::TRIAL_LEVELS);
    eq('Please enter your name.', $err);
    [, $err] = CatModules::validateTrial(['name' => 'Asha'], CatModules::TRIAL_LEVELS);
    eq(true, is_string($err), 'contact required');
    [, $err] = CatModules::validateTrial(['name' => 'Asha', 'phone' => '9999', 'level' => 'Pro'], CatModules::TRIAL_LEVELS);
    eq('Please choose a level from the list.', $err);
    [$clean, $err] = CatModules::validateTrial(['name' => 'Asha', 'phone' => '9999', 'level' => 'Beginner', 'preferred_slot' => 'Mornings'], CatModules::TRIAL_LEVELS);
    eq(null, $err);
    eq('Beginner', $clean['level']);
});
test('volunteer validation keeps only owner-listed skills and known availability', function () {
    $owner = ['First aid', 'Cooking'];
    [$clean, $err] = CatModules::validateVolunteer(['name' => 'Ravi', 'email' => 'ravi@example.org', 'availability' => 'weekends',
        'skills' => ['Cooking', 'Hacking']], $owner);
    eq(null, $err);
    eq(['Cooking'], $clean['skills'], 'skills outside the owner list are dropped');
    [, $err] = CatModules::validateVolunteer(['name' => 'Ravi', 'phone' => '1', 'availability' => 'midnight'], $owner);
    eq('Please choose an availability option.', $err);
    [, $err] = CatModules::validateVolunteer(['name' => 'Ravi', 'email' => 'not-an-email'], $owner);
    eq('Please enter a valid email.', $err);
});
test('volunteer config: skills trimmed, de-duplicated and capped at 12', function () {
    $lines = implode("\n", array_merge(['  Cooking ', 'Cooking', ''], array_map(fn($i) => "Skill $i", range(1, 20))));
    $cfg = CatModules::cleanConfig('volunteer_signup', ['skills' => $lines]);
    eq(12, count($cfg['skills']));
    eq('Cooking', $cfg['skills'][0]);
});
test('form kinds map to distinct lead sources and feature keys', function () {
    $sources = array_column(CatModules::FORM_KINDS, 'source');
    eq(count($sources), count(array_unique($sources)));
    eq(['trial', 'volunteer', 'property'], array_values($sources));
    eq(['trial_booking', 'volunteer_signup', 'property_listings'], array_keys(CatModules::FORM_KINDS));
});
test('trial and volunteer forms render escaped and without inline scripts', function () {
    $fields = '<label>Name <input name="name"></label>';
    $html = cat_render('trial_booking', ['intro' => '<b>hi</b>', 'button' => 'Go', 'levels' => CatModules::TRIAL_LEVELS, 'interactive' => true]);
    eq(true, str_contains($html, 'data-cat-form'));
    eq(true, str_contains($html, '&lt;b&gt;hi&lt;/b&gt;'));
    eq(true, str_contains($html, 'name="preferred_slot"'));
    eq(false, (bool)preg_match('#<script(?![^>]*\ssrc=)#i', $html), 'no inline script');
    $vol = cat_render('volunteer_signup', ['intro' => '', 'button' => 'Join', 'skills' => ['First aid'], 'availability' => CatModules::AVAILABILITY, 'interactive' => false]);
    eq(true, str_contains($vol, 'name="skills[]" value="First aid"'));
    eq(true, str_contains($vol, 'disabled'), 'preview renders disabled');
    eq(true, str_contains($vol, 'data-kind="volunteer_signup"'));
});

// ---------------------------------------------------------------- before & after and case study rendering
test('before & after renders both photos with alt text and escapes the label', function () {
    $html = cat_render('before_after', ['pairs' => [['id' => 1, 'label' => 'Colour <fix>', 'note' => '', 'before' => '/b.webp', 'after' => '/a.webp']]]);
    eq(true, str_contains($html, 'src="/b.webp"'));
    eq(true, str_contains($html, 'src="/a.webp"'));
    eq(true, str_contains($html, 'Colour &lt;fix&gt;'));
});
test('batch and property renders escape titles and show status pills', function () {
    $batches = cat_render('batches', ['batches' => [[
        'id' => 1, 'title' => 'Yoga <beginners>', 'schedule' => '', 'start_date' => '2026-12-01 07:00:00',
        'display_status' => 'full', 'seats_text' => 'No seats left',
    ]]]);
    eq(true, str_contains($batches, 'Yoga &lt;beginners&gt;'));
    eq(true, str_contains($batches, 'Full'));
    $props = cat_render('property_listings', ['interactive' => true, 'listings' => [[
        'id' => 7, 'title' => 'Lake view', 'cover' => '', 'type_label' => 'For sale', 'price_label' => 'Price on request',
        'status' => 'sold', 'status_label' => 'Sold', 'area' => '1,200 sq ft', 'bedrooms' => 2, 'location' => 'Hill road',
        'description' => '', 'photos' => [],
    ]]], ['slug' => 'demo', 'name' => 'Demo']);
    eq(true, str_contains($props, 'name="property_id"') || str_contains($props, 'data-cat-form'));
    eq(true, str_contains($props, 'value="7"'), 'hidden listing id');
    eq(true, str_contains($props, 'Sold'));
    eq(true, str_contains($props, '2 beds'));
});
test('case study cards render links to the sub-page and escape the title', function () {
    $html = cat_render('case_study', ['cases' => [['id' => 4, 'title' => 'Brand <launch>', 'client_type' => 'Retail', 'summary' => 'Story', 'cover' => '', 'url' => '/demo/case/4']]]);
    eq(true, str_contains($html, 'href="/demo/case/4"'));
    eq(true, str_contains($html, 'Brand &lt;launch&gt;'));
});
