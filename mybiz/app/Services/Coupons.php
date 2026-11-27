<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Promo codes & trial codes (A07), e.g. LAUNCH30. */
final class Coupons
{
    /** Pure: discount amount for a coupon on a list price. Trial coupons give no money discount. */
    public static function discount(array $coupon, float $amount): float
    {
        $v = (float)$coupon['value'];
        $d = match ($coupon['type']) {
            'percent' => $amount * max(0, min(100, $v)) / 100,
            'fixed' => min($amount, max(0, $v)),
            default => 0.0,
        };
        return round($d, 2);
    }

    /** Pure validity check. @return ?string error */
    public static function check(?array $coupon, int $planId, bool $alreadyRedeemed, \DateTimeImmutable $now): ?string
    {
        if (!$coupon || !$coupon['is_active']) {
            return 'This code is not valid.';
        }
        if ($coupon['expires_at'] && new \DateTimeImmutable($coupon['expires_at'], new \DateTimeZone('UTC')) <= $now) {
            return 'This code has expired.';
        }
        if ($coupon['max_redemptions'] !== null && (int)$coupon['redemptions'] >= (int)$coupon['max_redemptions']) {
            return 'This code has been fully used.';
        }
        if ($coupon['plan_id'] !== null && (int)$coupon['plan_id'] !== $planId) {
            return 'This code is not valid for that plan.';
        }
        if ($alreadyRedeemed) {
            return 'You have already used this code.';
        }
        return null;
    }

    /** @return array{0:?array,1:?string} */
    public static function find(string $code, int $userId, int $planId): array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return [null, null];
        }
        $c = DB::one('SELECT * FROM coupons WHERE code = ?', [$code]);
        $used = $c && DB::value('SELECT 1 FROM coupon_redemptions WHERE coupon_id = ? AND user_id = ?', [$c['id'], $userId]);
        $err = self::check($c, $planId, (bool)$used, now());
        return $err ? [null, $err] : [$c, null];
    }

    public static function redeem(int $couponId, int $userId): void
    {
        DB::query('INSERT IGNORE INTO coupon_redemptions (coupon_id, user_id) VALUES (?, ?)', [$couponId, $userId]);
        DB::query('UPDATE coupons SET redemptions = redemptions + 1 WHERE id = ?', [$couponId]);
    }
}
