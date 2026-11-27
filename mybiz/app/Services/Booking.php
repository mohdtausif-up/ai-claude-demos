<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use DateTimeImmutable;

/** Reservation / appointment / stay requests (C23). */
final class Booking
{
    public const MODES = ['table', 'appointment', 'stay', 'trial'];

    /** Effective booking settings: owner config over category-pack defaults. */
    public static function settings(array $site, ?string $categoryKey = null): array
    {
        $categoryKey ??= (string)DB::value('SELECT `key` FROM categories WHERE id = ?', [$site['category_id']]);
        $pack = CategoryPack::for($categoryKey)['booking'] ?? [];
        $cfg = Sites::featureConfig($site, 'booking');
        $mode = in_array($cfg['mode'] ?? '', self::MODES, true) ? $cfg['mode'] : ($pack['mode'] ?? 'appointment');
        $services = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($cfg['services'] ?? '')) ?: [])));
        if (!$services && !empty($pack['services_from_catalog'])) {
            $services = array_column(DB::all('SELECT title FROM catalog_items WHERE site_id = ? AND is_active = 1 AND is_available = 1 ORDER BY sort_order LIMIT 50', [$site['id']]), 'title');
        }
        return [
            'mode' => $mode,
            'cta' => ($cfg['cta'] ?? '') ?: ($pack['cta'] ?? 'Send request'),
            'intro' => (string)($cfg['intro'] ?? ''),
            'notice_hours' => max(0, (int)($cfg['notice_hours'] ?? 2)),
            'max_days_ahead' => max(1, (int)($cfg['max_days_ahead'] ?? 60)),
            'max_party' => max(1, (int)($cfg['max_party'] ?? 20)),
            'services' => $services,
        ];
    }

    /**
     * Pure validation of a request against settings. @return array{0:?array,1:?string} [clean, error]
     * $now must be in the site time zone.
     */
    public static function validate(array $in, array $s, DateTimeImmutable $now): array
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($in['date'] ?? ''), $now->getTimezone());
        if (!$date) {
            return [null, 'Please choose a date.'];
        }
        $time = null;
        if ($s['mode'] !== 'stay') {
            if (!preg_match('/^\d{2}:\d{2}$/', (string)($in['time'] ?? ''))) {
                return [null, 'Please choose a time.'];
            }
            $time = $in['time'];
            [$h, $m] = array_map('intval', explode(':', $time));
            $when = $date->setTime($h, $m);
        } else {
            $when = $date->setTime(23, 59);
        }
        if ($when < $now->modify('+' . $s['notice_hours'] . ' hours')) {
            return [null, $s['notice_hours'] ? "Please book at least {$s['notice_hours']} hour(s) in advance." : 'That time has already passed.'];
        }
        if ($date > $now->setTime(0, 0)->modify('+' . $s['max_days_ahead'] . ' days')) {
            return [null, "Bookings open up to {$s['max_days_ahead']} days ahead."];
        }
        $end = null;
        if ($s['mode'] === 'stay') {
            $end = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($in['end_date'] ?? ''), $now->getTimezone());
            if (!$end || $end <= $date) {
                return [null, 'Check-out must be after check-in.'];
            }
            if ($date->diff($end)->days > 60) {
                return [null, 'Please contact us directly for stays longer than 60 nights.'];
            }
        }
        $party = null;
        if (in_array($s['mode'], ['table', 'stay'], true)) {
            $party = (int)($in['party_size'] ?? 0);
            if ($party < 1 || $party > $s['max_party']) {
                return [null, "Party size must be between 1 and {$s['max_party']}."];
            }
        }
        $service = trim((string)($in['service'] ?? ''));
        if ($s['services'] && $s['mode'] === 'appointment') {
            if (!in_array($service, $s['services'], true)) {
                return [null, 'Please choose a service.'];
            }
        } else {
            $service = mb_substr($service, 0, 120);
        }
        return [['date' => $date->format('Y-m-d'), 'time' => $time, 'end_date' => $end?->format('Y-m-d'), 'party_size' => $party, 'service' => $service], null];
    }

    public static function describe(array $r): string
    {
        $d = (new DateTimeImmutable($r['date']))->format('D j M Y');
        $s = $d . ($r['time'] ? ' at ' . Hours::fmt(substr((string)$r['time'], 0, 5)) : '');
        if ($r['end_date']) {
            $s .= ' → ' . (new DateTimeImmutable($r['end_date']))->format('D j M Y');
        }
        if ($r['party_size']) {
            $s .= ' · ' . (int)$r['party_size'] . ' guest' . ((int)$r['party_size'] === 1 ? '' : 's');
        }
        return $s . ($r['service'] ? ' · ' . $r['service'] : '');
    }
}
