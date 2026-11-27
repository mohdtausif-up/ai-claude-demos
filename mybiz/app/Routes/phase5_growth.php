<?php
// Phase 5 routes (growth & experiments): G14 hero A/B test, G11 visitor referrals, V06 push alerts, G20 sponsored slots.
declare(strict_types=1);

/** @var App\Core\Router $r */

use App\Controllers as C;
use App\Controllers\Admin as A;

// owner screens and actions (CSRF on every POST; edit rights required)
$r->get('/dashboard/sites/{id}/growth', [C\GrowthOwnerController::class, 'index']);
$r->post('/dashboard/sites/{id}/growth/experiments', [C\GrowthOwnerController::class, 'startExperiment']);
$r->post('/dashboard/sites/{id}/growth/experiments/{expId}/finish', [C\GrowthOwnerController::class, 'finishExperiment']);
$r->post('/dashboard/sites/{id}/growth/referrals', [C\GrowthOwnerController::class, 'saveReferrals']);
$r->post('/dashboard/sites/{id}/growth/push', [C\GrowthOwnerController::class, 'sendPush']);
$r->post('/dashboard/sites/{id}/growth/sponsorship', [C\GrowthOwnerController::class, 'requestSponsorship']);
$r->post('/dashboard/sites/{id}/growth/sponsorship/{spId}/cancel', [C\GrowthOwnerController::class, 'cancelSponsorship']);

// visitor pages (cookie-free GET; no tracking)
$r->get('/{slug}/refer', [C\GrowthPublicController::class, 'refer']);
$r->get('/{slug}/alerts', [C\GrowthPublicController::class, 'alerts']);

// visitor API (same-origin + rate limited)
$r->post('/api/public/{slug}/referral/code', [C\GrowthPublicController::class, 'referralCode']);
$r->post('/api/public/{slug}/referral/redeem', [C\GrowthPublicController::class, 'redeem']);
$r->post('/api/public/{slug}/push/subscribe', [C\GrowthPublicController::class, 'pushSubscribe']);
$r->post('/api/public/{slug}/push/unsubscribe', [C\GrowthPublicController::class, 'pushUnsubscribe']);

// super admin: sponsored slots
$r->get('/admin/sponsorships', [A\GrowthSponsorshipsController::class, 'index']);
$r->post('/admin/sponsorships', [A\GrowthSponsorshipsController::class, 'grant']);
$r->post('/admin/sponsorships/{id}', [A\GrowthSponsorshipsController::class, 'decide']);
