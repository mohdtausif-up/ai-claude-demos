<?php
// Phase 6 routes (categories B: salon, gym, photographer/real estate, temple/NGO). Owned by WS4; loaded by public/index.php.
declare(strict_types=1);

/** @var App\Core\Router $r */

use App\Controllers as C;

// owner: config for health badges, trial booking, donation, volunteer sign-up (CSRF header)
$r->post('/api/sites/{id}/cat-config/{feature}', [C\Phase6CatBController::class, 'saveConfig']);

// visitor: trial booking, volunteer sign-up, property enquiry (captcha + honeypot + rate limit)
$r->post('/api/public/{slug}/cat/{kind}', [C\Phase6CatBController::class, 'submit']);

// case-study sub-pages: platform path, and custom-domain root path
$r->get('/{slug}/case/{id}', [C\Phase6CatBController::class, 'caseStudy']);
$r->get('/case/{id}', [C\Phase6CatBController::class, 'caseStudyDomain']);
