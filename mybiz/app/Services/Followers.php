<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Follow a business (V04) + newsletter (G09). One list per site, double opt-in, one-click unsubscribe,
 * monthly email quota from the plan (`followers.emails_per_month`).
 */
final class Followers
{
    /** @return array{0:bool,1:string} */
    public static function subscribe(array $site, string $email, string $name, string $source = 'page'): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [false, 'Please enter a valid email.'];
        }
        $existing = DB::one('SELECT * FROM subscribers WHERE site_id = ? AND email = ?', [$site['id'], $email]);
        if ($existing && $existing['status'] === 'confirmed') {
            return [true, "You're already following {$site['name']}."];
        }
        $token = bin2hex(random_bytes(24));
        if ($existing) {
            DB::update('subscribers', ['status' => 'pending', 'token' => $token, 'name' => mb_substr($name, 0, 100)], ['id' => $existing['id']]);
        } else {
            DB::insert('subscribers', ['site_id' => $site['id'], 'email' => $email, 'name' => mb_substr($name, 0, 100), 'token' => $token, 'source' => $source]);
        }
        Mailer::send($email, "Confirm: follow {$site['name']}",
            "Hi" . ($name ? " $name" : '') . ",\n\nPlease confirm you want news, offers and events from {$site['name']}:\n" . app_url('/follow/confirm/' . $token)
            . "\n\nIf you didn't ask for this, just ignore this email.");
        return [true, 'Almost done — check your inbox to confirm.'];
    }

    public static function confirm(string $token): ?array
    {
        $s = DB::one('SELECT * FROM subscribers WHERE token = ?', [$token]);
        if (!$s) {
            return null;
        }
        if ($s['status'] !== 'confirmed') {
            DB::update('subscribers', ['status' => 'confirmed', 'confirmed_at' => now_sql(), 'last_alert_at' => now_sql()], ['id' => $s['id']]);
            $site = DB::one('SELECT * FROM sites WHERE id = ?', [$s['site_id']]);
            Notify::owner((int)$site['user_id'], (int)$site['id'], 'follower', "New follower for {$site['name']}", $s['email'] . ' is now following your page.', '/dashboard/sites/' . $site['id'] . '?tab=follow', false);
        }
        return DB::one('SELECT s.*, x.name AS site_name, x.slug FROM subscribers s JOIN sites x ON x.id = s.site_id WHERE s.id = ?', [$s['id']]);
    }

    public static function unsubscribe(string $token): ?array
    {
        $s = DB::one('SELECT s.*, x.name AS site_name, x.slug FROM subscribers s JOIN sites x ON x.id = s.site_id WHERE s.token = ?', [$token]);
        if ($s) {
            DB::update('subscribers', ['status' => 'unsubscribed'], ['id' => $s['id']]);
        }
        return $s;
    }

    public static function sentThisMonth(int $siteId): int
    {
        return (int)DB::value("SELECT COALESCE(SUM(recipients), 0) FROM campaigns WHERE site_id = ? AND status = 'sent' AND sent_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')", [$siteId]);
    }

    public static function quota(array $site): int
    {
        return (int)Entitlements::limit($site, 'followers', 'emails_per_month', 0);
    }

    /** Send a campaign (or an automatic alert digest) to confirmed subscribers, within quota. */
    public static function send(array $site, string $subject, string $body, string $link = '', string $audience = 'news', bool $auto = false): array
    {
        $col = $audience === 'alerts' ? 'wants_alerts' : 'wants_news';
        $subs = DB::all("SELECT * FROM subscribers WHERE site_id = ? AND status = 'confirmed' AND $col = 1", [$site['id']]);
        $quota = self::quota($site);
        $left = $quota === -1 ? PHP_INT_MAX : max(0, $quota - self::sentThisMonth((int)$site['id']));
        if (!$subs) {
            return [0, 'You have no confirmed followers yet.'];
        }
        if ($left < count($subs)) {
            return [0, "This would send " . count($subs) . " emails but only $left remain in this month's quota."];
        }
        $id = DB::insert('campaigns', ['site_id' => $site['id'], 'subject' => mb_substr(($auto ? '[auto] ' : '') . $subject, 0, 150), 'body' => $body, 'link_url' => $link]);
        $url = Sites::publicUrl($site);
        foreach ($subs as $s) {
            Mailer::send($s['email'], $subject, $body . ($link ? "\n\n$link" : '') . "\n\n— {$site['name']}\n$url\n\n"
                . "Unsubscribe: " . app_url('/follow/unsubscribe/' . $s['token']));
        }
        DB::update('campaigns', ['status' => 'sent', 'recipients' => count($subs), 'sent_at' => now_sql()], ['id' => $id]);
        return [count($subs), null];
    }

    /** V04: daily digest of offers/events created since the last alert (cron). */
    public static function runAlerts(): array
    {
        $log = [];
        foreach (DB::all("SELECT DISTINCT s.* FROM sites s JOIN subscribers f ON f.site_id = s.id AND f.status = 'confirmed' AND f.wants_alerts = 1
                           WHERE s.status = 'published' AND s.deleted_at IS NULL") as $site) {
            if (!Entitlements::can($site, 'followers')) {
                continue;
            }
            // Everything created since the last automatic digest (or the last 24 h for the first one).
            $since = DB::value("SELECT MAX(sent_at) FROM campaigns WHERE site_id = ? AND subject LIKE '[auto]%'", [$site['id']])
                ?? gmdate('Y-m-d H:i:s', time() - 86400);
            $offers = DB::all('SELECT title, ends_at FROM offers WHERE site_id = ? AND is_active = 1 AND created_at > ? AND (ends_at IS NULL OR ends_at > ?)', [$site['id'], $since, Sites::localNow($site)->format('Y-m-d H:i:s')]);
            $events = DB::all('SELECT title, starts_at, venue FROM events WHERE site_id = ? AND is_active = 1 AND created_at > ? AND starts_at > ?', [$site['id'], $since, Sites::localNow($site)->format('Y-m-d H:i:s')]);
            if (!$offers && !$events) {
                continue;
            }
            $lines = [];
            foreach ($offers as $o) {
                $lines[] = '🏷  ' . $o['title'] . ($o['ends_at'] ? ' (until ' . substr($o['ends_at'], 0, 10) . ')' : '');
            }
            foreach ($events as $e) {
                $lines[] = '📅 ' . $e['title'] . ' — ' . (new \DateTimeImmutable($e['starts_at']))->format('D j M, g:i A') . ($e['venue'] ? ', ' . $e['venue'] : '');
            }
            [$n, $err] = self::send($site, "New at {$site['name']}", "Here's what's new:\n\n" . implode("\n", $lines), Sites::publicUrl($site), 'alerts', true);
            $log[] = "{$site['slug']}: " . ($err ?? "$n alert emails");
        }
        return $log;
    }
}
