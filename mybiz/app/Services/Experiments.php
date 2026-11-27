<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use RuntimeException;

/**
 * G14 — A/B test on the hero (tagline + cover photo).
 *
 * Cookie-free by design: the public page sets no tracking cookie. A visitor is bucketed by hashing the
 * site id with the daily-salted IP hash that analytics already stores (ip_hash()). The same network is
 * therefore shown the same version for a day, and the stored analytics events can be re-bucketed later,
 * so no per-visitor variant has to be persisted.
 *
 * Caching: the variant is part of the PageCache key (see cacheVariant()), so each variant is cached
 * separately and PageCache::forgetSlug() still clears all of them.
 *
 * Decision: two-proportion z-test on distinct visitors that converted (call / WhatsApp / directions)
 * vs. distinct visitors who viewed. Winner is applied to the site and the experiment ends when both
 * variants reached min_sample visitors and p < 0.05, or it ends without a winner after MAX_DAYS.
 */
final class Experiments
{
    public const MAX_DAYS = 60;
    public const ALPHA = 0.05;
    public const CONVERSION_TYPES = ['call', 'whatsapp', 'directions'];

    /** @var array<string, ?array> per-request memo: slug => running experiment row or null */
    private static array $memo = [];

    /** Variant ('A'|'B') for this request, or null when no experiment is running for the slug. */
    public static function select(string $slug): ?string
    {
        $exp = self::runningForSlug($slug);
        return $exp ? self::bucket((int)$exp['site_id'], ip_hash(), (int)$exp['split_pct']) : null;
    }

    /** Cache variant suffix so A and B are cached separately (PageCache::get/put second argument). */
    public static function cacheVariant(string $lang, ?string $variant): string
    {
        return $variant === null ? $lang : $lang . '|exp' . $variant;
    }

    /** Returns the site row with the variant's hero values applied (B only; A is the stored content). */
    public static function apply(array $site, ?string $variant): array
    {
        if ($variant !== 'B') {
            return $site;
        }
        $exp = self::runningForSite((int)$site['id']);
        return $exp ? self::withVariantB($site, $exp) : $site;
    }

    public static function bucket(int $siteId, string $ipHash, int $splitPct): string
    {
        $n = (int)(hexdec(substr(hash('sha256', $siteId . '|' . $ipHash), 0, 8)) % 100);
        return $n < $splitPct ? 'B' : 'A';
    }

    public static function runningForSite(int $siteId): ?array
    {
        return DB::one("SELECT * FROM experiments WHERE site_id = ? AND status = 'running' ORDER BY id DESC LIMIT 1", [$siteId]);
    }

    private static function runningForSlug(string $slug): ?array
    {
        $key = strtolower($slug);
        if (!array_key_exists($key, self::$memo)) {
            self::$memo[$key] = DB::one(
                "SELECT e.* FROM experiments e JOIN sites s ON s.id = e.site_id
                  WHERE s.slug = ? AND s.deleted_at IS NULL AND e.status = 'running' ORDER BY e.id DESC LIMIT 1",
                [$key]
            );
        }
        return self::$memo[$key];
    }

    /** Pure: hero values for variant B. Empty tagline / no photo keeps the A value. */
    public static function withVariantB(array $site, array $exp): array
    {
        if (($exp['b_tagline'] ?? '') !== '') {
            $site['tagline'] = $exp['b_tagline'];
        }
        if (!empty($exp['b_cover_media_id'])) {
            $site['cover_media_id'] = (int)$exp['b_cover_media_id'];
        }
        return $site;
    }

    /**
     * Results per variant from analytics events since the experiment started.
     * Visitors = distinct daily-hashed IPs with a 'view'; converted = those also with a conversion event.
     */
    public static function stats(array $exp): array
    {
        $siteId = (int)$exp['site_id'];
        $split = (int)$exp['split_pct'];
        $since = (string)$exp['started_at'];
        $out = ['A' => ['visitors' => 0, 'converted' => 0, 'rate' => 0.0], 'B' => ['visitors' => 0, 'converted' => 0, 'rate' => 0.0]];

        $viewers = array_column(DB::all(
            "SELECT DISTINCT ip_hash FROM analytics_events WHERE site_id = ? AND type = 'view' AND created_at >= ?", [$siteId, $since]
        ), 'ip_hash');
        $ph = implode(',', array_fill(0, count(self::CONVERSION_TYPES), '?'));
        $converters = array_column(DB::all(
            "SELECT DISTINCT ip_hash FROM analytics_events WHERE site_id = ? AND created_at >= ? AND type IN ($ph)",
            [$siteId, $since, ...self::CONVERSION_TYPES]
        ), 'ip_hash');
        $convSet = array_flip($converters);

        foreach ($viewers as $ip) {
            $v = self::bucket($siteId, (string)$ip, $split);
            $out[$v]['visitors']++;
            if (isset($convSet[$ip])) {
                $out[$v]['converted']++;
            }
        }
        foreach (['A', 'B'] as $v) {
            $out[$v]['rate'] = $out[$v]['visitors'] ? $out[$v]['converted'] / $out[$v]['visitors'] : 0.0;
        }
        return $out;
    }

    /** Two-proportion z-test (pooled), two-sided. Returns z and p. */
    public static function ztest(int $c1, int $n1, int $c2, int $n2): array
    {
        if ($n1 === 0 || $n2 === 0) {
            return ['z' => 0.0, 'p' => 1.0];
        }
        $pool = ($c1 + $c2) / ($n1 + $n2);
        $se = sqrt($pool * (1 - $pool) * (1 / $n1 + 1 / $n2));
        if ($se <= 0.0) {
            return ['z' => 0.0, 'p' => 1.0];
        }
        $z = ($c2 / $n2 - $c1 / $n1) / $se;
        return ['z' => $z, 'p' => self::erfc(abs($z) / sqrt(2))];
    }

    /** Winner ('A'|'B') when both variants have min_sample visitors and the difference is significant; else null. */
    public static function decide(array $stats, int $minSample, float $alpha = self::ALPHA): ?string
    {
        if ($stats['A']['visitors'] < $minSample || $stats['B']['visitors'] < $minSample) {
            return null;
        }
        $t = self::ztest($stats['A']['converted'], $stats['A']['visitors'], $stats['B']['converted'], $stats['B']['visitors']);
        if ($t['p'] >= $alpha) {
            return null;
        }
        return $stats['B']['rate'] > $stats['A']['rate'] ? 'B' : 'A';
    }

    /** Complementary error function (Numerical Recipes erfcc, fractional error < 1.2e-7). */
    public static function erfc(float $x): float
    {
        $z = abs($x);
        $t = 1.0 / (1.0 + 0.5 * $z);
        $c = [-1.26551223, 1.00002368, 0.37409196, 0.09678418, -0.18628806, 0.27886807,
            -1.13520398, 1.48851587, -0.82215223, 0.17087277];
        $p = 0.0;
        for ($i = count($c) - 1; $i >= 1; $i--) {
            $p = $c[$i] + $t * $p;
        }
        $ans = $t * exp(-$z * $z + $c[0] + $t * $p);
        return $x >= 0 ? $ans : 2.0 - $ans;
    }

    /** Owner action: start a test. Throws RuntimeException with a message shown to the owner. */
    public static function start(array $site, array $user, array $in): int
    {
        if (!Entitlements::can($site, 'ab_test')) {
            throw new RuntimeException('A/B tests are available on the Business plan.');
        }
        if (self::runningForSite((int)$site['id'])) {
            throw new RuntimeException('A test is already running. End it before starting another.');
        }
        $tagline = str_in($in, 'b_tagline', 160);
        $coverId = (int)($in['b_cover_media_id'] ?? 0);
        if ($coverId && !DB::value('SELECT 1 FROM media WHERE id = ? AND user_id = ?', [$coverId, $site['user_id']])) {
            throw new RuntimeException('Choose a photo from your media library.');
        }
        if ($tagline === '' && !$coverId) {
            throw new RuntimeException('Give version B a different tagline or photo.');
        }
        if ($tagline === (string)$site['tagline'] && (!$coverId || $coverId === (int)$site['cover_media_id'])) {
            throw new RuntimeException('Version B is identical to version A.');
        }
        $split = max(10, min(90, (int)($in['split_pct'] ?? 50)));
        $minSample = max(50, min(5000, (int)($in['min_sample'] ?? 200)));
        $id = DB::insert('experiments', [
            'site_id' => $site['id'], 'target' => 'hero', 'status' => 'running', 'split_pct' => $split, 'min_sample' => $minSample,
            'b_tagline' => $tagline, 'b_cover_media_id' => $coverId ?: null,
            'a_snapshot' => jencode(['tagline' => $site['tagline'], 'cover_media_id' => $site['cover_media_id']]),
            'created_by' => (int)$user['id'],
        ]);
        PageCache::forgetSite((int)$site['id']);
        Audit::log('owner', (int)$user['id'], 'experiment.start', 'site', (int)$site['id'], ['experiment' => $id, 'split' => $split]);
        return $id;
    }

    /**
     * Owner action on a running test. $winner 'A' keeps the current hero; 'B' applies version B;
     * null just ends the test (version A stays).
     */
    public static function finish(array $site, array $user, int $expId, ?string $winner): void
    {
        $exp = DB::one('SELECT * FROM experiments WHERE id = ? AND site_id = ?', [$expId, $site['id']]);
        if (!$exp || $exp['status'] !== 'running') {
            throw new RuntimeException('That test is not running.');
        }
        self::conclude($exp, $winner, 'owner');
        Audit::log('owner', (int)$user['id'], 'experiment.end', 'site', (int)$site['id'], ['experiment' => $expId, 'winner' => $winner]);
    }

    /** Hourly housekeeping: decide running tests. Returns the number of tests concluded. */
    public static function cron(): int
    {
        $n = 0;
        foreach (DB::all("SELECT * FROM experiments WHERE status = 'running'") as $exp) {
            $site = DB::one('SELECT * FROM sites WHERE id = ? AND deleted_at IS NULL', [$exp['site_id']]);
            if (!$site || !Entitlements::can($site, 'ab_test')) {
                self::conclude($exp, null, 'timeout'); // deleted site or lapsed plan: version A stays
                $n++;
                continue;
            }
            $winner = self::decide(self::stats($exp), (int)$exp['min_sample']);
            if ($winner !== null) {
                self::conclude($exp, $winner, 'auto');
                $n++;
            } elseif (strtotime((string)$exp['started_at']) < time() - self::MAX_DAYS * 86400) {
                self::conclude($exp, null, 'timeout');
                $n++;
            }
        }
        return $n;
    }

    private static function conclude(array $exp, ?string $winner, string $by): void
    {
        $site = DB::one('SELECT * FROM sites WHERE id = ?', [$exp['site_id']]);
        DB::transaction(function () use ($exp, $site, $winner, $by): void {
            $n = DB::update('experiments', ['status' => 'ended', 'winner' => $winner, 'decided_by' => $by, 'ended_at' => now_sql()],
                ['id' => $exp['id'], 'status' => 'running']);
            if ($n === 0) {
                return; // already concluded elsewhere
            }
            if ($winner === 'B' && $site) {
                $b = self::withVariantB($site, $exp);
                DB::update('sites', ['tagline' => $b['tagline'], 'cover_media_id' => $b['cover_media_id']], ['id' => $site['id']]);
                Sites::touch($site);
            }
        });
        if ($site) {
            PageCache::forgetSite((int)$site['id']);
        }
        if ($site && $by !== 'owner') {
            $msg = $winner ? "Version $winner won and is now your hero." : 'The test ended without a clear winner. Your original hero stays.';
            Notify::owner((int)$site['user_id'], (int)$site['id'], 'experiment', 'Hero A/B test finished', $msg,
                '/dashboard/sites/' . $site['id'] . '/growth');
        }
    }
}
