<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use DateTimeImmutable;
use RuntimeException;

/**
 * G20 — Sponsored placement in the public directory.
 *
 * Owners request a Sponsored window (dates); an admin approves it after the business has paid by a manual
 * route (bank transfer, invoice). Admins can also grant a window directly. No card data or gateway is involved:
 * this records the amount due and the decision, nothing more. Approved, in-window listings rank above organic
 * results in the same category and city and are labelled "Sponsored" (see Directory::search()).
 */
final class Sponsorships
{
    public const MAX_MONTHS = 12;

    public static function priceMinorPerMonth(): int
    {
        return max(0, (int)env('SPONSOR_PRICE_MONTHLY_MINOR', '999'));
    }

    public static function currency(): string
    {
        $c = strtoupper(substr(trim((string)env('SPONSOR_CURRENCY', 'USD')), 0, 3));
        return preg_match('/^[A-Z]{3}$/', $c) ? $c : 'USD';
    }

    /** SQL predicate (no parameters) that is true when the listing alias $alias has a sponsored window right now. */
    public static function activeSql(string $alias = 's'): string
    {
        return "EXISTS (SELECT 1 FROM sponsorships sp WHERE sp.site_id = {$alias}.id AND sp.status = 'approved'"
            . ' AND sp.starts_at <= UTC_TIMESTAMP() AND sp.ends_at > UTC_TIMESTAMP())';
    }

    /** Owner request. $start and $end are 'Y-m-d' dates (UTC, inclusive start, exclusive end). Returns the request id. */
    public static function request(array $site, array $user, string $start, string $end): int
    {
        if (!Entitlements::can($site, 'sponsored_listing')) {
            throw new RuntimeException('Sponsored listings are available on the Business plan.');
        }
        [$from, $to, $days] = self::window($start, $end);
        if (self::overlaps((int)$site['id'], $from, $to, ['requested', 'approved'])) {
            throw new RuntimeException('This page already has a Sponsored request or booking that overlaps those dates.');
        }
        $months = (int)ceil($days / 30);
        return DB::insert('sponsorships', [
            'site_id' => $site['id'], 'status' => 'requested',
            'starts_at' => $from->format('Y-m-d H:i:s'), 'ends_at' => $to->format('Y-m-d H:i:s'),
            'amount_minor' => $months * self::priceMinorPerMonth(), 'currency' => self::currency(),
            'note' => 'Requested by owner; payment to be arranged manually.', 'requested_by' => $user['id'],
        ]);
    }

    /** Owner withdraws a request that has not been decided yet. */
    public static function cancel(array $site, int $id): void
    {
        $n = DB::update('sponsorships', ['status' => 'cancelled'], ['id' => $id, 'site_id' => $site['id'], 'status' => 'requested']);
        if ($n === 0) {
            throw new RuntimeException('Only a pending request can be cancelled.');
        }
    }

    /** Admin grants a window directly (no payment record beyond the note). */
    public static function grant(int $siteId, array $admin, string $start, string $end, string $note, int $amountMinor = 0): int
    {
        if (!DB::value('SELECT 1 FROM sites WHERE id = ? AND deleted_at IS NULL', [$siteId])) {
            throw new RuntimeException('Site not found.');
        }
        [$from, $to] = self::window($start, $end);
        if (self::overlaps($siteId, $from, $to, ['approved'])) {
            throw new RuntimeException('This page already has an approved Sponsored window overlapping those dates.');
        }
        $id = DB::insert('sponsorships', [
            'site_id' => $siteId, 'status' => 'approved',
            'starts_at' => $from->format('Y-m-d H:i:s'), 'ends_at' => $to->format('Y-m-d H:i:s'),
            'amount_minor' => max(0, $amountMinor), 'currency' => self::currency(),
            'note' => mb_substr(trim($note), 0, 255), 'decided_by' => $admin['id'] ?? null, 'decided_at' => now_sql(),
        ]);
        Audit::admin($admin, 'sponsorship.grant', 'site', $siteId, ['sponsorship' => $id]);
        PageCache::forgetSite($siteId);
        return $id;
    }

    /** Admin decision on a requested window: 'approve' | 'reject'. */
    public static function decide(int $id, array $admin, string $action, string $note = ''): void
    {
        $sp = DB::one('SELECT * FROM sponsorships WHERE id = ?', [$id]);
        if (!$sp || $sp['status'] !== 'requested') {
            throw new RuntimeException('This request is no longer pending.');
        }
        $status = match ($action) {
            'approve' => 'approved',
            'reject' => 'rejected',
            default => throw new RuntimeException('Unknown action.'),
        };
        if ($status === 'approved' && self::overlaps((int)$sp['site_id'], new DateTimeImmutable($sp['starts_at']), new DateTimeImmutable($sp['ends_at']), ['approved'])) {
            throw new RuntimeException('Another approved window overlaps these dates.');
        }
        DB::update('sponsorships', [
            'status' => $status, 'decided_by' => $admin['id'] ?? null, 'decided_at' => now_sql(),
            'note' => mb_substr(trim($note) !== '' ? trim($note) : (string)$sp['note'], 0, 255),
        ], ['id' => $id]);
        Audit::admin($admin, 'sponsorship.' . $action, 'sponsorship', $id, ['site_id' => $sp['site_id']]);
        PageCache::forgetSite((int)$sp['site_id']);
        $site = DB::one('SELECT * FROM sites WHERE id = ?', [$sp['site_id']]);
        if ($site) {
            Notify::owner((int)$site['user_id'], (int)$site['id'], 'sponsorship', 'Sponsored listing ' . $status,
                $status === 'approved' ? 'Your Sponsored slot is live in the directory for the dates you requested.' : 'Your Sponsored request was not approved. ' . $note,
                '/dashboard/sites/' . $site['id'] . '/growth');
        }
    }

    /** Pure: validates 'Y-m-d' dates. Returns [from, to, days]. */
    public static function window(string $start, string $end): array
    {
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $start, new \DateTimeZone('UTC'));
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $end, new \DateTimeZone('UTC'));
        if (!$from || !$to || $from->format('Y-m-d') !== $start || $to->format('Y-m-d') !== $end) {
            throw new RuntimeException('Enter valid start and end dates.');
        }
        $today = new DateTimeImmutable('today', new \DateTimeZone('UTC'));
        if ($from < $today) {
            throw new RuntimeException('The start date cannot be in the past.');
        }
        $days = (int)$from->diff($to)->format('%a');
        if ($days < 1) {
            throw new RuntimeException('The end date must be after the start date.');
        }
        if ($days > self::MAX_MONTHS * 31) {
            throw new RuntimeException('A Sponsored window can be at most ' . self::MAX_MONTHS . ' months.');
        }
        return [$from, $to, $days];
    }

    private static function overlaps(int $siteId, DateTimeImmutable $from, DateTimeImmutable $to, array $statuses): bool
    {
        $ph = implode(',', array_fill(0, count($statuses), '?'));
        return (bool)DB::value(
            "SELECT 1 FROM sponsorships WHERE site_id = ? AND status IN ($ph) AND starts_at < ? AND ends_at > ? LIMIT 1",
            [$siteId, ...$statuses, $to->format('Y-m-d H:i:s'), $from->format('Y-m-d H:i:s')]
        );
    }
}
