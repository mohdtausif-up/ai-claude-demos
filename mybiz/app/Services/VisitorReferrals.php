<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use RuntimeException;

/**
 * G11 — Visitor → visitor referral programme ("share & get an offer").
 *
 * A visitor gets one share code per site. A friend enters it on the site's /refer page and receives the
 * owner's reward text (shown on screen; the business honours it in person or on its own terms). BizPage only
 * records the redemption and enforces: one redemption per visitor per site, a per-code limit, a per-site cap,
 * no self-referral, and (by default) a verified sign-in on the redeeming side as an anti-abuse measure.
 *
 * This is separate from Referrals.php, which is the owner-to-owner Premium programme (G12).
 */
final class VisitorReferrals
{
    /** No 0/O/1/I/L so codes read well when spoken or printed. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function program(int $siteId): array
    {
        $row = DB::one('SELECT * FROM referral_programs WHERE site_id = ?', [$siteId]);
        return [
            'enabled' => (bool)($row['enabled'] ?? false),
            'reward_text' => (string)($row['reward_text'] ?? ''),
            'per_code_limit' => (int)($row['per_code_limit'] ?? 5),
            'site_cap' => (int)($row['site_cap'] ?? 100),
            'require_sign_in' => (bool)($row['require_sign_in'] ?? true),
        ];
    }

    /** Owner action: validates and stores the programme settings. Throws RuntimeException with an owner-facing message. */
    public static function saveProgram(array $site, array $user, array $in): void
    {
        if (!Entitlements::can($site, 'visitor_referrals')) {
            throw new RuntimeException('Visitor referrals are available on the Business plan.');
        }
        $enabled = !empty($in['enabled']);
        $reward = str_in($in, 'reward_text', 160);
        if ($enabled && $reward === '') {
            throw new RuntimeException('Describe the reward your friends get (for example "10% off your first order").');
        }
        $perCode = (int)($in['per_code_limit'] ?? 5);
        $cap = (int)($in['site_cap'] ?? 100);
        if ($perCode < 1 || $perCode > 1000 || $cap < 1 || $cap > 100000) {
            throw new RuntimeException('Limits must be between 1 and 1000 per code, and 1 and 100000 in total.');
        }
        DB::query(
            'INSERT INTO referral_programs (site_id, enabled, reward_text, per_code_limit, site_cap, require_sign_in)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), reward_text = VALUES(reward_text),
               per_code_limit = VALUES(per_code_limit), site_cap = VALUES(site_cap), require_sign_in = VALUES(require_sign_in)',
            [$site['id'], $enabled ? 1 : 0, $reward, $perCode, $cap, !empty($in['require_sign_in']) ? 1 : 0]
        );
        Audit::log('owner', (int)$user['id'], 'referrals.settings', 'site', (int)$site['id'], ['enabled' => $enabled]);
    }

    /** The visitor's share code for this site; created on first request. */
    public static function codeFor(array $site, array $visitor): string
    {
        $existing = DB::value('SELECT code FROM referral_codes WHERE site_id = ? AND visitor_id = ?', [$site['id'], $visitor['id']]);
        if ($existing) {
            return (string)$existing;
        }
        for ($i = 0; $i < 5; $i++) {
            $code = self::randomCode();
            try {
                DB::insert('referral_codes', ['site_id' => $site['id'], 'visitor_id' => $visitor['id'], 'code' => $code]);
                return $code;
            } catch (\PDOException $e) {
                // Lost a race for the same visitor (their code exists now) or hit a rare code collision: retry.
                $again = DB::value('SELECT code FROM referral_codes WHERE site_id = ? AND visitor_id = ?', [$site['id'], $visitor['id']]);
                if ($again) {
                    return (string)$again;
                }
            }
        }
        throw new RuntimeException('Could not create a code. Please try again.');
    }

    public static function randomCode(): string
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < 8; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }
        return $out;
    }

    /**
     * Pure rule check for a redemption. Returns null when allowed, otherwise an error code.
     * Codes: disabled | signin | own | used | code_limit | site_cap
     */
    public static function decideRedeem(array $program, int $siteRedemptions, int $codeRedemptions, bool $ownCode, bool $alreadyRedeemed, bool $signedIn): ?string
    {
        if (!$program['enabled']) {
            return 'disabled';
        }
        if ($program['require_sign_in'] && !$signedIn) {
            return 'signin';
        }
        if ($ownCode) {
            return 'own';
        }
        if ($alreadyRedeemed) {
            return 'used';
        }
        if ($codeRedemptions >= $program['per_code_limit']) {
            return 'code_limit';
        }
        if ($siteRedemptions >= $program['site_cap']) {
            return 'site_cap';
        }
        return null;
    }

    public static function messageFor(string $code): string
    {
        return [
            'disabled' => 'This offer is not available right now.',
            'signin' => 'Sign in with Google to use a referral code.',
            'own' => 'You cannot use your own code.',
            'used' => 'You have already used a referral code here.',
            'code_limit' => 'This code has already been used the maximum number of times.',
            'site_cap' => 'This referral offer has ended.',
        ][$code] ?? 'This code cannot be used.';
    }

    /**
     * Redeems $code for the visitor. Returns the reward text. Throws RuntimeException with a visitor-facing message.
     * The programme row is locked for the duration so the site cap cannot be overrun by concurrent requests.
     */
    public static function redeem(array $site, string $code, array $visitor, string $ipHash): string
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        if (strlen($code) !== 8) {
            throw new RuntimeException('Enter the 8-character code.');
        }
        $key = hash('sha256', 'visitor:' . $visitor['id']);
        $signedIn = Visitor::isVerified($visitor);

        return DB::transaction(function () use ($site, $code, $visitor, $ipHash, $key, $signedIn): string {
            $program = self::program((int)$site['id']);
            DB::one('SELECT site_id FROM referral_programs WHERE site_id = ? FOR UPDATE', [$site['id']]);
            $ref = DB::one('SELECT * FROM referral_codes WHERE site_id = ? AND code = ?', [$site['id'], $code]);
            if (!$ref) {
                throw new RuntimeException('That code was not found for this business.');
            }
            $siteRedemptions = (int)DB::value('SELECT COUNT(*) FROM referral_redemptions WHERE site_id = ?', [$site['id']]);
            $codeRedemptions = (int)DB::value('SELECT COUNT(*) FROM referral_redemptions WHERE code_id = ?', [$ref['id']]);
            $err = self::decideRedeem($program, $siteRedemptions, $codeRedemptions,
                (int)$ref['visitor_id'] === (int)$visitor['id'],
                (bool)DB::value('SELECT 1 FROM referral_redemptions WHERE site_id = ? AND redeemer_key = ?', [$site['id'], $key]),
                $signedIn);
            if ($err !== null) {
                throw new RuntimeException(self::messageFor($err));
            }
            DB::insert('referral_redemptions', ['site_id' => $site['id'], 'code_id' => $ref['id'], 'redeemer_key' => $key, 'ip_hash' => $ipHash]);
            return $program['reward_text'];
        });
    }

    /** Owner summary: totals and the most-used codes. */
    public static function summary(int $siteId): array
    {
        $program = self::program($siteId);
        $redeemed = (int)DB::value('SELECT COUNT(*) FROM referral_redemptions WHERE site_id = ?', [$siteId]);
        return [
            'program' => $program,
            'codes' => (int)DB::value('SELECT COUNT(*) FROM referral_codes WHERE site_id = ?', [$siteId]),
            'redeemed' => $redeemed,
            'remaining' => max(0, $program['site_cap'] - $redeemed),
            'top' => DB::all(
                'SELECT rc.code, COUNT(rr.id) AS uses FROM referral_codes rc
                   LEFT JOIN referral_redemptions rr ON rr.code_id = rc.id
                  WHERE rc.site_id = ? GROUP BY rc.id, rc.code ORDER BY uses DESC, rc.id LIMIT 10',
                [$siteId]
            ),
        ];
    }
}
