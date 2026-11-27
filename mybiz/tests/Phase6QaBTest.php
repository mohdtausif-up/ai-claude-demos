<?php
declare(strict_types=1);

use App\Controllers\Admin\CatalogController;

// ---------------------------------------------------------------- QA B: template stylesheet validation
test('template stylesheet: plain CSS is allowed', function () {
    eq(null, CatalogController::cssProblem('.hero{color:#123;background:url(hero.webp)}'));
});
test('template stylesheet: markup, @import, external and traversal URLs are refused', function () {
    eq(true, CatalogController::cssProblem('</style><script>x</script>') !== null);
    eq(true, CatalogController::cssProblem('@import url(https://evil.test/a.css);') !== null);
    eq(true, CatalogController::cssProblem('.a{background:url(https://evil.test/x.png)}') !== null);
    eq(true, CatalogController::cssProblem('.a{background:url(//evil.test/x.png)}') !== null);
    eq(true, CatalogController::cssProblem('.a{background:url(../../secret)}') !== null);
    eq(true, CatalogController::cssProblem('.a{background:url(data:image/png;base64,AAAA)}') !== null);
});
test('template stylesheet: CSS escapes cannot smuggle disallowed tokens', function () {
    eq(true, CatalogController::cssProblem('.a{background:u\72l(https://evil.test/x.png)}') !== null, 'escaped url()');
    eq(true, CatalogController::cssProblem('.a{background:url("https\3a //evil.test/x.png")}') !== null, 'escaped scheme');
    eq(true, CatalogController::cssProblem('@\69mport url(x.css);') !== null, 'escaped @import');
});
