<?php
// Phase 6 routes (integrations). Owned by one workstream; loaded by public/index.php.
declare(strict_types=1);

use App\Controllers\SocialAuthController;

/** @var App\Core\Router $r */

// ---- social sign-in (Facebook, Apple, Microsoft). Google keeps /auth/google.
$r->get('/auth/social/{provider}', [SocialAuthController::class, 'start']);
$r->get('/auth/social/{provider}/callback', [SocialAuthController::class, 'callback']);
$r->post('/auth/social/{provider}/callback', [SocialAuthController::class, 'callback']);
$r->get('/auth/visitor/social/{provider}', [SocialAuthController::class, 'visitorStart']);
