<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Event status computed at read time, no cron dependency (PRD §5, §12).
 * Event datetimes are stored as the site's local wall-clock time; $now must be in the site timezone.
 */
final class EventStatus
{
    public const DEFAULT_DURATION = 'PT3H'; // when no end is given

    public static function compute(string $startsAt, ?string $endsAt, ?string $override, DateTimeImmutable $now): string
    {
        if ($override === 'cancelled') {
            return 'cancelled';
        }
        if (in_array($override, ['live', 'upcoming', 'past'], true)) {
            return $override;
        }
        $tz = $now->getTimezone();
        $start = new DateTimeImmutable($startsAt, $tz);
        $end = $endsAt ? new DateTimeImmutable($endsAt, $tz) : $start->add(new \DateInterval(self::DEFAULT_DURATION));
        if ($now < $start) {
            return 'upcoming';
        }
        return $now <= $end ? 'live' : 'past';
    }

    /**
     * Should this event appear publicly?
     * Past events are hidden on plans without archive; with archive they show until expires_at (if set).
     */
    public static function isVisible(string $status, bool $archive, ?string $expiresAt, DateTimeImmutable $now): bool
    {
        if ($status !== 'past') {
            return true;
        }
        if (!$archive) {
            return false;
        }
        return $expiresAt === null || $expiresAt === '' || new DateTimeImmutable($expiresAt, $now->getTimezone()) > $now;
    }
}
