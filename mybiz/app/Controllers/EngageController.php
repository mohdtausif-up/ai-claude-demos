<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Session;
use App\Services\Auth;
use App\Services\Domains;
use App\Services\Followers;
use App\Services\Members;
use App\Services\Visitor;

/** Phase 4 small public flows: follow confirm/unsubscribe, team invites, saved businesses, TLS ask. */
final class EngageController
{
    public function confirm(string $token): void
    {
        $s = Followers::confirm($token);
        render('engage/message', ['title' => $s ? 'You are following ' . $s['site_name'] : 'Link expired',
            'heading' => $s ? "You're following {$s['site_name']} 🎉" : 'This link is no longer valid',
            'body' => $s ? "We'll email you when they post new offers and events." : 'Try following again from the business page.',
            'link' => $s ? '/' . $s['slug'] : '/'], 'layouts/plain');
    }

    public function unsubscribe(string $token): void
    {
        $s = Followers::unsubscribe($token);
        render('engage/message', ['title' => 'Unsubscribed', 'heading' => $s ? 'You have been unsubscribed' : 'Link not found',
            'body' => $s ? "You won't get more emails from {$s['site_name']}." : '', 'link' => $s ? '/' . $s['slug'] : '/'], 'layouts/plain');
    }

    /** M08: accept a team invitation (signs the user in first). */
    public function invite(string $token): void
    {
        $user = Auth::user();
        if (!$user) {
            Session::set('intended', '/invite/' . $token);
            redirect('/login');
        }
        [$site, $err] = Members::accept($token, $user);
        if ($err) {
            render('engage/message', ['title' => 'Invitation', 'heading' => 'Could not accept the invitation', 'body' => $err, 'link' => '/dashboard'], 'layouts/plain');
        }
        Session::flash('notice', "You now have access to {$site['name']}.");
        redirect('/dashboard/sites/' . $site['id']);
    }

    /** V02: saved businesses of the signed-in visitor. */
    public function saved(): void
    {
        $v = Visitor::current(false);
        $rows = Visitor::isVerified($v) ? DB::all(
            "SELECT s.name, s.slug, s.tagline, s.city, c.name category FROM visitor_saves vs JOIN sites s ON s.id = vs.site_id JOIN categories c ON c.id = s.category_id
              WHERE vs.visitor_id = ? AND s.status = 'published' AND s.deleted_at IS NULL ORDER BY vs.created_at DESC", [$v['id']]
        ) : [];
        render('engage/saved', ['title' => 'My saved BizPages', 'user' => null, 'visitor' => Visitor::isVerified($v) ? $v : null, 'rows' => $rows], 'layouts/marketing');
    }

    /** Caddy on_demand_tls "ask": 200 only for active custom domains (prevents certificate abuse). */
    public function tlsAsk(): void
    {
        $domain = strtolower((string)($_GET['domain'] ?? ''));
        http_response_code(Domains::isAllowedHost($domain) || $domain === Domains::platformHost() ? 200 : 404);
        echo 'ok';
    }
}
