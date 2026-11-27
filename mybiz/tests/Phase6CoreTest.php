<?php
declare(strict_types=1);

use App\Controllers\Admin\CatalogController;
use App\Core\DB;
use App\Services\AccountPurge;
use App\Services\AppSettings;
use App\Services\FeatureCatalog;
use App\Services\Media;

/** Returns the exception message thrown by $fn, or null when nothing was thrown. */
function p6_throws(callable $fn): ?string
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
    return null;
}

// ---------------------------------------------------------------- AppSettings (FR-S10)
test('settings mask never reveals the secret body', function () {
    eq('', AppSettings::mask(''));
    $m = AppSettings::mask('my-super-secret-9f2k');
    eq(str_repeat('•', strlen('my-super-secret-9f2k') - 4) . '9f2k', $m, 'keeps only the last four characters');
    eq(false, str_contains($m, 'super'), 'no plaintext fragment');
    eq('••••ab', AppSettings::mask('ab'), 'short values are fully masked');
});
test('settings plain value: set, get, env fallback, clear', function () {
    $key = 'p6_test_plain';
    AppSettings::set($key, '');
    eq('dflt', AppSettings::get($key, 'P6_TEST_ENV_NOT_SET_XYZ', 'dflt'), 'falls back to default');
    AppSettings::set($key, 'hello-admin');
    AppSettings::flush();
    eq('hello-admin', AppSettings::get($key, 'P6_TEST_ENV_NOT_SET_XYZ', 'dflt'), 'DB value wins');
    eq('admin', AppSettings::source($key, 'P6_TEST_ENV_NOT_SET_XYZ'), 'source reports admin');
    AppSettings::set($key, '');
    AppSettings::flush();
    eq('unset', AppSettings::source($key, 'P6_TEST_ENV_NOT_SET_XYZ'), 'cleared key reports unset');
});
test('settings secret is encrypted at rest and round-trips', function () {
    $key = 'p6_test_secret';
    AppSettings::set($key, 'Zq9-plain-value-4471', true);
    AppSettings::flush();
    eq('Zq9-plain-value-4471', AppSettings::secret($key), 'decrypts on read');
    $raw = (string)DB::value('SELECT value FROM settings WHERE `key` = ?', [$key]);
    eq(false, str_contains($raw, 'plain-value'), 'stored value is not plaintext');
    AppSettings::set($key, '');
    AppSettings::flush();
});
test('upload size setting is clamped to 1–50 MB and falls back to 5', function () {
    AppSettings::set('upload_max_mb', '7');
    AppSettings::flush();
    eq(7, Media::maxUploadMb());
    AppSettings::set('upload_max_mb', '999');
    AppSettings::flush();
    eq(50, Media::maxUploadMb(), 'upper clamp');
    AppSettings::set('upload_max_mb', '');
    AppSettings::flush();
    eq(5, Media::maxUploadMb(), 'default when unset and no env override');
});

// ---------------------------------------------------------------- feature creation (FR-S4)
test('feature limits parse to name => int|bool', function () {
    eq([], FeatureCatalog::limits(''));
    eq(['items' => 5, 'on' => true], FeatureCatalog::limits('{"items":5,"on":true}'));
    eq(['cap' => -1], FeatureCatalog::limits('{"cap":-1}'), 'unlimited is allowed');
});
test('feature limits reject bad input', function () {
    eq(true, p6_throws(fn() => FeatureCatalog::limits('[1,2]')) !== null, 'list, not object');
    eq(true, p6_throws(fn() => FeatureCatalog::limits('{"Bad-Key":1}')) !== null, 'key pattern');
    eq(true, p6_throws(fn() => FeatureCatalog::limits('{"x":1.5}')) !== null, 'non-integer');
    eq(true, p6_throws(fn() => FeatureCatalog::limits('{"x":5000000}')) !== null, 'range');
    eq(true, p6_throws(fn() => FeatureCatalog::limits('not json')) !== null, 'invalid JSON');
});
test('feature create rejects invalid keys before touching disk or DB', function () {
    eq(true, p6_throws(fn() => FeatureCatalog::create(['key' => 'Bad Key', 'name' => 'Test'])) !== null, 'space and capitals');
    eq(true, p6_throws(fn() => FeatureCatalog::create(['key' => '1abc', 'name' => 'Test'])) !== null, 'must start with a letter');
    eq(true, p6_throws(fn() => FeatureCatalog::create(['key' => '../etc', 'name' => 'Test'])) !== null, 'no traversal');
    eq(true, p6_throws(fn() => FeatureCatalog::create(['key' => 'pwa', 'name' => 'Clash'])) !== null, 'existing key refused');
    eq(true, p6_throws(fn() => FeatureCatalog::create(['key' => 'p6_ok_key', 'name' => 'X'])) !== null, 'name too short');
    eq(false, is_dir(APP_PATH . '/Features/bad key'), 'no folder created for invalid key');
});

// ---------------------------------------------------------------- template stylesheet upload (S7)
test('template css: plain stylesheets are accepted', function () {
    eq(null, CatalogController::cssProblem('.tpl-x .hero{color:#123;background:url(img/bg.png)}'));
    eq(null, CatalogController::cssProblem('.a > .b{margin:0}'), 'child combinator is valid CSS');
});
test('template css: markup, imports, script and external urls are refused', function () {
    eq(true, CatalogController::cssProblem('<script>alert(1)</script>') !== null, 'markup');
    eq(true, CatalogController::cssProblem('</style><b>x') !== null, 'closing tag');
    eq(true, CatalogController::cssProblem('@import url(x.css);') !== null, '@import');
    eq(true, CatalogController::cssProblem('a{width:expression(alert(1))}') !== null, 'expression()');
    eq(true, CatalogController::cssProblem('a{background:url(javascript:x)}') !== null, 'javascript url');
    eq(true, CatalogController::cssProblem('body{background:url(https://evil.test/a.png)}') !== null, 'external url');
    eq(true, CatalogController::cssProblem('body{background:url(//cdn.test/a.png)}') !== null, 'protocol-relative url');
    eq(true, CatalogController::cssProblem('body{background:url(data:image/png;base64,AA)}') !== null, 'data url');
    eq(true, CatalogController::cssProblem('body{background:url(../../secret.png)}') !== null, 'traversal');
});

// ---------------------------------------------------------------- account purge (FR-S2)
test('purge path guard only resolves plain relative upload paths', function () {
    $base = '/srv/public/uploads';
    eq('/srv/public/uploads/2026/11/abc.webp', AccountPurge::uploadPath($base, '2026/11/abc.webp'));
    eq('/srv/public/uploads/2026/11/abc-640.webp', AccountPurge::uploadPath($base, '/2026/11/abc-640.webp'), 'leading slash tolerated');
    eq(null, AccountPurge::uploadPath($base, ''));
    eq(null, AccountPurge::uploadPath($base, '../../.env'));
    eq(null, AccountPurge::uploadPath($base, 'C:/Windows/win.ini'), 'drive letters refused');
    eq(null, AccountPurge::uploadPath($base, "2026/a\0.webp"), 'NUL refused');
});
