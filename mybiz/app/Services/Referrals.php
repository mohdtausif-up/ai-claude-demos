<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Owner referral programme (G12): invite another business → when they publish their first page,
 * the referrer earns Premium days. Rewards stack, are capped per year, and self-referrals are rejected.
 */
final class Referrals
{
    public const REWARD_DAYS = 30;
    public const MAX_REWARDS_PER_YEAR = 12;
    private const COOKIE = 'bp_ref';

    public static function codeFor(array $user): string
    {
        if (!empty($user['referral_code'])) {
            return $user['referral_code'];
        }
        do {
            $code = strtoupper(substr(strtr(base64_encode(random_bytes(6)), '+/=', 'XYZ'), 0, 8));
        } while (DB::value('SELECT 1 FROM users WHERE referral_code = ?', [$code]));
        DB::update('users', ['referral_code' => $code], ['id' => $user['id']]);
        return $code;
    }

    /** Remember ?ref=CODE from the marketing site for 30 days. */
    public static function capture(): void
    {
        $code = strtoupper((string)($_GET['ref'] ?? ''));
        if (preg_match('/^[A-Z0-9]{8}$/', $code)) {
            setcookie(self::COOKIE, $code, ['expires' => time() + 30 * 86400, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        }
    }

    /** On first sign-up: link the new user to the referrer (pending until they publish). */
    public static function attach(array $newUser): void
    {
        $code = (string)($_COOKIE[self::COOKIE] ?? '');
        if ($code === '') {
            return;
        }
        $ref = DB::one('SELECT id, email FROM users WHERE referral_code = ? AND deleted_at IS NULL', [$code]);
        $sameDomain = $ref && self::domain($ref['email']) === self::domain($newUser['email']) && !self::isPublicMail($newUser['email']);
        if ($ref && (int)$ref['id'] !== (int)$newUser['id'] && !$sameDomain) {
            DB::query('INSERT IGNORE INTO referrals (referrer_id, referred_id) VALUES (?, ?)', [$ref['id'], $newUser['id']]);
            DB::update('users', ['referred_by' => $ref['id']], ['id' => $newUser['id']]);
        }
        setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/']);
    }

    /** When a referred owner publishes for the first time, reward the referrer. */
    public static function onPublish(int $userId): void
    {
        $r = DB::one("SELECT * FROM referrals WHERE referred_id = ? AND status = 'pending'", [$userId]);
        if (!$r) {
            return;
        }
        $thisYear = (int)DB::value("SELECT COUNT(*) FROM referrals WHERE referrer_id = ? AND status = 'rewarded' AND rewarded_at >= UTC_TIMESTAMP() - INTERVAL 1 YEAR", [$r['referrer_id']]);
        if ($thisYear >= self::MAX_REWARDS_PER_YEAR) {
            DB::update('referrals', ['status' => 'rejected'], ['id' => $r['id']]);
            return;
        }
        self::grant((int)$r['referrer_id'], self::REWARD_DAYS);
        DB::update('referrals', ['status' => 'rewarded', 'reward_days' => self::REWARD_DAYS, 'rewarded_at' => now_sql()], ['id' => $r['id']]);
        Notify::owner((int)$r['referrer_id'], null, 'payment', 'You earned ' . self::REWARD_DAYS . ' days of Premium 🎉',
            'A business you invited just published their BizPage. Thank you for spreading the word!', '/dashboard/referrals');
    }

    /** Extend (or start) a referral Premium period. Paid subscribers keep their plan; days bank on top. */
    public static function grant(int $userId, int $days): void
    {
        $premium = DB::one("SELECT id FROM plans WHERE `key` = 'premium'");
        if (!$premium) {
            return;
        }
        // The row Entitlements::planFor() currently resolves to (same selection rule).
        $cur = DB::one(
            "SELECT up.*, p.is_default FROM user_plans up JOIN plans p ON p.id = up.plan_id
              WHERE up.user_id = ? AND up.status = 'active' AND (up.ends_at IS NULL OR up.ends_at > (UTC_TIMESTAMP() - INTERVAL 7 DAY))
              ORDER BY up.id DESC LIMIT 1",
            [$userId]
        );
        if ($cur && !$cur['is_default']) {
            // Already on Premium or better: never replace it with a different plan — only add time.
            if ($cur['ends_at'] !== null) {
                $base = max(strtotime($cur['ends_at'] . ' UTC'), time());
                DB::update('user_plans', ['ends_at' => gmdate('Y-m-d H:i:s', $base + $days * 86400)], ['id' => $cur['id']]);
                if ($cur['subscription_id']) {
                    DB::query('UPDATE subscriptions SET current_period_end = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', $base + $days * 86400), $cur['subscription_id']]);
                }
            }
            // Indefinite paid/manual plans: nothing to extend; the reward is recorded on the referral row.
        } else {
            DB::insert('user_plans', ['user_id' => $userId, 'plan_id' => $premium['id'], 'starts_at' => now_sql(),
                'ends_at' => gmdate('Y-m-d H:i:s', time() + $days * 86400), 'source' => 'referral']);
        }
        Entitlements::flush();
        PageCache::forgetUser($userId);
    }

    public static function domain(string $email): string
    {
        return strtolower(substr(strrchr($email, '@') ?: '', 1));
    }

    public static function isPublicMail(string $email): bool
    {
        return in_array(self::domain($email), ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'icloud.com', 'live.com', 'proton.me', 'rediffmail.com'], true);
    }
}
