<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Notification centre (M09): in-app + email, per the §17.6 notification matrix. */
final class Notify
{
    /** Types that are also emailed. Everything is shown in-app. */
    private const EMAIL = ['review', 'fanwall', 'lead', 'expiring', 'payment_failed', 'payment', 'moderation', 'limit', 'trial'];

    public static function owner(int $userId, ?int $siteId, string $type, string $title, string $body = '', string $link = '', bool $email = true): void
    {
        DB::insert('notifications', [
            'user_id' => $userId, 'site_id' => $siteId, 'type' => $type,
            'title' => mb_substr($title, 0, 190), 'body' => mb_substr($body, 0, 500), 'link' => mb_substr($link, 0, 255),
        ]);
        if ($email && in_array($type, self::EMAIL, true)) {
            $u = DB::one('SELECT email, name FROM users WHERE id = ? AND deleted_at IS NULL', [$userId]);
            if ($u) {
                $text = "Hi " . ($u['name'] ?: 'there') . ",\n\n$body\n" . ($link ? "\n" . app_url($link) . "\n" : '')
                    . "\n— BizPage\n\nYou receive this because you own a BizPage site.";
                Mailer::send($u['email'], $title, $text);
            }
        }
    }

    public static function siteOwner(array $site, string $type, string $title, string $body = '', string $tab = ''): void
    {
        self::owner((int)$site['user_id'], (int)$site['id'], $type, $title, $body, '/dashboard/sites/' . $site['id'] . ($tab ? '?tab=' . $tab : ''));
    }

    public static function unreadCount(int $userId): int
    {
        return (int)DB::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$userId]);
    }
}
