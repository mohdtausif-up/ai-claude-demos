<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\Notify;

/** Support desk & help-centre CMS (A13). */
final class SupportController extends Base
{
    protected string $area = 'support';

    public function index(): void
    {
        $this->admin();
        $status = in_array($_GET['status'] ?? 'open', ['open', 'waiting', 'solved'], true) ? ($_GET['status'] ?? 'open') : 'open';
        $this->view('support', ['title' => 'Support', 'status' => $status,
            'tickets' => DB::all("SELECT t.*, u.email, (SELECT COUNT(*) FROM ticket_messages m WHERE m.ticket_id = t.id) msgs FROM tickets t JOIN users u ON u.id = t.user_id
                                   WHERE t.status = ? ORDER BY t.priority = 'high' DESC, t.updated_at ASC LIMIT 200", [$status]),
            'counts' => array_column(DB::all('SELECT status, COUNT(*) n FROM tickets GROUP BY status'), 'n', 'status')]);
    }

    public function show(string $id): void
    {
        $this->admin();
        $t = DB::one('SELECT t.*, u.email, u.name FROM tickets t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [(int)$id]) ?? not_found();
        $this->view('ticket', ['title' => 'Ticket #' . $t['id'], 't' => $t,
            'messages' => DB::all("SELECT m.*, a.email AS admin_email FROM ticket_messages m LEFT JOIN admins a ON m.author_type = 'admin' AND a.id = m.author_id WHERE m.ticket_id = ? ORDER BY m.id", [$t['id']])]);
    }

    public function reply(string $id): void
    {
        $admin = $this->admin(true);
        $t = DB::one('SELECT * FROM tickets WHERE id = ?', [(int)$id]) ?? not_found();
        $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 5000);
        $status = in_array($_POST['status'] ?? '', ['open', 'waiting', 'solved'], true) ? $_POST['status'] : 'waiting';
        if ($body !== '') {
            DB::insert('ticket_messages', ['ticket_id' => $t['id'], 'author_type' => 'admin', 'author_id' => $admin['id'], 'body' => $body]);
            Notify::owner((int)$t['user_id'], $t['site_id'] ? (int)$t['site_id'] : null, 'support', "Reply to your support ticket #{$t['id']}",
                mb_substr($body, 0, 400), '/dashboard/support/' . $t['id']);
        }
        DB::update('tickets', ['status' => $status, 'assigned_admin_id' => $admin['id']], ['id' => $t['id']]);
        Audit::admin($admin, 'ticket.reply', 'ticket', (int)$t['id'], ['status' => $status]);
        $this->done('Reply sent.', '/admin/support/' . $t['id']);
    }

    // ---------------------------------------------------------------- help-centre articles

    public function articles(): void
    {
        $this->admin();
        $this->view('help_articles', ['title' => 'Help centre', 'articles' => DB::all('SELECT * FROM help_articles ORDER BY category, sort, title')]);
    }

    public function saveArticle(string $id): void
    {
        $admin = $this->admin(true);
        $data = [
            'title' => mb_substr(trim((string)($_POST['title'] ?? '')), 0, 190),
            'category' => mb_substr(trim((string)($_POST['category'] ?? 'General')), 0, 60) ?: 'General',
            'body' => trim((string)($_POST['body'] ?? '')),
            'is_published' => !empty($_POST['is_published']) ? 1 : 0,
            'sort' => (int)($_POST['sort'] ?? 0),
        ];
        if ($data['title'] === '' || $data['body'] === '') {
            abort(422, 'Title and body are required.');
        }
        if ($id === 'new') {
            $slug = \App\Services\Slug::slugify((string)($_POST['slug'] ?? '') ?: $data['title']);
            if ($slug === '' || DB::value('SELECT id FROM help_articles WHERE slug = ?', [$slug])) {
                $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
            }
            $newId = DB::insert('help_articles', $data + ['slug' => substr($slug, 0, 80)]);
            Audit::admin($admin, 'help.create', 'help', $newId);
        } else {
            DB::update('help_articles', $data, ['id' => (int)$id]);
            Audit::admin($admin, 'help.update', 'help', (int)$id);
        }
        $this->done('Article saved.', '/admin/help');
    }
}
