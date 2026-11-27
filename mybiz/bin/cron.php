<?php
declare(strict_types=1);

/**
 * Housekeeping (run hourly, e.g. `docker compose exec app php bin/cron.php`).
 * Note: event/offer/override expiry is evaluated at read time — cron only tidies up.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\DB;
use App\Services\Billing;
use App\Services\Media;

// Billing: trial/plan ends, sandbox renewals + dunning retries, expiry reminders (Phase 2).
foreach (Billing::runScheduled() as $line) {
    echo "billing: $line\n";
}

// Phase 4: custom-domain DNS checks, follower alert digests, weekly insights, abuse scan, analytics partitions.
foreach ([
    'domains' => fn() => App\Services\Domains::recheckAll(),
    'alerts' => fn() => App\Services\Followers::runAlerts(),
    'insights' => fn() => App\Services\Insights::runWeekly(),
    'abuse' => fn() => App\Services\AbuseScan::run(),
    // Phase 5: A/B test conclusion, social auto-post queue (webhooks run per minute via bin/dispatch-webhooks.php).
    'experiments' => fn() => [App\Services\Experiments::cron() . ' test(s) concluded'],
    'social' => fn() => App\Services\Social\SocialPoster::cron(),
] as $job => $fn) {
    try {
        foreach ($fn() as $line) {
            echo "$job: $line\n";
        }
    } catch (Throwable $e) {
        echo "$job FAILED: {$e->getMessage()}\n";
        error_log("cron $job: $e");
    }
}
// Keep two months of future analytics partitions ahead of time (split the catch-all partition).
$parts = array_column(DB::all("SELECT PARTITION_NAME p FROM information_schema.partitions WHERE table_schema = DATABASE() AND table_name = 'analytics_events'"), 'p');
for ($i = 0; $i <= 2; $i++) {
    $month = new DateTimeImmutable("first day of +$i month", new DateTimeZone('UTC'));
    $name = 'p' . $month->format('Ym');
    if ($parts && !in_array($name, $parts, true) && in_array('p_future', $parts, true)) {
        $next = $month->modify('+1 month')->format('Y-m-01');
        DB::pdo()->exec("ALTER TABLE analytics_events REORGANIZE PARTITION p_future INTO (PARTITION $name VALUES LESS THAN (TO_DAYS('$next')), PARTITION p_future VALUES LESS THAN MAXVALUE)");
        echo "analytics: added partition $name\n";
        $parts[] = $name;
    }
}

// Purge owner accounts soft-deleted more than 30 days ago (FR-A5).
foreach (DB::all('SELECT id FROM users WHERE deleted_at IS NOT NULL AND deleted_at < UTC_TIMESTAMP() - INTERVAL 30 DAY') as $u) {
    foreach (DB::all('SELECT id FROM media WHERE user_id = ?', [$u['id']]) as $m) {
        Media::delete(['id' => $u['id']], (int)$m['id']);
    }
    DB::query('DELETE FROM sites WHERE user_id = ?', [$u['id']]);
    DB::query('DELETE FROM users WHERE id = ?', [$u['id']]);
    echo "Purged user {$u['id']}\n";
}

// Expired redirects and overrides.
$n = DB::query('DELETE FROM slug_history WHERE expires_at < UTC_TIMESTAMP()')->rowCount();
echo "Removed $n expired slug redirects\n";
$n = DB::query("UPDATE user_plans SET status = 'expired' WHERE status = 'active' AND ends_at IS NOT NULL AND ends_at < UTC_TIMESTAMP() - INTERVAL 7 DAY")->rowCount();
echo "Expired $n user plans (after grace)\n";
DB::query('DELETE FROM rate_limits WHERE window_start < UTC_TIMESTAMP() - INTERVAL 1 DAY AND (locked_until IS NULL OR locked_until < UTC_TIMESTAMP())');

// Stale page cache files.
foreach (glob(STORAGE_PATH . '/cache/pages/*.html') ?: [] as $f) {
    if (filemtime($f) < time() - 3600) {
        @unlink($f);
    }
}
echo "Done.\n";
