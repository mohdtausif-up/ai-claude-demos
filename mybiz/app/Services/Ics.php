<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/** Add-to-calendar (V03): RFC 5545 .ics and Google Calendar template links. */
final class Ics
{
    /** Event datetimes are site-local wall time; convert to UTC "Z" stamps. */
    public static function utc(string $local, string $tz): string
    {
        return (new DateTimeImmutable($local, new DateTimeZone($tz)))->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    public static function end(array $ev): string
    {
        return $ev['ends_at'] ?: (new DateTimeImmutable($ev['starts_at']))->modify('+3 hours')->format('Y-m-d H:i:s');
    }

    public static function event(array $ev, array $site, string $url): string
    {
        $tz = $site['timezone'] ?: 'UTC';
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//BizPage//Events//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:event-' . $ev['id'] . '@' . (parse_url(app_url(), PHP_URL_HOST) ?: 'bizpage'),
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . self::utc($ev['starts_at'], $tz),
            'DTEND:' . self::utc(self::end($ev), $tz),
            'SUMMARY:' . self::esc($ev['title'] . ' — ' . $site['name']),
            'DESCRIPTION:' . self::esc(trim(($ev['description'] ?? '') . "\n" . $url)),
            'LOCATION:' . self::esc($ev['venue'] ?? ''),
            'URL:' . $url,
            'END:VEVENT', 'END:VCALENDAR',
        ];
        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    public static function googleUrl(array $ev, array $site, string $url): string
    {
        $tz = $site['timezone'] ?: 'UTC';
        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE',
            'text' => $ev['title'] . ' — ' . $site['name'],
            'dates' => self::utc($ev['starts_at'], $tz) . '/' . self::utc(self::end($ev), $tz),
            'details' => trim(($ev['description'] ?? '') . "\n" . $url),
            'location' => $ev['venue'] ?? '',
        ]);
    }

    public static function esc(string $s): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $s);
    }

    /** Fold lines longer than 75 octets (RFC 5545 §3.1). */
    public static function fold(string $line): string
    {
        $out = '';
        $limit = 75; // continuation lines start with a space, which counts toward the 75 octets
        while (strlen($line) > $limit) {
            $cut = $limit;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--; // don't split a UTF-8 sequence
            }
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
            $limit = 74;
        }
        return $out . $line;
    }
}
