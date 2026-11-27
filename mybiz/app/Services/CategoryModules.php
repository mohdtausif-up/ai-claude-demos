<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Pure logic for the Phase 6 category modules (PRD §15.2): happy-hour windows, league tables,
 * season labels, product search, WhatsApp order links, occasion grouping, table codes and the
 * enquiry-form validation for bouquet and airport-pickup requests. No I/O here, so it is unit-tested.
 */
final class CategoryModules
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public const NEARBY_KINDS = ['food' => 'Food & drink', 'temple' => 'Temples & worship', 'museum' => 'Museums & sights',
        'beach' => 'Beaches & nature', 'shopping' => 'Shopping', 'transport' => 'Transport', 'park' => 'Parks', 'other' => 'Other'];

    public const OTA_PROVIDERS = ['booking' => 'Booking.com', 'airbnb' => 'Airbnb', 'goibibo' => 'Goibibo', 'makemytrip' => 'MakeMyTrip',
        'agoda' => 'Agoda', 'expedia' => 'Expedia', 'other' => 'Other'];

    public const AMENITY_ICONS = ['wifi' => '📶', 'ac' => '❄️', 'parking' => '🅿️', 'pool' => '🏊', 'breakfast' => '🍳', 'gym' => '🏋️',
        'pet' => '🐾', 'tv' => '📺', 'laundry' => '🧺', 'kitchen' => '🍽️', 'power' => '🔌', 'lift' => '🛗', 'hot_water' => '🚿',
        'spa' => '💆', 'bar' => '🍸', 'security' => '🛡️', 'wheelchair' => '♿', 'ev_charging' => '🔋'];

    /** Occasion tags on flower-shop catalog items → heading labels (kept in sync with category_packs.php). */
    public const OCCASIONS = ['birthday' => 'Birthdays', 'wedding' => 'Weddings', 'anniversary' => 'Anniversaries',
        'valentines' => "Valentine's", 'mothers_day' => "Mother's Day", 'sympathy' => 'Sympathy', 'festival' => 'Festivals & puja'];

    // ------------------------------------------------------------------ time helpers

    /** "17:30" → minutes since midnight, or null when not a valid 24h time. */
    public static function minutes(?string $hhmm): ?int
    {
        if ($hhmm === null || !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($hhmm), $m)) {
            return null;
        }
        return (int)$m[1] * 60 + (int)$m[2];
    }

    /** Human countdown: "2h 05m", "45m", "30s". */
    public static function duration(int $seconds): string
    {
        $s = max(0, $seconds);
        if ($s >= 3600) {
            return intdiv($s, 3600) . 'h ' . str_pad((string)intdiv($s % 3600, 60), 2, '0', STR_PAD_LEFT) . 'm';
        }
        if ($s >= 60) {
            return intdiv($s, 60) . 'm';
        }
        return $s . 's';
    }

    // ------------------------------------------------------------------ happy hour (restaurant)

    /**
     * Find the active happy-hour window at $now, or the next one. Windows may cross midnight
     * (end earlier than start). Returns null when nothing is scheduled.
     *
     * @param array<int,array{title:string,days:array,start_time:string,end_time:string,note?:string}> $windows
     * @return array{state:string,title:string,note:string,starts_at:?DateTimeImmutable,ends_at:?DateTimeImmutable,seconds:int}|null
     */
    public static function happyHour(array $windows, DateTimeImmutable $now): ?array
    {
        $dayIdx = ((int)$now->format('N')) - 1;          // 0 = Monday
        $nowMin = (int)$now->format('H') * 60 + (int)$now->format('i');
        $midnight = $now->setTime(0, 0);
        $active = null;
        $next = null;

        foreach ($windows as $w) {
            $s = self::minutes($w['start_time'] ?? null);
            $e = self::minutes($w['end_time'] ?? null);
            $days = array_values(array_intersect(self::DAYS, (array)($w['days'] ?? [])));
            if ($s === null || $e === null || $s === $e || !$days) {
                continue;
            }
            $title = trim((string)($w['title'] ?? '')) ?: 'Happy hour';
            $note = trim((string)($w['note'] ?? ''));

            // Currently running: started today, or yesterday for a window that crosses midnight.
            foreach ([0, -1] as $off) {
                $startAbs = $off * 1440 + $s;
                $endAbs = $off * 1440 + ($e > $s ? $e : $e + 1440);
                if (in_array(self::DAYS[($dayIdx + $off + 7) % 7], $days, true) && $startAbs <= $nowMin && $nowMin < $endAbs) {
                    $ends = $midnight->modify('+' . $endAbs . ' minutes');
                    if ($active === null || $ends > $active['ends_at']) {
                        $active = ['state' => 'on', 'title' => $title, 'note' => $note, 'starts_at' => null, 'ends_at' => $ends,
                            'seconds' => $ends->getTimestamp() - $now->getTimestamp()];
                    }
                }
            }

            // Next start within the coming week.
            for ($k = 0; $k <= 7; $k++) {
                $startAbs = $k * 1440 + $s;
                if ($startAbs > $nowMin && in_array(self::DAYS[($dayIdx + $k) % 7], $days, true)) {
                    $starts = $midnight->modify('+' . $startAbs . ' minutes');
                    if ($next === null || $starts < $next['starts_at']) {
                        $next = ['state' => 'off', 'title' => $title, 'note' => $note, 'starts_at' => $starts, 'ends_at' => null,
                            'seconds' => $starts->getTimestamp() - $now->getTimestamp()];
                    }
                    break;
                }
            }
        }
        return $active ?? $next;
    }

    // ------------------------------------------------------------------ league table (sports)

    /**
     * Sort rows like a league: points, then wins, then team name. Equal points and wins share a position.
     * @return array<int,array<string,mixed>> rows with a `position` key added
     */
    public static function league(array $rows): array
    {
        usort($rows, function (array $a, array $b): int {
            return [$b['points'], $b['won'], strcasecmp((string)$a['team'], (string)$b['team'])]
                <=> [$a['points'], $a['won'], 0];
        });
        $pos = 0;
        $prevKey = null;
        foreach ($rows as $i => &$r) {
            $key = [(int)$r['points'], (int)$r['won']];
            if ($key !== $prevKey) {
                $pos = $i + 1;
                $prevKey = $key;
            }
            $r['position'] = $pos;
        }
        unset($r);
        return $rows;
    }

    /** Distinct season labels, newest first. */
    public static function seasons(array $rows): array
    {
        $s = array_values(array_unique(array_filter(array_map(fn($r) => trim((string)($r['season'] ?? '')), $rows), fn($v) => $v !== '')));
        rsort($s, SORT_NATURAL);
        return $s;
    }

    // ------------------------------------------------------------------ season archive (sports fixtures)

    /** Football-style season label for a date: seasons run July → June, e.g. 2025-08-14 → "2025/26". */
    public static function seasonLabel(DateTimeImmutable $d): string
    {
        $y = (int)$d->format('Y');
        $start = (int)$d->format('n') >= 7 ? $y : $y - 1;
        return $start . '/' . substr((string)($start + 1), -2);
    }

    // ------------------------------------------------------------------ product search (grocery)

    /** Lower-case words only, punctuation and symbols become spaces. */
    public static function normalize(string $text): string
    {
        $t = mb_strtolower($text);
        $t = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t) ?? '';
        return trim(preg_replace('/\s+/', ' ', $t) ?? '');
    }

    /** Every word of the query must appear in the haystack. An empty query matches everything. */
    public static function matches(string $haystack, string $query): bool
    {
        $words = array_filter(explode(' ', self::normalize($query)), fn($w) => $w !== '');
        if (!$words) {
            return true;
        }
        $hay = ' ' . self::normalize($haystack) . ' ';
        foreach ($words as $w) {
            if (!str_contains($hay, $w)) {
                return false;
            }
        }
        return true;
    }

    // ------------------------------------------------------------------ WhatsApp list (grocery)

    /** Clean a free-text list line: no control characters, bounded length. */
    public static function line(string $text, int $max = 80): string
    {
        $t = preg_replace('/[\r\n\t]+/', ' ', $text) ?? '';
        $t = trim((string)preg_replace('/[\x00-\x1F\x7F]/', '', $t));
        return mb_substr($t, 0, $max);
    }

    /**
     * wa.me link carrying a pre-filled order message. $items: [['title' => ..., 'qty' => ...], ...].
     * Returns null when the number has no valid length (8–15 digits, E.164 without the plus).
     */
    public static function whatsappLink(string $number, array $items, string $note = ''): ?string
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return null;
        }
        $lines = [];
        foreach (array_slice($items, 0, 40) as $it) {
            $title = self::line((string)($it['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $qty = trim((string)($it['qty'] ?? ''));
            $lines[] = '- ' . $title . ($qty !== '' ? ' x ' . self::line($qty, 12) : '');
        }
        if (!$lines) {
            return null;
        }
        $msg = "Hello, I'd like to order:\n" . implode("\n", $lines);
        $n = self::line($note, 300);
        if ($n !== '') {
            $msg .= "\n\nNote: " . $n;
        }
        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($msg);
    }

    // ------------------------------------------------------------------ occasions (flower shop)

    /**
     * Group items by occasion tag. An item with several occasion tags appears under each.
     * @param array<int,array{tags:array}> $items
     * @return array<int,array{key:string,label:string,items:array}>
     */
    public static function occasions(array $items, array $labels = self::OCCASIONS): array
    {
        $out = [];
        foreach ($labels as $key => $label) {
            $in = array_values(array_filter($items, fn($it) => in_array($key, (array)($it['tags'] ?? []), true)));
            if ($in) {
                $out[] = ['key' => (string)$key, 'label' => (string)$label, 'items' => $in];
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ table codes (restaurant)

    /** URL-safe table code: lower-case letters, digits and dashes, max 20 characters. */
    public static function tableCode(string $raw): string
    {
        $t = mb_strtolower(trim($raw));
        $t = preg_replace('/[^a-z0-9]+/', '-', $t) ?? '';
        return substr(trim($t, '-'), 0, 20);
    }

    /** Find the table whose code matches a visitor's ?table= value. */
    public static function findTable(array $tables, string $code): ?array
    {
        $want = self::tableCode($code);
        if ($want === '') {
            return null;
        }
        foreach ($tables as $t) {
            if (self::tableCode((string)($t['code'] !== '' ? $t['code'] : $t['label'])) === $want) {
                return $t;
            }
        }
        return null;
    }

    /** Public link for a table: /{slug}?table={code}. The page reads the code in JS, so the cached HTML stays shared. */
    public static function tableUrl(string $slug, string $code): string
    {
        return '/' . rawurlencode($slug) . '?table=' . rawurlencode(self::tableCode($code));
    }

    // ------------------------------------------------------------------ enquiry forms

    /** @return array{0:?array,1:?string} [cleaned, error] */
    public static function validateBouquet(array $in, DateTimeImmutable $today): array
    {
        $name = self::line((string)($in['name'] ?? ''), 100);
        $phone = trim((string)($in['phone'] ?? ''));
        $email = trim((string)($in['email'] ?? ''));
        $occasion = (string)($in['occasion'] ?? '');
        $budget = self::line((string)($in['budget'] ?? ''), 60);
        $date = trim((string)($in['date'] ?? ''));
        $notes = self::line((string)($in['notes'] ?? ''), 1000);
        if (mb_strlen($name) < 2) {
            return [null, 'Please enter your name.'];
        }
        if (strlen(preg_replace('/\D/', '', $phone)) < 7) {
            return [null, 'Please enter a phone number.'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [null, 'Please enter a valid email.'];
        }
        if (!array_key_exists($occasion, self::OCCASIONS)) {
            return [null, 'Please choose an occasion.'];
        }
        if ($date !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$d || $d->format('Y-m-d') !== $date || $d < $today->setTime(0, 0)) {
                return [null, 'Please choose a valid date (today or later).'];
            }
        }
        return [['name' => $name, 'phone' => $phone, 'email' => $email, 'occasion' => $occasion,
            'budget' => $budget, 'date' => $date, 'notes' => $notes], null];
    }

    /** @return array{0:?array,1:?string} */
    public static function validateAirport(array $in, DateTimeImmutable $today): array
    {
        $name = self::line((string)($in['name'] ?? ''), 100);
        $phone = trim((string)($in['phone'] ?? ''));
        $email = trim((string)($in['email'] ?? ''));
        $flight = self::line((string)($in['flight'] ?? ''), 30);
        $date = trim((string)($in['date'] ?? ''));
        $time = trim((string)($in['time'] ?? ''));
        $pax = (int)($in['passengers'] ?? 0);
        $notes = self::line((string)($in['notes'] ?? ''), 1000);
        if (mb_strlen($name) < 2) {
            return [null, 'Please enter your name.'];
        }
        if (strlen(preg_replace('/\D/', '', $phone)) < 7) {
            return [null, 'Please enter a phone number.'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [null, 'Please enter a valid email.'];
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date || $d < $today->setTime(0, 0)) {
            return [null, 'Please choose the arrival date (today or later).'];
        }
        if (self::minutes($time) === null) {
            return [null, 'Please enter the arrival time (HH:MM).'];
        }
        if ($pax < 1 || $pax > 20) {
            return [null, 'Passengers must be between 1 and 20.'];
        }
        return [['name' => $name, 'phone' => $phone, 'email' => $email, 'flight' => $flight, 'date' => $date,
            'time' => $time, 'passengers' => $pax, 'notes' => $notes], null];
    }

    // ------------------------------------------------------------------ safety helpers

    public static function isHttps(string $url): bool
    {
        return stripos($url, 'https://') === 0
            && !preg_match('/\s/', $url)
            && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}
