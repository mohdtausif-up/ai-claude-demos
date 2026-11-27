<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Controllers as C;
use App\Controllers\Admin as A;
use App\Core\Router;
use App\Core\Session;

// ---- security headers (NFR Security)
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
$cdn = trim(implode(' ', array_unique(array_filter(array_map(
    fn($u) => $u ? preg_replace('#^(https?://[^/]+).*$#', '$1', $u) : '',
    [env('ASSET_CDN_URL'), env('MEDIA_CDN_URL')]
)))));
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' $cdn; "
    . "script-src 'self' $cdn https://cdnjs.cloudflare.com https://www.googletagmanager.com https://connect.facebook.net; "
    . "frame-src 'self' https://www.google.com https://maps.google.com https://www.youtube-nocookie.com https://player.vimeo.com https://www.instagram.com https://www.facebook.com https://www.googletagmanager.com; "
    . "connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com https://www.facebook.com; form-action 'self' https://accounts.google.com https://checkout.stripe.com; base-uri 'self'; object-src 'none'");
if (is_https()) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

$path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$first = explode('/', trim($path, '/'))[0] ?? '';

// ---- custom domains (M12): a verified customer hostname serves exactly one site at "/"
$host = strtolower((string)preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if ($host !== '' && $host !== App\Services\Domains::platformHost() && !in_array($host, ['localhost', '127.0.0.1', 'app', 'edge'], true)) {
    $site = App\Services\Domains::siteForHost($host) ?? not_found('This domain is not connected to a BizPage site.');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $ctl = new C\PublicSiteController();
    if ($path === '/' && in_array($method, ['GET', 'HEAD'], true)) {
        $ctl->showSite($site);
        exit;
    }
    if ($path === '/manifest.webmanifest') {
        $ctl->manifest($site['slug']);
        exit;
    }
    if (preg_match('#^/icon-(\d+)\.png$#', $path, $m)) {
        $ctl->icon($site['slug'], $m[1]);
        exit;
    }
    if (preg_match('#^/events/(\d+)/ics$#', $path, $m)) {
        $ctl->ics($site['slug'], $m[1]);
        exit;
    }
    // Visitor API & embeds keep their platform paths; anything else on a custom domain is 404.
    if (!str_starts_with($path, '/api/public/' . $site['slug'] . '/') && !str_starts_with($path, '/embed/') && !str_starts_with($path, '/case/')) {
        not_found();
    }
}

// Sessions only where needed — public business pages stay cookie-free and cacheable.
$sessionAreas = ['', 'login', 'logout', 'auth', 'dashboard', 'admin', 'api', 'plans', 'preview', 'billing', 'invite', 'contact'];
$isPublicApi = str_starts_with($path, '/api/public/');
if (in_array($first, $sessionAreas, true) && !$isPublicApi) {
    Session::start();
}

$r = new Router();

// ---- marketing / public
$r->get('/', [C\HomeController::class, 'home']);
$r->get('/plans', [C\HomeController::class, 'plans']);
$r->get('/sitemap.xml', [C\HomeController::class, 'sitemap']);
$r->get('/robots.txt', [C\HomeController::class, 'robots']);
$r->get('/legal/{page}', [C\HomeController::class, 'legal']);

// ---- owner auth (Google only; dev login in local env)
$r->get('/login', [C\AuthController::class, 'login']);
$r->get('/auth/google', [C\AuthController::class, 'google']);
$r->get('/auth/google/callback', [C\AuthController::class, 'googleCallback']);
$r->post('/auth/dev', [C\AuthController::class, 'devLogin']);
$r->post('/logout', [C\AuthController::class, 'logout']);

// ---- owner dashboard
$r->get('/dashboard', [C\DashboardController::class, 'index']);
$r->get('/dashboard/new', [C\DashboardController::class, 'wizard']);
$r->post('/dashboard/new', [C\DashboardController::class, 'create']);
$r->get('/dashboard/sites/{id}', [C\DashboardController::class, 'editor']);
$r->get('/dashboard/account', [C\DashboardController::class, 'account']);
$r->post('/dashboard/account/delete', [C\DashboardController::class, 'deleteAccount']);
$r->post('/dashboard/stop-impersonating', [C\DashboardController::class, 'stopImpersonating']);
$r->get('/preview/{id}', [C\PublicSiteController::class, 'preview']);

// ---- owner JSON API (CSRF header required)
$r->get('/api/slug-check', [C\ApiController::class, 'slugCheck']);
$r->post('/api/sites/{id}/general', [C\ApiController::class, 'saveGeneral']);
$r->post('/api/sites/{id}/design', [C\ApiController::class, 'saveDesign']);
$r->post('/api/sites/{id}/sections', [C\ApiController::class, 'saveSections']);
$r->post('/api/sites/{id}/settings', [C\ApiController::class, 'saveSettings']);
$r->post('/api/sites/{id}/status', [C\ApiController::class, 'saveStatus']);
$r->post('/api/sites/{id}/media', [C\ApiController::class, 'uploadMedia']);
$r->post('/api/sites/{id}/media/{mediaId}/delete', [C\ApiController::class, 'deleteMedia']);
$r->post('/api/sites/{id}/hours', [C\ApiController::class, 'saveHours']);
$r->post('/api/sites/{id}/reviews/{reviewId}', [C\ApiController::class, 'reviewAction']);
$r->get('/api/sites/{id}/c/{feature}/{collection}', [C\ApiController::class, 'listCollection']);
$r->post('/api/sites/{id}/c/{feature}/{collection}', [C\ApiController::class, 'saveItem']);
$r->post('/api/sites/{id}/c/{feature}/{collection}/reorder', [C\ApiController::class, 'reorder']);
$r->post('/api/sites/{id}/c/{feature}/{collection}/{itemId}/delete', [C\ApiController::class, 'deleteItem']);
$r->post('/api/sites/{id}/delete', [C\ApiController::class, 'deleteSite']);

// ---- visitor API (no session; rate limited)
$r->post('/api/public/{slug}/review', [C\PublicApiController::class, 'review']);
$r->post('/api/public/{slug}/react', [C\PublicApiController::class, 'react']);
$r->post('/api/public/{slug}/track', [C\PublicApiController::class, 'track']);
$r->post('/api/public/{slug}/report', [C\PublicApiController::class, 'report']);

// ---- super admin (email + password only)
$r->get('/admin/login', [A\AuthController::class, 'form']);
$r->post('/admin/login', [A\AuthController::class, 'login']);
$r->post('/admin/logout', [A\AuthController::class, 'logout']);
$r->get('/admin', [A\DashboardController::class, 'index']);
$r->get('/admin/users', [A\UsersController::class, 'index']);
$r->get('/admin/users/{id}', [A\UsersController::class, 'show']);
$r->post('/admin/users/{id}/status', [A\UsersController::class, 'status']);
$r->post('/admin/users/{id}/plan', [A\UsersController::class, 'plan']);
$r->post('/admin/users/{id}/impersonate', [A\UsersController::class, 'impersonate']);
$r->get('/admin/sites', [A\SitesController::class, 'index']);
$r->get('/admin/sites/{id}', [A\SitesController::class, 'show']);
$r->post('/admin/sites/{id}/status', [A\SitesController::class, 'status']);
$r->post('/admin/overrides', [A\OverridesController::class, 'save']);
$r->post('/admin/overrides/{id}/delete', [A\OverridesController::class, 'delete']);
$r->get('/admin/features', [A\FeaturesController::class, 'index']);
$r->post('/admin/features/{id}', [A\FeaturesController::class, 'update']);
$r->get('/admin/plans', [A\PlansController::class, 'index']);
$r->post('/admin/plans/{id}', [A\PlansController::class, 'update']);
$r->get('/admin/catalog/{type}', [A\CatalogController::class, 'index']);
$r->post('/admin/catalog/{type}/{id}', [A\CatalogController::class, 'update']);
$r->get('/admin/reports', [A\ReportsController::class, 'index']);
$r->post('/admin/reports/{id}', [A\ReportsController::class, 'resolve']);
$r->get('/admin/audit', [A\ReportsController::class, 'audit']);
$r->get('/admin/settings', [A\SettingsController::class, 'index']);
$r->post('/admin/settings', [A\SettingsController::class, 'save']);

// ================================================================ Phase 2
// visitor sign-in (V01)
$r->get('/auth/visitor/start', [C\VisitorAuthController::class, 'start']);
$r->post('/auth/visitor/dev', [C\VisitorAuthController::class, 'devLogin']);
$r->get('/auth/visitor/logout', [C\VisitorAuthController::class, 'logout']);

// owner billing
$r->get('/dashboard/billing', [C\BillingController::class, 'index']);
$r->post('/dashboard/billing/checkout', [C\BillingController::class, 'checkout']);
$r->post('/dashboard/billing/trial', [C\BillingController::class, 'trial']);
$r->post('/dashboard/billing/cancel', [C\BillingController::class, 'cancel']);
$r->get('/dashboard/billing/invoices/{id}', [C\BillingController::class, 'invoice']);
$r->get('/api/billing/quote', [C\BillingController::class, 'quote']);
$r->get('/billing/sandbox/{ref}', [C\BillingController::class, 'sandbox']);
$r->post('/billing/sandbox/{ref}', [C\BillingController::class, 'sandboxComplete']);
$r->post('/webhooks/{gateway}', [C\WebhookController::class, 'receive']);

// notifications (M09), leads export
$r->get('/dashboard/notifications', [C\NotificationsController::class, 'index']);
$r->post('/dashboard/notifications/read', [C\NotificationsController::class, 'read']);
$r->get('/dashboard/sites/{id}/leads.csv', [C\DashboardController::class, 'leadsCsv']);

// owner API: fanwall moderation, leads inbox, feature config
$r->post('/api/sites/{id}/fanwall/{postId}', [C\ApiController::class, 'fanwallAction']);
$r->post('/api/sites/{id}/leads/{leadId}', [C\ApiController::class, 'leadUpdate']);
$r->post('/api/sites/{id}/feature-config/{feature}', [C\ApiController::class, 'featureConfig']);

// visitor API
$r->get('/api/public/{slug}/captcha', [C\PublicApiController::class, 'captcha']);
$r->get('/api/public/{slug}/me', [C\PublicApiController::class, 'me']);
$r->post('/api/public/{slug}/fanwall', [C\PublicApiController::class, 'fanwall']);
$r->post('/api/public/{slug}/lead', [C\PublicApiController::class, 'lead']);
$r->post('/api/public/{slug}/claim', [C\PublicApiController::class, 'claim']);
$r->get('/{slug}/events/{id}/ics', [C\PublicSiteController::class, 'ics']);

// admin: billing (A08), coupons (A07), flags (A16)
$r->get('/admin/billing', [A\BillingController::class, 'index']);
$r->post('/admin/billing/invoices/{id}/refund', [A\BillingController::class, 'refund']);
$r->post('/admin/billing/subscriptions/{id}/simulate', [A\BillingController::class, 'simulate']);
$r->get('/admin/coupons', [A\CouponsController::class, 'index']);
$r->post('/admin/coupons/{id}', [A\CouponsController::class, 'save']);
$r->get('/admin/flags', [A\FlagsController::class, 'index']);
$r->post('/admin/flags/{key}', [A\FlagsController::class, 'save']);

// ================================================================ Phase 3
$r->get('/dashboard/referrals', [C\DashboardController::class, 'referrals']);
$r->get('/dashboard/account/export', [C\DashboardController::class, 'exportData']);
$r->get('/dashboard/sites/{id}/catalog.csv', [C\DashboardController::class, 'catalogCsv']);
$r->get('/dashboard/sites/{id}/analytics.csv', [C\DashboardController::class, 'analyticsCsv']);
$r->get('/dashboard/sites/{id}/inbox.csv', [C\DashboardController::class, 'inboxCsv']);
$r->post('/api/sites/{id}/live-status', [C\ApiController::class, 'liveStatus']);
$r->post('/api/sites/{id}/bookings/{bookingId}', [C\ApiController::class, 'bookingUpdate']);
$r->post('/api/sites/{id}/revisions', [C\ApiController::class, 'createRevision']);
$r->post('/api/sites/{id}/revisions/{revId}/restore', [C\ApiController::class, 'restoreRevision']);
$r->post('/api/sites/{id}/catalog-import', [C\ApiController::class, 'catalogImport']);
$r->post('/api/sites/{id}/duplicate', [C\ApiController::class, 'duplicateSite']);
$r->post('/api/public/{slug}/booking', [C\PublicApiController::class, 'booking']);

$r->get('/admin/admins', [A\AdminsController::class, 'index']);
$r->get('/admin/admins/me', [A\AdminsController::class, 'me']);
$r->post('/admin/admins/me/totp', [A\AdminsController::class, 'totp']);
$r->post('/admin/admins/{id}', [A\AdminsController::class, 'save']);
$r->get('/admin/broadcasts', [A\BroadcastsController::class, 'index']);
$r->post('/admin/broadcasts', [A\BroadcastsController::class, 'send']);
$r->get('/admin/analytics', [A\AnalyticsController::class, 'index']);
$r->get('/admin/backups', [A\BackupsController::class, 'index']);
$r->post('/admin/backups/run', [A\BackupsController::class, 'run']);
$r->post('/admin/backups/export', [A\BackupsController::class, 'export']);
$r->get('/admin/backups/{name}', [A\BackupsController::class, 'download']);

// ================================================================ Phase 4
$r->get('/directory', [C\DirectoryController::class, 'index']);
$r->get('/directory/{category}', [C\DirectoryController::class, 'category']);
$r->get('/directory/{category}/{city}', [C\DirectoryController::class, 'city']);
$r->get('/help', [C\HelpController::class, 'index']);
$r->get('/help/{slug}', [C\HelpController::class, 'article']);
$r->post('/help/{slug}/feedback', [C\HelpController::class, 'feedback']);
$r->get('/dashboard/support', [C\HelpController::class, 'tickets']);
$r->post('/dashboard/support', [C\HelpController::class, 'create']);
$r->get('/dashboard/support/{id}', [C\HelpController::class, 'ticket']);
$r->post('/dashboard/support/{id}', [C\HelpController::class, 'reply']);
$r->get('/dashboard/sites/{id}/followers.csv', [C\DashboardController::class, 'followersCsv']);
$r->get('/follow/confirm/{token}', [C\EngageController::class, 'confirm']);
$r->get('/follow/unsubscribe/{token}', [C\EngageController::class, 'unsubscribe']);
$r->get('/invite/{token}', [C\EngageController::class, 'invite']);
$r->get('/saved', [C\EngageController::class, 'saved']);
$r->get('/internal/tls-ask', [C\EngageController::class, 'tlsAsk']);
$r->get('/embed/{id}', [C\PublicSiteController::class, 'embed']);
$r->get('/{slug}/manifest.webmanifest', [C\PublicSiteController::class, 'manifest']);
$r->get('/{slug}/icon-{size}.png', [C\PublicSiteController::class, 'icon']);

$r->post('/api/sites/{id}/members', [C\ApiController::class, 'inviteMember']);
$r->post('/api/sites/{id}/members/{memberId}/revoke', [C\ApiController::class, 'revokeMember']);
$r->post('/api/sites/{id}/domains', [C\ApiController::class, 'addDomain']);
$r->post('/api/sites/{id}/domains/{domainId}/verify', [C\ApiController::class, 'verifyDomain']);
$r->post('/api/sites/{id}/domains/{domainId}/delete', [C\ApiController::class, 'removeDomain']);
$r->post('/api/sites/{id}/translations', [C\ApiController::class, 'saveTranslations']);
$r->post('/api/sites/{id}/campaigns', [C\ApiController::class, 'sendCampaign']);
$r->post('/api/sites/{id}/loyalty/rotate', [C\ApiController::class, 'rotateLoyaltyPin']);
$r->post('/api/public/{slug}/follow', [C\PublicApiController::class, 'follow']);
$r->post('/api/public/{slug}/save', [C\PublicApiController::class, 'save']);
$r->get('/api/public/{slug}/saved', [C\PublicApiController::class, 'saved']);
$r->post('/api/public/{slug}/vote', [C\PublicApiController::class, 'vote']);
$r->get('/api/public/{slug}/loyalty', [C\PublicApiController::class, 'loyalty']);
$r->post('/api/public/{slug}/loyalty', [C\PublicApiController::class, 'loyalty']);

$r->get('/admin/support', [A\SupportController::class, 'index']);
$r->get('/admin/support/{id}', [A\SupportController::class, 'show']);
$r->post('/admin/support/{id}', [A\SupportController::class, 'reply']);
$r->get('/admin/help', [A\SupportController::class, 'articles']);
$r->post('/admin/help/{id}', [A\SupportController::class, 'saveArticle']);
$r->get('/admin/abuse', [A\AbuseController::class, 'index']);
$r->post('/admin/abuse/run', [A\AbuseController::class, 'runAll']);
$r->post('/admin/abuse/settings', [A\AbuseController::class, 'settings']);
$r->post('/admin/abuse/{id}/scan', [A\AbuseController::class, 'scan']);

// ================================================================ Phase 5/6 (one route file per workstream, app/Routes/*.php)
foreach (glob(APP_PATH . '/Routes/*.php') as $__routeFile) {
    require $__routeFile;
}

// ---- public business page — must be last
$r->get('/{slug}', [C\PublicSiteController::class, 'show']);

$r->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
