<?php
// Phase 6 routes (core admin & owner gaps): C26 awards, FR-S2 user delete, FR-S4 feature create,
// FR-S7/S10 admin catalog & settings, F8 review photos & CSV export.
// Note: POST /admin/features/new is handled by FeaturesController::update('new') (see that file).
declare(strict_types=1);

/** @var App\Core\Router $r */

use App\Controllers as C;
use App\Controllers\Admin as A;

// FR-S2 — account deletion (Super Admin; confirmation + audit inside the controller)
$r->post('/admin/users/{id}/delete', [A\UsersController::class, 'delete']);

// FR-S4 — feature creation form (POST is routed through FeaturesController::update('new'))
$r->get('/admin/features/new', [A\FeaturesController::class, 'newForm']);

// F8 — owner exports every review as CSV
$r->get('/dashboard/sites/{id}/reviews.csv', [C\DashboardController::class, 'reviewsCsv']);
