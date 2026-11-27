<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Digital stamp card (C28). Staff show customers today's 4-digit PIN (rotates daily, or on demand);
 * the customer enters it on the page to collect a stamp. One stamp per card per 4 hours.
 */
final class Loyalty
{
    public const COOLDOWN_SECONDS = 4 * 3600;

    public static function settings(array $site): array
    {
        $cfg = Sites::featureConfig($site, 'loyalty');
        return [
            'stamps' => max(2, min(20, (int)($cfg['stamps'] ?? 8))),
            'reward' => (string)(($cfg['reward'] ?? '') ?: 'A free coffee'),
            'rules' => (string)($cfg['rules'] ?? ''),
            'seed' => (string)($cfg['seed'] ?? ''),
        ];
    }

    /** Pure: PIN for a site/day/seed. */
    public static function pinFor(int $siteId, string $day, string $seed): string
    {
        return str_pad((string)(hexdec(substr(sign("loyalty|$siteId|$day|$seed"), 0, 8)) % 10000), 4, '0', STR_PAD_LEFT);
    }

    public static function todayPin(array $site): string
    {
        return self::pinFor((int)$site['id'], Sites::localNow($site)->format('Y-m-d'), self::settings($site)['seed']);
    }

    public static function card(array $site, int $visitorId): array
    {
        $c = DB::one('SELECT * FROM loyalty_cards WHERE site_id = ? AND visitor_id = ?', [$site['id'], $visitorId]);
        return $c ?: ['stamps' => 0, 'rewards_earned' => 0, 'last_stamp_at' => null];
    }

    /** @return array{0:?array,1:?string} [card state, error] */
    public static function stamp(array $site, int $visitorId, string $pin): array
    {
        if (!hash_equals(self::todayPin($site), preg_replace('/\D/', '', $pin))) {
            return [null, "That code isn't right. Ask the staff for today's code."];
        }
        $s = self::settings($site);
        $card = DB::one('SELECT * FROM loyalty_cards WHERE site_id = ? AND visitor_id = ?', [$site['id'], $visitorId]);
        if ($card && $card['last_stamp_at'] && strtotime($card['last_stamp_at'] . ' UTC') > time() - self::COOLDOWN_SECONDS) {
            return [null, 'You already collected a stamp today — see you next visit!'];
        }
        $stamps = (int)($card['stamps'] ?? 0) + 1;
        $reward = $stamps >= $s['stamps'];
        $data = ['stamps' => $reward ? 0 : $stamps, 'last_stamp_at' => now_sql(), 'rewards_earned' => (int)($card['rewards_earned'] ?? 0) + ($reward ? 1 : 0)];
        if ($card) {
            DB::update('loyalty_cards', $data, ['id' => $card['id']]);
        } else {
            DB::insert('loyalty_cards', $data + ['site_id' => $site['id'], 'visitor_id' => $visitorId]);
        }
        return [['stamps' => $data['stamps'], 'needed' => $s['stamps'], 'reward_unlocked' => $reward, 'reward' => $s['reward']], null];
    }
}
