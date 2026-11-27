<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Polls / quick votes (C29). */
final class Polls
{
    /** Pure: options text → 2..6 trimmed, de-duplicated options. */
    public static function options(string $text): array
    {
        $o = array_values(array_unique(array_filter(array_map(fn($l) => mb_substr(trim($l), 0, 100), preg_split('/\R/', $text) ?: []), 'strlen')));
        return array_slice($o, 0, 6);
    }

    public static function results(int $pollId, int $n): array
    {
        $r = array_fill(0, $n, 0);
        foreach (DB::all('SELECT option_index i, COUNT(*) c FROM poll_votes WHERE poll_id = ? GROUP BY option_index', [$pollId]) as $row) {
            if ((int)$row['i'] < $n) {
                $r[(int)$row['i']] = (int)$row['c'];
            }
        }
        return $r;
    }

    /** @return array{0:?array,1:?string} [results, error] */
    public static function vote(array $site, int $pollId, int $option, int $visitorId): array
    {
        $p = DB::one('SELECT * FROM polls WHERE id = ? AND site_id = ? AND is_active = 1', [$pollId, $site['id']]);
        if (!$p) {
            return [null, 'Poll not found.'];
        }
        if ($p['ends_at'] && $p['ends_at'] <= Sites::localNow($site)->format('Y-m-d H:i:s')) {
            return [null, 'Voting has closed.'];
        }
        $opts = self::options($p['options']);
        if ($option < 0 || $option >= count($opts)) {
            return [null, 'Invalid option.'];
        }
        $inserted = DB::query('INSERT IGNORE INTO poll_votes (poll_id, visitor_id, option_index) VALUES (?, ?, ?)', [$pollId, $visitorId, $option])->rowCount() > 0;
        return [['results' => self::results($pollId, count($opts)), 'already' => !$inserted], null];
    }
}
