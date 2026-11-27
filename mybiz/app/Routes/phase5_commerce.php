<?php
// Phase 5 routes (commerce). Owned by one workstream; registered from public/index.php.
declare(strict_types=1);

/** @var App\Core\Router $r */
use App\Controllers\Admin as A;
use App\Controllers as C;

// ---- Orders-lite (public): order form post, tracking page (reference + contact) ----
$r->post('/{slug}/order-request', [C\OrderRequestsController::class, 'submit']);
$r->get('/{slug}/order-status', [C\OrderRequestsController::class, 'trackPage']);
$r->post('/{slug}/order-status', [C\OrderRequestsController::class, 'track']);

// ---- Orders-lite (owner) ----
$r->get('/dashboard/sites/{id}/orders', [C\OrderRequestsController::class, 'board']);
$r->post('/dashboard/sites/{id}/order-settings', [C\OrderRequestsController::class, 'saveSettings']);
$r->post('/dashboard/sites/{id}/orders/{orderId}', [C\OrderRequestsController::class, 'update']);

// ---- Tax invoice settings (owner) ----
$r->get('/dashboard/billing/tax', [C\TaxController::class, 'show']);
$r->post('/dashboard/billing/tax', [C\TaxController::class, 'save']);

// ---- Template marketplace: designer ----
$r->get('/dashboard/designer', [C\MarketplaceController::class, 'index']);
$r->post('/dashboard/designer', [C\MarketplaceController::class, 'saveProfile']);
$r->post('/dashboard/designer/templates', [C\MarketplaceController::class, 'saveTemplate']);
$r->post('/dashboard/designer/templates/{id}/submit', [C\MarketplaceController::class, 'submit']);

// ---- Template marketplace: admin review ----
$r->get('/admin/marketplace', [A\MarketplaceController::class, 'index']);
$r->post('/admin/marketplace/{id}/{action}', [A\MarketplaceController::class, 'act']);
