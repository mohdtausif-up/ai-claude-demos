<?php
declare(strict_types=1);

use App\Services\CategoryModules as CM;

// ---------------------------------------------------------------- time & countdown
test('minutes parses valid 24h times only', function () {
    eq(1050, CM::minutes('17:30'));
    eq(0, CM::minutes('00:00'));
    eq(null, CM::minutes('24:00'));
    eq(null, CM::minutes('5pm'));
    eq(null, CM::minutes(null));
});
test('duration formats countdowns', function () {
    eq('1h 02m', CM::duration(3725));
    eq('1m', CM::duration(90));
    eq('30s', CM::duration(30));
    eq('0s', CM::duration(-5));
});

// ---------------------------------------------------------------- happy hour (restaurant)
$hh = [['title' => 'Happy hour', 'days' => ['mon', 'tue', 'wed', 'thu', 'fri'], 'start_time' => '17:00', 'end_time' => '19:00', 'note' => '2 for 1']];
test('happy hour is on inside its window with the time left', function () use ($hh) {
    $now = new DateTimeImmutable('2026-11-16 18:00', new DateTimeZone('UTC')); // Monday
    $s = CM::happyHour($hh, $now);
    eq('on', $s['state']);
    eq(3600, $s['seconds']);
    eq('2026-11-16 19:00:00', $s['ends_at']->format('Y-m-d H:i:s'));
    eq('2 for 1', $s['note']);
});
test('happy hour shows the next start before the window', function () use ($hh) {
    $now = new DateTimeImmutable('2026-11-16 16:00', new DateTimeZone('UTC'));
    $s = CM::happyHour($hh, $now);
    eq('off', $s['state']);
    eq('2026-11-16 17:00:00', $s['starts_at']->format('Y-m-d H:i:s'));
    eq(3600, $s['seconds']);
});
test('happy hour window crossing midnight stays on after 00:00', function () {
    $w = [['title' => 'Late', 'days' => ['mon'], 'start_time' => '22:00', 'end_time' => '02:00']];
    // Monday 01:00 is inside Sunday's window, which is not configured; Monday's 22:00 window has not started.
    $none = CM::happyHour($w, new DateTimeImmutable('2026-11-16 01:00', new DateTimeZone('UTC')));
    eq('off', $none['state'], 'Monday-only window does not run into Monday morning');
    $w2 = [['title' => 'Late', 'days' => ['sun'], 'start_time' => '22:00', 'end_time' => '02:00']];
    $on = CM::happyHour($w2, new DateTimeImmutable('2026-11-16 01:00', new DateTimeZone('UTC')));
    eq('on', $on['state']);
    eq(3600, $on['seconds']);
});
test('happy hour skips the days it is not scheduled for', function () {
    $w = [['title' => 'Weekend', 'days' => ['sat'], 'start_time' => '17:00', 'end_time' => '19:00']];
    $s = CM::happyHour($w, new DateTimeImmutable('2026-11-16 18:00', new DateTimeZone('UTC'))); // Monday
    eq('off', $s['state']);
    eq('2026-11-21 17:00:00', $s['starts_at']->format('Y-m-d H:i:s'));
    eq(428400, $s['seconds']);
});
test('happy hour returns null when nothing valid is scheduled', function () {
    eq(null, CM::happyHour([], new DateTimeImmutable('2026-11-16 18:00')));
    eq(null, CM::happyHour([['title' => 'x', 'days' => ['mon'], 'start_time' => 'bad', 'end_time' => '19:00']], new DateTimeImmutable('2026-11-16 18:00')));
    eq(null, CM::happyHour([['title' => 'x', 'days' => [], 'start_time' => '17:00', 'end_time' => '19:00']], new DateTimeImmutable('2026-11-16 18:00')));
});

// ---------------------------------------------------------------- league table (sports)
test('league sorts by points then wins and shares positions on ties', function () {
    $rows = [
        ['team' => 'A', 'points' => 10, 'won' => 3],
        ['team' => 'B', 'points' => 10, 'won' => 4],
        ['team' => 'C', 'points' => 7, 'won' => 2],
        ['team' => 'D', 'points' => 7, 'won' => 2],
    ];
    $t = CM::league($rows);
    eq(['B', 'A', 'C', 'D'], array_column($t, 'team'));
    eq([1, 2, 3, 3], array_column($t, 'position'));
});
test('league breaks full ties alphabetically', function () {
    $t = CM::league([['team' => 'Zebras', 'points' => 5, 'won' => 1], ['team' => 'Antelopes', 'points' => 5, 'won' => 1]]);
    eq(['Antelopes', 'Zebras'], array_column($t, 'team'));
});
test('league seasons are distinct and newest first', function () {
    eq(['2026/27', '2025/26'], CM::seasons([['season' => '2025/26'], ['season' => '2026/27'], ['season' => '2025/26'], ['season' => '']]));
});

// ---------------------------------------------------------------- season archive (sports fixtures)
test('season label runs July to June', function () {
    eq('2026/27', CM::seasonLabel(new DateTimeImmutable('2026-08-14')));
    eq('2026/27', CM::seasonLabel(new DateTimeImmutable('2027-03-01')));
    eq('2025/26', CM::seasonLabel(new DateTimeImmutable('2026-06-30')));
    eq('2026/27', CM::seasonLabel(new DateTimeImmutable('2026-07-01')));
});

// ---------------------------------------------------------------- product search (grocery)
test('search normalises case and punctuation', function () {
    eq('organic milk', CM::normalize("  Organic,  MILK! "));
    eq('café au lait', CM::normalize('Café—Au Lait'));
});
test('search needs every typed word somewhere in the product text', function () {
    eq(true, CM::matches('Organic Milk 1L Dairy', 'milk org'));
    eq(false, CM::matches('Bread', 'milk'));
    eq(false, CM::matches('Organic Bread', 'milk bread'));
    eq(true, CM::matches('Anything', ''));
    eq(true, CM::matches('Anything', '   '));
});

// ---------------------------------------------------------------- WhatsApp my list (grocery)
test('whatsapp link builds an encoded order message', function () {
    $link = CM::whatsappLink('+91 98765-43210', [['title' => 'Milk', 'qty' => '2'], ['title' => 'Bread', 'qty' => '']], 'Morning');
    eq('https://wa.me/919876543210?text=' . rawurlencode("Hello, I'd like to order:\n- Milk x 2\n- Bread\n\nNote: Morning"), $link);
});
test('whatsapp link rejects bad numbers and empty lists', function () {
    eq(null, CM::whatsappLink('123', [['title' => 'Milk']]));
    eq(null, CM::whatsappLink('919876543210', []));
    eq(null, CM::whatsappLink('919876543210', [['title' => '   ']]));
    eq(null, CM::whatsappLink('9876543210123456', [['title' => 'Milk']]), 'too long');
});
test('whatsapp line cleaning strips control characters', function () {
    eq('Milk', CM::line("Mi\x00lk\n"));
    eq(5, mb_strlen(CM::line('abcdefgh', 5)));
});

// ---------------------------------------------------------------- occasions (flower shop)
test('occasions group items under each matching tag', function () {
    $items = [
        ['title' => 'Rose', 'tags' => ['birthday', 'wedding']],
        ['title' => 'Lily', 'tags' => ['sympathy']],
        ['title' => 'Plain', 'tags' => ['bestseller']],
    ];
    $g = CM::occasions($items);
    eq(['birthday', 'wedding', 'sympathy'], array_column($g, 'key'));
    eq(['Rose'], array_column($g[0]['items'], 'title'));
    eq('Weddings', $g[1]['label']);
    eq([], CM::occasions([['title' => 'x', 'tags' => ['bestseller']]]));
});

// ---------------------------------------------------------------- table QR codes (restaurant)
test('table codes are URL-safe', function () {
    eq('table-5', CM::tableCode('Table 5!'));
    eq('terrace-a', CM::tableCode('  Terrace A '));
    eq('', CM::tableCode('***'));
    eq(20, strlen(CM::tableCode(str_repeat('ab', 30))));
});
test('a visitor code finds its table by code or by name', function () {
    $tables = [['label' => 'Table 5', 'code' => ''], ['label' => 'Terrace', 'code' => 'T-9']];
    eq('Table 5', CM::findTable($tables, 'table-5')['label']);
    eq('Terrace', CM::findTable($tables, 'T-9')['label'], 'codes compare case-insensitively');
    eq(null, CM::findTable($tables, 't9'), 'different code, no match');
    eq(null, CM::findTable($tables, 'table-99'));
    eq(null, CM::findTable($tables, ''));
});
test('table links point at the site with the table code', function () {
    eq('/bluedoor?table=table-5', CM::tableUrl('bluedoor', 'Table 5'));
});

// ---------------------------------------------------------------- enquiry forms (flower shop, hotel)
$today = new DateTimeImmutable('2026-11-13');
test('bouquet request validates and cleans input', function () use ($today) {
    [$d, $err] = CM::validateBouquet(['name' => 'Asha', 'phone' => '9876543210', 'occasion' => 'birthday', 'date' => '2026-11-20', 'budget' => '₹1,000'], $today);
    eq(null, $err);
    eq('birthday', $d['occasion']);
    eq(true, CM::validateBouquet(['name' => 'Asha', 'phone' => '9876543210', 'occasion' => 'nope'], $today)[1] !== null);
    eq(true, CM::validateBouquet(['name' => 'Asha', 'phone' => '9876543210', 'occasion' => 'birthday', 'date' => '2026-11-01'], $today)[1] !== null, 'past date');
    eq(true, CM::validateBouquet(['name' => 'Asha', 'phone' => '12', 'occasion' => 'birthday'], $today)[1] !== null, 'short phone');
    eq(true, CM::validateBouquet(['name' => 'Asha', 'phone' => '9876543210', 'occasion' => 'birthday', 'email' => 'bad'], $today)[1] !== null, 'bad email');
});
test('airport pickup validates date, time and passengers', function () use ($today) {
    $ok = ['name' => 'Ravi', 'phone' => '9876543210', 'date' => '2026-11-20', 'time' => '06:30', 'passengers' => 2];
    eq(null, CM::validateAirport($ok, $today)[1]);
    eq(true, CM::validateAirport(array_merge($ok, ['time' => '25:00']), $today)[1] !== null);
    eq(true, CM::validateAirport(array_merge($ok, ['passengers' => 0]), $today)[1] !== null);
    eq(true, CM::validateAirport(array_merge($ok, ['passengers' => 21]), $today)[1] !== null);
    eq(true, CM::validateAirport(array_merge($ok, ['date' => '2026-02-30']), $today)[1] !== null, 'impossible date');
});

// ---------------------------------------------------------------- safety
test('only https listings are accepted as booking links', function () {
    eq(true, CM::isHttps('https://www.booking.com/hotel/x.html'));
    eq(false, CM::isHttps('http://example.com'));
    eq(false, CM::isHttps('javascript:alert(1)'));
    eq(false, CM::isHttps('https://'));
});

// ---------------------------------------------------------------- renders (escaping and structure)
test('table menu render escapes codes and labels', function () {
    $data = ['tables' => [['label' => '<b>Table 5</b>', 'code' => 'table-5']]];
    ob_start();
    require APP_PATH . '/Features/qr_table_menu/render.php';
    $html = (string)ob_get_clean();
    eq(true, str_contains($html, 'data-table-code="table-5"'));
    eq(true, str_contains($html, '&lt;b&gt;Table 5&lt;/b&gt;'));
    eq(false, str_contains($html, '<b>Table 5</b>'));
});
test('league render marks the top season open and hides older ones', function () {
    $data = ['tables' => [
        ['season' => '2026/27', 'rows' => CM::league([['team' => 'A', 'played' => 1, 'won' => 1, 'drawn' => 0, 'lost' => 0, 'points' => 3]])],
        ['season' => '2025/26', 'rows' => CM::league([['team' => 'B', 'played' => 1, 'won' => 0, 'drawn' => 0, 'lost' => 1, 'points' => 0]])],
    ]];
    ob_start();
    require APP_PATH . '/Features/league_table/render.php';
    $html = (string)ob_get_clean();
    eq(true, str_contains($html, '<h3>Season 2026/27</h3>'));
    eq(true, str_contains($html, '<details><summary>Season 2025/26</summary>'));
    eq(true, str_contains($html, '<th scope="row">B</th>'));
});
