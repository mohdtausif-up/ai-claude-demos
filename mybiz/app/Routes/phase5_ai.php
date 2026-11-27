<?php
// Phase 5 routes (ai). Owned by the AI & social workstream; registered from public/index.php.
declare(strict_types=1);

/** @var App\Core\Router $r */

// ---- G17 AI writing assistant
$r->get('/dashboard/sites/{id}/ai', [App\Controllers\AiController::class, 'page']);
$r->post('/api/sites/{id}/ai/settings', [App\Controllers\AiController::class, 'settings']);
$r->post('/api/sites/{id}/ai/generate', [App\Controllers\AiController::class, 'generate']);
$r->post('/api/sites/{id}/ai/apply', [App\Controllers\AiController::class, 'apply']);

// ---- G18 social auto-post
$r->get('/dashboard/sites/{id}/social', [App\Controllers\SocialController::class, 'page']);
$r->post('/api/sites/{id}/social/connect', [App\Controllers\SocialController::class, 'connect']);
$r->post('/api/sites/{id}/social/disconnect', [App\Controllers\SocialController::class, 'disconnect']);
$r->post('/api/sites/{id}/social/settings', [App\Controllers\SocialController::class, 'settings']);
$r->post('/api/sites/{id}/social/posts', [App\Controllers\SocialController::class, 'post']);
$r->post('/api/sites/{id}/social/posts/{postId}/cancel', [App\Controllers\SocialController::class, 'cancel']);
$r->post('/api/sites/{id}/social/posts/{postId}/retry', [App\Controllers\SocialController::class, 'retry']);
