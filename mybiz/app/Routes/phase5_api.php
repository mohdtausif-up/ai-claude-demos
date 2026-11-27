<?php
// Phase 5 routes (api). Owned by one workstream; registered from public/index.php.
declare(strict_types=1);

/** @var App\Core\Router $r */

use App\Controllers as C;

// ---- developer docs (public)
$r->get('/docs/api', [C\Phase5ApiController::class, 'docs']);

// ---- owner: API keys & webhooks (session + CSRF; owner role only)
$r->get('/dashboard/sites/{id}/api', [C\Phase5ApiController::class, 'index']);
$r->post('/dashboard/sites/{id}/api/keys', [C\Phase5ApiController::class, 'createKey']);
$r->post('/dashboard/sites/{id}/api/keys/{keyId}/revoke', [C\Phase5ApiController::class, 'revokeKey']);
$r->post('/dashboard/sites/{id}/api/hooks', [C\Phase5ApiController::class, 'createHook']);
$r->post('/dashboard/sites/{id}/api/hooks/{hookId}/status', [C\Phase5ApiController::class, 'toggleHook']);
$r->post('/dashboard/sites/{id}/api/hooks/{hookId}/rotate', [C\Phase5ApiController::class, 'rotateHook']);
$r->post('/dashboard/sites/{id}/api/hooks/{hookId}/test', [C\Phase5ApiController::class, 'testHook']);
$r->post('/dashboard/sites/{id}/api/hooks/{hookId}/delete', [C\Phase5ApiController::class, 'deleteHook']);

// ---- public REST API v1 (Bearer API key). Keep these above the public site catch-all.
$r->get('/v1/site', [C\ApiV1Controller::class, 'site']);
$r->get('/v1/hours', [C\ApiV1Controller::class, 'hours']);
$r->get('/v1/catalog', [C\ApiV1Controller::class, 'catalog']);
$r->get('/v1/events', [C\ApiV1Controller::class, 'events']);
$r->get('/v1/reviews', [C\ApiV1Controller::class, 'reviews']);
$r->post('/v1/leads', [C\ApiV1Controller::class, 'createLead']);

// ---- Zapier / Make REST hooks (M16)
$r->post('/v1/hooks', [C\ApiV1Controller::class, 'subscribe']);
$r->post('/v1/hooks/{id}/unsubscribe', [C\ApiV1Controller::class, 'unsubscribe']);
$r->get('/v1/hooks/samples', [C\ApiV1Controller::class, 'sample']);
