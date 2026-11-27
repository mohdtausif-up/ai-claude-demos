<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Staff accounts (M08): owners invite editors, moderators and viewers by email. Seats are plan-limited. */
final class Members
{
    public const ROLES = [
        'editor' => 'Editor — edit content & design, publish',
        'moderator' => 'Moderator — reviews, fan posts, enquiries & bookings',
        'viewer' => 'Viewer — read-only, analytics',
    ];

    /** @return array{0:?array,1:?string} */
    public static function invite(array $site, array $owner, string $email, string $role): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [null, 'Enter a valid email.'];
        }
        if (!isset(self::ROLES[$role])) {
            return [null, 'Choose a role.'];
        }
        if ($email === strtolower($owner['email'])) {
            return [null, 'You already own this site.'];
        }
        $seats = Entitlements::limit($site, 'staff', 'seats', 0);
        $used = (int)DB::value("SELECT COUNT(*) FROM site_members WHERE site_id = ? AND status IN ('invited','active')", [$site['id']]);
        $existing = DB::one('SELECT * FROM site_members WHERE site_id = ? AND email = ?', [$site['id'], $email]);
        if ((!$existing || $existing['status'] === 'revoked') && !Entitlements::withinLimit($used, $seats)) {
            return [null, "Your plan includes $seats team seat(s). Contact us to invite more people."];
        }
        $token = bin2hex(random_bytes(24));
        if ($existing) {
            DB::update('site_members', ['role' => $role, 'status' => $existing['status'] === 'active' ? 'active' : 'invited', 'token' => $token, 'invited_by' => $owner['id']], ['id' => $existing['id']]);
        } else {
            DB::insert('site_members', ['site_id' => $site['id'], 'email' => $email, 'role' => $role, 'token' => $token, 'invited_by' => $owner['id']]);
        }
        $m = DB::one('SELECT * FROM site_members WHERE site_id = ? AND email = ?', [$site['id'], $email]);
        if ($m['status'] === 'invited') {
            Mailer::send($email, "You're invited to help manage {$site['name']} on BizPage",
                ($owner['name'] ?: $owner['email']) . " invited you to join {$site['name']} as " . strtolower(strtok(self::ROLES[$role], ' ')) . ".\n\n"
                . "Accept the invitation (sign in with this email address): " . app_url('/invite/' . $token) . "\n");
        }
        Audit::log('owner', (int)$owner['id'], 'member.invite', 'site', (int)$site['id'], ['email' => $email, 'role' => $role]);
        return [$m, null];
    }

    /** @return array{0:?array,1:?string} [site, error] */
    public static function accept(string $token, array $user): array
    {
        $m = DB::one("SELECT * FROM site_members WHERE token = ? AND status IN ('invited','active')", [$token]);
        if (!$m) {
            return [null, 'This invitation is no longer valid.'];
        }
        if (strtolower($user['email']) !== $m['email']) {
            return [null, "This invitation was sent to {$m['email']}. Sign in with that address to accept it."];
        }
        DB::update('site_members', ['user_id' => $user['id'], 'status' => 'active', 'accepted_at' => now_sql(), 'token' => bin2hex(random_bytes(24))], ['id' => $m['id']]);
        $site = DB::one('SELECT * FROM sites WHERE id = ?', [$m['site_id']]);
        Notify::owner((int)$site['user_id'], (int)$site['id'], 'team', "{$user['email']} joined {$site['name']}", 'Your team member accepted the invitation.', '/dashboard/sites/' . $site['id'] . '?tab=staff', false);
        return [$site, null];
    }

    public static function revoke(array $site, int $memberId): void
    {
        DB::query("UPDATE site_members SET status = 'revoked', token = ? WHERE id = ? AND site_id = ?", [bin2hex(random_bytes(24)), $memberId, $site['id']]);
    }
}
