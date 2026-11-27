<?php
declare(strict_types=1);

/**
 * Phase 5 (M15): deliver queued webhooks and retries. Run every minute, e.g.
 *   * * * * *  docker compose exec -T app php bin/dispatch-webhooks.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

foreach (App\Services\Webhooks::cron() as $line) {
    echo "webhooks: $line\n";
}
