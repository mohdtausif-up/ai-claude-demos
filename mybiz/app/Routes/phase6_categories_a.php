<?php
// Phase 6 routes (categories A: restaurant, hotel, sports, grocery, flower shop). Owned by one workstream; loaded by public/index.php.
declare(strict_types=1);

/** @var App\Core\Router $r */

// Public enquiry forms: bouquet_request and airport_pickup (stored as leads).
$r->post('/api/public/{slug}/cat-request/{kind}', [App\Controllers\Phase6CatRequestController::class, 'request']);
