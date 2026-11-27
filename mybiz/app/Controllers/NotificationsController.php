<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Services\Auth;

final class NotificationsController
{
    public function index(): void
    {
        $user = Auth::requireOwner();
        $rows = DB::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$user['id']]);
        render('dashboard/notifications', ['title' => 'Notifications', 'user' => $user, 'rows' => $rows], 'layouts/dashboard');
    }

    public function read(): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            DB::query('UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ?', [$id, $user['id']]);
            $link = (string)DB::value('SELECT link FROM notifications WHERE id = ? AND user_id = ?', [$id, $user['id']]);
            redirect(str_starts_with($link, '/') && !str_starts_with($link, '//') ? $link : '/dashboard/notifications');
        }
        DB::query('UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE user_id = ? AND read_at IS NULL', [$user['id']]);
        redirect('/dashboard/notifications');
    }
}
