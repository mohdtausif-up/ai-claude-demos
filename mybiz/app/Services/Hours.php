<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/** Open/closed badge, timezone-aware (PRD C03, §8.6). */
final class Hours
{
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /**
     * @param array<int,array{opens:?string,closes:?string,is_closed:int|bool}> $week keyed by ISO weekday 1..7
     * @param array<string,array{opens:?string,closes:?string,is_closed:int|bool,label?:string}> $special keyed by Y-m-d
     * @param DateTimeImmutable $now in site timezone
     * @return array{open:bool,closing_soon:bool,label:string}|null null when no hours configured
     */
    public static function status(array $week, array $special, DateTimeImmutable $now): ?array
    {
        if (!$week && !$special) {
            return null;
        }
        // Check yesterday's overnight window first (e.g. 18:00–02:00).
        $yesterday = $now->modify('-1 day');
        $y = self::dayRule($week, $special, $yesterday);
        if ($y && !$y['is_closed'] && $y['opens'] && $y['closes'] && $y['closes'] <= $y['opens']) {
            $closeAt = self::at($now, $y['closes']);
            if ($now < $closeAt) {
                return self::openResult($now, $closeAt);
            }
        }
        $d = self::dayRule($week, $special, $now);
        if ($d && !$d['is_closed'] && $d['opens'] && $d['closes']) {
            $openAt = self::at($now, $d['opens']);
            $closeAt = self::at($now, $d['closes']);
            if ($closeAt <= $openAt) {
                $closeAt = $closeAt->modify('+1 day');
            }
            if ($now >= $openAt && $now < $closeAt) {
                return self::openResult($now, $closeAt);
            }
            if ($now < $openAt) {
                return ['open' => false, 'closing_soon' => false, 'label' => 'Closed · opens today at ' . self::fmt($d['opens'])];
            }
        }
        // Find the next opening within a week.
        for ($i = 1; $i <= 7; $i++) {
            $day = $now->modify("+$i day");
            $r = self::dayRule($week, $special, $day);
            if ($r && !$r['is_closed'] && $r['opens']) {
                $when = $i === 1 ? 'tomorrow' : $day->format('D');
                return ['open' => false, 'closing_soon' => false, 'label' => "Closed · opens $when at " . self::fmt($r['opens'])];
            }
        }
        return ['open' => false, 'closing_soon' => false, 'label' => 'Closed'];
    }

    private static function openResult(DateTimeImmutable $now, DateTimeImmutable $closeAt): array
    {
        $mins = (int)(($closeAt->getTimestamp() - $now->getTimestamp()) / 60);
        if ($mins <= 30) {
            return ['open' => true, 'closing_soon' => true, 'label' => "Open · closes in $mins min"];
        }
        return ['open' => true, 'closing_soon' => false, 'label' => 'Open now · closes at ' . self::fmt($closeAt->format('H:i'))];
    }

    private static function dayRule(array $week, array $special, DateTimeImmutable $day): ?array
    {
        $key = $day->format('Y-m-d');
        if (isset($special[$key])) {
            return self::norm($special[$key]);
        }
        $w = (int)$day->format('N');
        return isset($week[$w]) ? self::norm($week[$w]) : null;
    }

    private static function norm(array $r): array
    {
        return [
            'opens' => $r['opens'] ? substr((string)$r['opens'], 0, 5) : null,
            'closes' => $r['closes'] ? substr((string)$r['closes'], 0, 5) : null,
            'is_closed' => (bool)$r['is_closed'],
        ];
    }

    private static function at(DateTimeImmutable $day, string $hm): DateTimeImmutable
    {
        [$h, $m] = array_map('intval', explode(':', $hm));
        return $day->setTime($h, $m);
    }

    public static function fmt(?string $hm): string
    {
        if (!$hm) {
            return '';
        }
        $t = DateTimeImmutable::createFromFormat('H:i', substr($hm, 0, 5));
        return $t ? $t->format('g:i A') : $hm;
    }
}
