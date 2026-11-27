<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\Notify;

/** Announcements to owners (A10): in-app notification + optional email, filtered by plan or category. */
final class BroadcastsController extends Base
{
    protected string $area = 'broadcasts';

    public function index(): void
    {
        $this->admin();
        $this->view('broadcasts', [
            'title' => 'Broadcasts',
            'rows' => DB::all('SELECT b.*, a.email AS sender FROM broadcasts b JOIN admins a ON a.id = b.sent_by_admin_id ORDER BY b.id DESC LIMIT 50'),
            'plans' => DB::all('SELECT `key`, name FROM plans ORDER BY sort'),
            'categories' => DB::all('SELECT `key`, name FROM categories ORDER BY sort'),
        ]);
    }

    /** Pure-ish: resolve audience to user ids. */
    public static function audience(string $plan, string $category): array
    {
        $sql = "SELECT DISTINCT u.id FROM users u";
        $where = ["u.deleted_at IS NULL", "u.status = 'active'"];
        $p = [];
        if ($category !== '') {
            $sql .= ' JOIN sites s ON s.user_id = u.id AND s.deleted_at IS NULL JOIN categories c ON c.id = s.category_id';
            $where[] = 'c.`key` = ?';
            $p[] = $category;
        }
        $ids = array_map('intval', array_column(DB::all($sql . ' WHERE ' . implode(' AND ', $where), $p), 'id'));
        if ($plan !== '') {
            $ids = array_values(array_filter($ids, fn($id) => \App\Services\Entitlements::planFor($id)['key'] === $plan));
        }
        return $ids;
    }

    public function send(): void
    {
        $admin = $this->admin(true);
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 190);
        $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 2000);
        $link = trim((string)($_POST['link'] ?? ''));
        if ($title === '' || $body === '') {
            abort(422, 'Title and message are required.');
        }
        if ($link !== '' && !str_starts_with($link, '/')) {
            abort(422, 'Links must be internal paths, e.g. /dashboard/billing');
        }
        $plan = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['plan'] ?? ''));
        $category = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['category'] ?? ''));
        $email = !empty($_POST['email']);
        $ids = self::audience($plan, $category);
        if (!empty($_POST['dry_run'])) {
            $this->done('Dry run: this broadcast would reach ' . count($ids) . ' owner(s).', '/admin/broadcasts');
        }
        foreach ($ids as $uid) {
            Notify::owner($uid, null, $email ? 'broadcast_email' : 'broadcast', $title, $body, $link, false);
            if ($email && ($u = DB::one('SELECT email, name FROM users WHERE id = ?', [$uid]))) {
                \App\Services\Mailer::send($u['email'], $title, "Hi " . ($u['name'] ?: 'there') . ",\n\n$body\n" . ($link ? "\n" . app_url($link) . "\n" : '') . "\n— The BizPage team");
            }
        }
        $id = DB::insert('broadcasts', ['title' => $title, 'body' => $body, 'link' => $link, 'audience' => jencode(['plan' => $plan, 'category' => $category]),
            'send_email' => $email ? 1 : 0, 'recipients' => count($ids), 'sent_by_admin_id' => $admin['id']]);
        Audit::admin($admin, 'broadcast.send', 'broadcast', $id, ['recipients' => count($ids), 'plan' => $plan, 'category' => $category, 'email' => $email]);
        $this->done('Broadcast sent to ' . count($ids) . ' owner(s).', '/admin/broadcasts');
    }
}
