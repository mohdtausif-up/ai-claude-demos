<?php
declare(strict_types=1);

use App\Services\Loyalty;

return function (array $site, array $ent, array $ctx): ?array {
    return ['s' => Loyalty::settings($site), 'interactive' => !$ctx['preview']];
};
