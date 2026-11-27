<?php
declare(strict_types=1);

use App\Services\AbuseScan;
use App\Services\CategoryPack;
use App\Services\Directory;
use App\Services\Domains;
use App\Services\Insights;
use App\Services\Loyalty;
use App\Services\PaymentLinks;
use App\Services\Polls;
use App\Services\Sites;

// ---------------------------------------------------------------- custom domains (M12)
test('domain normalisation', function () {
    eq(['www.mycafe.com', null], Domains::normalize(' https://WWW.MyCafe.com/menu ', 'bizpage.example'));
    eq('shop.example.co.in', Domains::normalize('shop.example.co.in:443', 'bizpage.example')[0]);
    eq(true, Domains::normalize('localhost', 'bizpage.example')[1] !== null, 'needs a TLD');
    eq(true, Domains::normalize('evil.bizpage.example', 'bizpage.example')[1] !== null, 'platform subdomains blocked');
    eq(true, Domains::normalize('bad_host.com', 'bizpage.example')[1] !== null);
    eq(true, Domains::normalize('-x.com', 'bizpage.example')[1] !== null);
});
test('domain verification decision', function () {
    eq(true, Domains::decide('abc', ['"bizpage-verify=abc"'], [], 'sites.bizpage.example'));
    eq(true, Domains::decide('abc', [], ['Sites.BizPage.example.'], 'sites.bizpage.example'), 'CNAME, case + trailing dot');
    eq(false, Domains::decide('abc', ['bizpage-verify=xyz'], ['other.host'], 'sites.bizpage.example'));
});

// ---------------------------------------------------------------- staff roles (M08)
test('staff role abilities', function () {
    eq(true, in_array('edit', Sites::ROLE_CAN['editor'], true));
    eq(false, in_array('owner', Sites::ROLE_CAN['editor'], true), 'editors cannot delete / change slug');
    eq(true, in_array('moderate', Sites::ROLE_CAN['moderator'], true));
    eq(false, in_array('edit', Sites::ROLE_CAN['moderator'], true));
    eq(['view'], Sites::ROLE_CAN['viewer']);
    eq(true, Sites::can(['_role' => 'owner'], 'owner'));
    eq(false, Sites::can(['_role' => 'viewer'], 'moderate'));
});

// ---------------------------------------------------------------- marketing modules
test('loyalty PIN rotates daily and with the seed', function () {
    $a = Loyalty::pinFor(7, '2026-06-01', '');
    eq(4, strlen($a));
    eq($a, Loyalty::pinFor(7, '2026-06-01', ''), 'stable within a day');
    eq(true, $a !== Loyalty::pinFor(7, '2026-06-02', '') || $a !== Loyalty::pinFor(7, '2026-06-03', ''), 'changes across days');
    eq(true, $a !== Loyalty::pinFor(7, '2026-06-01', 'x1') || $a !== Loyalty::pinFor(7, '2026-06-01', 'x2'), 'seed rotates it');
    eq(true, Loyalty::pinFor(7, '2026-06-01', '') !== Loyalty::pinFor(8, '2026-06-01', '') || Loyalty::pinFor(7, '2026-06-02', '') !== Loyalty::pinFor(8, '2026-06-02', ''), 'per site');
});
test('poll options', function () {
    eq(['Biryani', 'Dosa'], Polls::options("Biryani\n  Dosa \n\nBiryani"));
    eq(6, count(Polls::options("a\nb\nc\nd\ne\nf\ng\nh")));
});
test('UPI deep link & validators', function () {
    eq('upi://pay?pa=bluedoor%40okhdfc&pn=Blue%20Door&cu=INR&tn=Gift%20card&am=500.00', PaymentLinks::upi('bluedoor@okhdfc', 'Blue Door', 500, 'Gift card'));
    eq(true, PaymentLinks::validUpi('shop.name-1@ybl'));
    eq(false, PaymentLinks::validUpi('not an upi'));
    eq(true, PaymentLinks::validStripeLink('https://buy.stripe.com/test_abc123'));
    eq(false, PaymentLinks::validStripeLink('https://evil.com/buy.stripe.com/x'));
    eq(false, PaymentLinks::validPaypalMe('a b'));
});
test('insights trend wording', function () {
    eq('▲ 50% vs last week', Insights::trend(150, 100));
    eq('▼ 25% vs last week', Insights::trend(75, 100));
    eq('new this week', Insights::trend(5, 0));
    eq('same as last week', Insights::trend(100, 100));
});

// ---------------------------------------------------------------- discovery & abuse
test('directory full-text query builder', function () {
    eq('+blue* +door* +café*', Directory::ftQuery('Blue Door café?'), 'accents kept; collation is accent-insensitive');
    eq('', Directory::ftQuery('a to'), 'short words ignored');
    eq('+मसाला*', Directory::ftQuery('मसाला'));
});
test('abuse scoring', function () {
    $clean = ['text' => 'Fresh coffee and cakes', 'links' => ['https://zomato.com/x'], 'brand_hits' => 0, 'sites_by_owner_24h' => 1, 'account_age_hours' => 500, 'reviews_24h' => 1];
    eq(0, AbuseScan::score($clean)['score']);
    $scam = ['text' => 'Guaranteed returns! Double your money. Share your OTP to claim your prize', 'links' => ['http://bit.ly/x', 'http://203.0.113.9/login']] + $clean;
    $r = AbuseScan::score($scam);
    eq(true, $r['score'] >= AbuseScan::THRESHOLD, "scam score {$r['score']}");
    eq(true, count($r['signals']) >= 4);
    eq(100, AbuseScan::score(['brand_hits' => 1, 'reviews_24h' => 50, 'sites_by_owner_24h' => 5] + $scam)['score'], 'capped at 100');
    eq(25, AbuseScan::score(['text' => 'best casino deals'] + $clean, [])['score']);
    eq(25, AbuseScan::score(['text' => 'cheap pills here'] + $clean, ['cheap pills'])['score'], 'admin-configured words');
});
test('category packs v2', function () {
    $p = CategoryPack::defaults();
    foreach (['store', 'freelancer', 'community'] as $k) {
        eq(true, isset($p[$k]['fields']['catalog_items']['extra'], $p[$k]['order']), $k);
    }
    eq(['Unit' => '1 kg'], CategoryPack::describeAttrs($p['store'], 'catalog_items', ['unit' => '1 kg']));
});
