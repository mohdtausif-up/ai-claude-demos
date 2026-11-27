<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\RateLimit;

// ---------------------------------------------------------------- fixed-window limiter (atomic)
test('rate limit allows exactly max hits per window and resets after expiry', function () {
    $key = 'test:ratelimit:' . bin2hex(random_bytes(6));
    $results = [];
    for ($i = 0; $i < 5; $i++) {
        $results[] = RateLimit::hit($key, 3, 60);
    }
    eq([true, true, true, false, false], $results, 'max 3 per window');

    // Expire the window in the DB and the next hit starts a fresh one.
    DB::query("UPDATE rate_limits SET window_start = UTC_TIMESTAMP() - INTERVAL 120 SECOND WHERE `key` = ?", [$key]);
    eq(true, RateLimit::hit($key, 3, 60), 'fresh window after expiry');
    eq(true, RateLimit::hit($key, 3, 60));
    DB::query('DELETE FROM rate_limits WHERE `key` = ?', [$key]);
});
