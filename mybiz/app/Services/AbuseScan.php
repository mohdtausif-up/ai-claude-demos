<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Abuse detection (A14): heuristic risk score for scam / spam / impersonation pages. */
final class AbuseScan
{
    public const THRESHOLD = 60;
    private const DEFAULT_WORDS = ['guaranteed returns', 'double your money', 'crypto giveaway', 'send otp', 'share your otp', 'kyc update', 'lottery winner',
        'claim your prize', 'work from home earn', 'investment scheme', 'verify your account', 'bank account blocked', 'casino', 'escort'];
    private const SHORTENERS = ['bit.ly', 'tinyurl.com', 'goo.gl', 'is.gd', 't.ly', 'cutt.ly', 'rb.gy', 'shorturl.at'];
    private const PHISH_PATH = '/(login|signin|verify|wallet|account-update|secure-update|kyc|otp)/i';

    /**
     * Pure scoring (unit tested).
     * @param array{text:string,links:string[],brand_hits:int,sites_by_owner_24h:int,account_age_hours:float,reviews_24h:int} $f
     * @return array{score:int,signals:string[]}
     */
    public static function score(array $f, array $extraWords = []): array
    {
        $score = 0;
        $signals = [];
        $text = mb_strtolower($f['text']);
        foreach (array_merge(self::DEFAULT_WORDS, $extraWords) as $w) {
            if ($w !== '' && str_contains($text, mb_strtolower($w))) {
                $score += 25;
                $signals[] = "Suspicious phrase: “{$w}”";
            }
        }
        foreach ($f['links'] as $l) {
            $host = strtolower((string)parse_url($l, PHP_URL_HOST));
            if (in_array(preg_replace('/^www\./', '', $host), self::SHORTENERS, true)) {
                $score += 10;
                $signals[] = "Link shortener: $host";
            }
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                $score += 20;
                $signals[] = "Link to a raw IP address: $host";
            }
            if (preg_match(self::PHISH_PATH, (string)parse_url($l, PHP_URL_PATH))) {
                $score += 15;
                $signals[] = 'Login/verification-style link: ' . mb_substr($l, 0, 80);
            }
        }
        if ($f['brand_hits'] > 0) {
            $score += 30;
            $signals[] = 'Uses a protected brand name';
        }
        if ($f['sites_by_owner_24h'] >= 3) {
            $score += 15;
            $signals[] = "{$f['sites_by_owner_24h']} sites created by the same owner in 24 h";
        }
        if ($f['account_age_hours'] < 24 && count($f['links']) >= 5) {
            $score += 10;
            $signals[] = 'Brand-new account with many outbound links';
        }
        if ($f['reviews_24h'] >= 20) {
            $score += 20;
            $signals[] = "Review burst: {$f['reviews_24h']} reviews in 24 h";
        }
        return ['score' => min(100, $score), 'signals' => array_values(array_unique($signals))];
    }

    public static function facts(array $site): array
    {
        $texts = [$site['name'], $site['tagline'], (string)$site['description']];
        foreach (['catalog_items' => 'title, description', 'offers' => 'title, description', 'announcements' => 'message', 'posts' => 'title, body', 'faqs' => 'question, answer'] as $t => $cols) {
            foreach (DB::all("SELECT CONCAT_WS(' ', $cols) x FROM `$t` WHERE site_id = ? LIMIT 200", [$site['id']]) as $r) {
                $texts[] = $r['x'];
            }
        }
        $links = array_column(DB::all('SELECT url FROM links WHERE site_id = ?', [$site['id']]), 'url');
        foreach ((array)jdecode($site['social']) as $u) {
            $links[] = (string)$u;
        }
        $settings = Sites::featureConfig($site, 'payments');
        if (!empty($settings['stripe_link'])) {
            $links[] = $settings['stripe_link'];
        }
        $owner = DB::one('SELECT created_at FROM users WHERE id = ?', [$site['user_id']]);
        $brands = (array)jdecode(DB::value("SELECT value FROM settings WHERE `key` = 'protected_brands'"), []);
        $name = mb_strtolower($site['name'] . ' ' . $site['slug']);
        $brandHits = count(array_filter($brands, fn($b) => $b !== '' && str_contains($name, mb_strtolower($b))));
        return [
            'text' => implode(' ', $texts), 'links' => array_values(array_filter($links)), 'brand_hits' => $brandHits,
            'sites_by_owner_24h' => (int)DB::value('SELECT COUNT(*) FROM sites WHERE user_id = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY', [$site['user_id']]),
            'account_age_hours' => $owner ? (time() - strtotime($owner['created_at'] . ' UTC')) / 3600 : 9999,
            'reviews_24h' => (int)DB::value('SELECT COUNT(*) FROM reviews WHERE site_id = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY', [$site['id']]),
        ];
    }

    /** Cron: rescan recently changed sites; raise a moderation report above the threshold. */
    public static function run(): array
    {
        $words = (array)jdecode(DB::value("SELECT value FROM settings WHERE `key` = 'banned_words'"), []);
        $log = [];
        foreach (DB::all("SELECT * FROM sites WHERE deleted_at IS NULL AND status <> 'suspended' AND (updated_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY OR created_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY)") as $site) {
            $r = self::score(self::facts($site), $words);
            DB::update('sites', ['abuse_score' => $r['score']], ['id' => $site['id']]);
            if ($r['score'] >= self::THRESHOLD && !DB::value("SELECT 1 FROM reports WHERE site_id = ? AND reason = 'abuse_detected' AND status = 'open'", [$site['id']])) {
                DB::insert('reports', ['site_id' => $site['id'], 'target_type' => 'site', 'reason' => 'abuse_detected', 'reporter' => 'system',
                    'details' => "Risk score {$r['score']}/100:\n- " . implode("\n- ", $r['signals'])]);
                $log[] = "flagged {$site['slug']} ({$r['score']})";
            }
        }
        return $log;
    }
}
