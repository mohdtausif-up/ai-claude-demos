<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\Session;
use App\Services\Auth;
use App\Services\Mailer;
use App\Services\RateLimit;

/** Help centre (public) and owner support tickets (A13). */
final class HelpController
{
    public function index(): void
    {
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
        if ($q !== '') {
            $ft = \App\Services\Directory::ftQuery($q);
            $rows = $ft !== ''
                ? DB::all("SELECT slug, title, category, LEFT(body, 220) excerpt FROM help_articles WHERE is_published = 1 AND MATCH(title, body) AGAINST (? IN BOOLEAN MODE) LIMIT 20", [$ft])
                : DB::all("SELECT slug, title, category, LEFT(body, 220) excerpt FROM help_articles WHERE is_published = 1 AND title LIKE ? LIMIT 20", ['%' . $q . '%']);
        } else {
            $rows = DB::all('SELECT slug, title, category, LEFT(body, 220) excerpt FROM help_articles WHERE is_published = 1 ORDER BY category, sort, title');
        }
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r['category']][] = $r;
        }
        render('help/index', ['title' => 'Help centre — BizPage', 'user' => Auth::user(), 'groups' => $groups, 'q' => $q], 'layouts/marketing');
    }

    public function article(string $slug): void
    {
        $a = DB::one('SELECT * FROM help_articles WHERE slug = ? AND is_published = 1', [$slug]) ?? not_found();
        DB::query('UPDATE help_articles SET views = views + 1 WHERE id = ?', [$a['id']]);
        $related = DB::all('SELECT slug, title FROM help_articles WHERE is_published = 1 AND category = ? AND id <> ? ORDER BY sort LIMIT 5', [$a['category'], $a['id']]);
        render('help/article', ['title' => $a['title'] . ' — BizPage help', 'user' => Auth::user(), 'a' => $a, 'related' => $related], 'layouts/marketing');
    }

    public function feedback(string $slug): void
    {
        if (!RateLimit::hit('helpfb:' . ip_hash() . ':' . $slug, 1, 86400)) {
            json_response(['ok' => true]);
        }
        $col = ($_POST['helpful'] ?? '') === '1' ? 'helpful' : 'not_helpful';
        DB::query("UPDATE help_articles SET $col = $col + 1 WHERE slug = ?", [$slug]);
        json_response(['ok' => true]);
    }

    // ---------------------------------------------------------------- owner tickets

    public function tickets(): void
    {
        $user = Auth::requireOwner();
        render('dashboard/support', ['title' => 'Support', 'user' => $user,
            'tickets' => DB::all('SELECT * FROM tickets WHERE user_id = ? ORDER BY updated_at DESC', [$user['id']]),
            'sites' => DB::all('SELECT id, name FROM sites WHERE user_id = ? AND deleted_at IS NULL', [$user['id']]),
            'plan' => \App\Services\Entitlements::planFor((int)$user['id'])], 'layouts/dashboard');
    }

    public function create(): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $subject = mb_substr(trim((string)($_POST['subject'] ?? '')), 0, 190);
        $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 5000);
        if ($subject === '' || $body === '') {
            Session::flash('notice', 'Please enter a subject and a message.');
            redirect('/dashboard/support');
        }
        if (!RateLimit::hit('ticket:' . $user['id'], 10, 86400)) {
            abort(429, 'Too many tickets today.');
        }
        $siteId = (int)($_POST['site_id'] ?? 0);
        $siteId = $siteId && DB::value('SELECT id FROM sites WHERE id = ? AND user_id = ?', [$siteId, $user['id']]) ? $siteId : null;
        // Paid plans get priority support (§18).
        $priority = \App\Services\Entitlements::planFor((int)$user['id'])['is_default'] ? 'normal' : 'high';
        $id = DB::insert('tickets', ['user_id' => $user['id'], 'site_id' => $siteId, 'subject' => $subject, 'priority' => $priority]);
        DB::insert('ticket_messages', ['ticket_id' => $id, 'author_type' => 'owner', 'author_id' => $user['id'], 'body' => $body]);
        Mailer::send((string)env('SUPPORT_EMAIL', (string)env('ADMIN_EMAIL', 'support@localhost')), "[Ticket #$id] $subject", "From {$user['email']} ($priority)\n\n$body\n\n" . app_url('/admin/support/' . $id));
        redirect('/dashboard/support/' . $id);
    }

    public function ticket(string $id): void
    {
        $user = Auth::requireOwner();
        $t = DB::one('SELECT * FROM tickets WHERE id = ? AND user_id = ?', [(int)$id, $user['id']]) ?? not_found();
        render('dashboard/ticket', ['title' => 'Ticket #' . $t['id'], 'user' => $user, 't' => $t,
            'messages' => DB::all('SELECT * FROM ticket_messages WHERE ticket_id = ? ORDER BY id', [$t['id']])], 'layouts/dashboard');
    }

    public function reply(string $id): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $t = DB::one('SELECT * FROM tickets WHERE id = ? AND user_id = ?', [(int)$id, $user['id']]) ?? not_found();
        $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 5000);
        if ($body !== '') {
            DB::insert('ticket_messages', ['ticket_id' => $t['id'], 'author_type' => 'owner', 'author_id' => $user['id'], 'body' => $body]);
            DB::update('tickets', ['status' => 'open'], ['id' => $t['id']]);
        }
        if (($_POST['solved'] ?? '') === '1') {
            DB::update('tickets', ['status' => 'solved'], ['id' => $t['id']]);
        }
        redirect('/dashboard/support/' . $t['id']);
    }
}
