<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** GDPR-style data export of an owner account (NFR Privacy; admin tooling A15). */
final class DataExport
{
    public static function forUser(int $userId): string
    {
        $user = DB::one('SELECT id, email, name, avatar_url, status, created_at, last_login_at, deleted_at, referral_code FROM users WHERE id = ?', [$userId]);
        $sites = [];
        foreach (DB::all('SELECT * FROM sites WHERE user_id = ?', [$userId]) as $s) {
            $content = [];
            foreach (SiteSnapshot::TABLES as $t) {
                $content[$t] = DB::all("SELECT * FROM `$t` WHERE site_id = ?", [$s['id']]);
            }
            foreach (['reviews', 'leads', 'reservations', 'fanwall_posts'] as $t) {
                $content[$t] = DB::all("SELECT * FROM `$t` WHERE site_id = ?", [$s['id']]);
            }
            foreach ($content['leads'] as &$l) {
                unset($l['ip_hash']);
            }
            foreach ($content['reservations'] as &$r) {
                unset($r['ip_hash']);
            }
            unset($l, $r);
            $content['analytics_daily'] = DB::all("SELECT DATE(created_at) day, type, COUNT(*) n FROM analytics_events WHERE site_id = ? GROUP BY day, type ORDER BY day", [$s['id']]);
            $sites[] = ['site' => $s, 'content' => $content];
        }
        return jencode([
            'exported_at' => gmdate('c'),
            'format' => 'bizpage-export/1',
            'user' => $user,
            'identities' => DB::all('SELECT provider, created_at FROM auth_identities WHERE user_id = ?', [$userId]),
            'plans' => DB::all('SELECT up.*, p.`key` plan FROM user_plans up JOIN plans p ON p.id = up.plan_id WHERE up.user_id = ?', [$userId]),
            'subscriptions' => DB::all('SELECT * FROM subscriptions WHERE user_id = ?', [$userId]),
            'invoices' => DB::all('SELECT * FROM invoices WHERE user_id = ?', [$userId]),
            'media' => array_map(fn($m) => $m + ['url' => app_url(media_url($m['path']))], DB::all('SELECT id, kind, path, filename, mime, size, created_at FROM media WHERE user_id = ?', [$userId])),
            'notifications' => DB::all('SELECT type, title, body, created_at, read_at FROM notifications WHERE user_id = ?', [$userId]),
            'sites' => $sites,
        ]);
    }
}
