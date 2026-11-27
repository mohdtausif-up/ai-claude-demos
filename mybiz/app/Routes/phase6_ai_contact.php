<?php
// Phase 6 routes (WS1: AI, payments-off contact us). Owned by one workstream; loaded by public/index.php.
declare(strict_types=1);

use App\Controllers as C;
use App\Controllers\Admin as A;

/** @var App\Core\Router $r */

// ---- Contact us (public)
$r->get('/contact', [C\ContactController::class, 'form']);
$r->post('/contact', [C\ContactController::class, 'submit']);

// ---- Contact requests (admin, support area)
$r->get('/admin/contact-requests', [A\ContactRequestsController::class, 'index']);
$r->get('/admin/contact-requests/{id}', [A\ContactRequestsController::class, 'show']);
$r->post('/admin/contact-requests/{id}', [A\ContactRequestsController::class, 'update']);
