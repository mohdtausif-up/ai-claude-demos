<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\Session;
use App\Services\Audit;
use App\Services\Auth;
use App\Services\Entitlements;
use App\Services\Mailer;
use App\Services\Notify;
use App\Services\Orders;
use App\Services\RateLimit;
use App\Services\Sites;

/**
 * Orders-lite (PRD Phase 5): public order requests + tracking, and the owner's status board.
 * Public endpoints are plain HTML forms (no session, no JS dependency) protected by same-origin check,
 * honeypot and rate limits. Owner actions are CSRF-protected form posts with a redirect back to the board.
 */
final class OrderRequestsController
{
    // ---------------------------------------------------------------- public

    public function submit(string $slug): void
    {
        $site = $this->publicSite($slug);
        $in = input();
        if (!empty($in['website'])) {
            redirect('/' . $site['slug'] . '/order-status?new=1');   // honeypot: pretend success
        }
        if (!$this->sameOrigin()) {
            $this->message($site, 'Please send your request from the business page.', 403);
        }
        if (!RateLimit::hit('order:' . ip_hash(), 10, 3600)) {
            $this->message($site, 'Too many requests from your network. Please try again later.', 429);
        }
        if (!Entitlements::can($site, 'order_requests')) {
            $this->message($site, 'Online order requests are not available for this business right now.', 403);
        }
        $settings = Orders::settings($site);
        $catalog = $settings['use_catalog'] ? Orders::catalogOptions($site) : [];
        [$clean, $err] = Orders::validate($in, $settings, $catalog, Sites::localNow($site));
        if ($err) {
            $this->message($site, $err, 422);
        }
        $limit = Entitlements::limit($site, 'order_requests', 'per_month', 0);
        $used = (int)DB::value("SELECT COUNT(*) FROM order_requests WHERE site_id = ? AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')", [$site['id']]);
        if (!Entitlements::withinLimit($used, $limit)) {
            $this->message($site, 'Online orders are full for this month — please call the business directly.', 429);
        }

        $row = $clean + ['site_id' => $site['id'], 'status' => 'new', 'ip_hash' => ip_hash()];
        $ref = null;
        for ($attempt = 0; $attempt < 5 && $ref === null; $attempt++) {
            $candidate = Orders::newRef();
            try {
                $data = ['ref' => $candidate] + $row;
                $data['items'] = jencode($row['items']);
                DB::insert('order_requests', $data);
                $ref = $candidate;
            } catch (\PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
            }
        }
        if ($ref === null) {
            $this->message($site, 'Something went wrong. Please try again.', 500);
        }

        $summary = Orders::describeItems($clean['items']) . ($clean['pickup_at'] ? "\nPickup: " . $clean['pickup_at'] . ' UTC' : '');
        Notify::owner((int)$site['user_id'], (int)$site['id'], 'lead', 'New order request ' . $ref,
            "From {$clean['customer_name']} ({$clean['phone']})\n" . $summary . ($clean['notes'] ? "\n\n" . $clean['notes'] : ''),
            '/dashboard/sites/' . $site['id'] . '/orders');
        redirect('/' . $site['slug'] . '/order-status?ref=' . $ref . '&new=1');
    }

    public function trackPage(string $slug): void
    {
        $site = $this->publicSite($slug);
        $this->renderTrack($site, ['ref' => (string)($_GET['ref'] ?? ''), 'new' => !empty($_GET['new']) ? 1 : 0]);
    }

    public function track(string $slug): void
    {
        $site = $this->publicSite($slug);
        $in = input();
        $ref = (string)($in['ref'] ?? '');
        $contact = (string)($in['contact'] ?? '');
        if (!RateLimit::hit('ordertrack:' . ip_hash(), 30, 900)) {
            $this->renderTrack($site, ['ref' => $ref, 'error' => 'Too many lookups. Please wait a few minutes.'], 429);
        }
        if (Orders::normaliseRef($ref) === '' || trim($contact) === '') {
            $this->renderTrack($site, ['ref' => $ref, 'error' => 'Enter the reference (OR-…) and the phone or email you ordered with.'], 422);
        }
        $order = Orders::track((int)$site['id'], $ref, $contact);
        if (!$order) {
            // Same message for "no such order" and "wrong contact" — do not reveal which.
            $this->renderTrack($site, ['ref' => $ref, 'error' => 'We could not find an order matching that reference and contact.'], 404);
        }
        $this->renderTrack($site, ['ref' => $order['ref'], 'order' => $order]);
    }

    // ---------------------------------------------------------------- owner

    public function board(string $id): void
    {
        $user = Auth::requireOwner();
        $site = Sites::forOwner($id, $user, 'view');
        $status = Entitlements::status($site, 'order_requests');
        $orders = $status === 'on'
            ? DB::all('SELECT * FROM order_requests WHERE site_id = ? ORDER BY created_at DESC LIMIT 300', [$site['id']])
            : [];
        $columns = [];
        foreach (Orders::STATUSES as $s) {
            $columns[$s] = array_values(array_filter($orders, fn($o) => $o['status'] === $s));
        }
        render('dashboard/orders', [
            'title' => 'Order requests · ' . $site['name'], 'user' => $user, 'site' => $site, 'status' => $status,
            'settings' => Orders::settings($site), 'columns' => $columns, 'labels' => Orders::LABELS,
            'transitions' => Orders::TRANSITIONS, 'notice' => Session::flash('notice'), 'error' => Session::flash('error'),
            'can_edit' => Sites::can($site, 'edit'), 'can_moderate' => Sites::can($site, 'moderate'),
        ], 'layouts/dashboard');
    }

    public function saveSettings(string $id): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $site = Sites::forOwner($id, $user, 'edit');
        $back = '/dashboard/sites/' . $site['id'] . '/orders';
        if (Entitlements::status($site, 'order_requests') !== 'on') {
            Session::flash('error', 'Order requests are not included in your plan.');
            redirect($back);
        }
        $in = input();
        $cfg = [
            'intro' => str_in($in, 'intro', 500),
            'cta' => str_in($in, 'cta', 40),
            'pickup' => !empty($in['pickup']),
            'use_catalog' => !empty($in['use_catalog']),
            'notice_hours' => max(0, min(168, (int)($in['notice_hours'] ?? 2))),
        ];
        Sites::saveFeatureConfig($site, 'order_requests', $cfg);
        Audit::log('owner', (int)$user['id'], 'order_requests.settings', 'site', (int)$site['id']);
        Session::flash('notice', 'Order form settings saved.');
        redirect($back);
    }

    public function update(string $id, string $orderId): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $site = Sites::forOwner($id, $user, 'moderate');
        $back = '/dashboard/sites/' . $site['id'] . '/orders';
        $order = DB::one('SELECT * FROM order_requests WHERE id = ? AND site_id = ?', [(int)$orderId, $site['id']]) ?? not_found();
        $in = input();
        [$ok, $msg] = Orders::setStatus($order, (string)($in['status'] ?? $order['status']), str_in($in, 'note', 500));
        if ($ok && $order['email'] && ($in['status'] ?? '') !== $order['status'] && in_array($in['status'] ?? '', ['confirmed', 'ready', 'completed', 'cancelled'], true)) {
            $fresh = DB::one('SELECT * FROM order_requests WHERE id = ?', [$order['id']]);
            Mailer::send((string)$order['email'], $site['name'] . ': order ' . $order['ref'] . ' is ' . strtolower(Orders::LABELS[$fresh['status']]),
                "Hi {$order['customer_name']},\n\n" . Orders::customerMessage((string)$fresh['status'])
                . "\n\nTrack your order with reference {$order['ref']} at " . rtrim(\App\Services\Sites::publicUrl($site), '/') . "/order-status\n");
        }
        Session::flash($ok ? 'notice' : 'error', $msg);
        redirect($back);
    }

    // ---------------------------------------------------------------- helpers

    private function publicSite(string $slug): array
    {
        $site = DB::one("SELECT * FROM sites WHERE slug = ? AND status = 'published' AND deleted_at IS NULL", [strtolower($slug)]);
        if (!$site) {
            not_found();
        }
        return $site;
    }

    /** Browsers send Origin on cross-site POSTs; reject only when it names a different host. */
    private function sameOrigin(): bool
    {
        $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin === '') {
            return true;
        }
        $oh = strtolower((string)parse_url($origin, PHP_URL_HOST));
        $host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        return $oh !== '' && $oh === $host;
    }

    private function message(array $site, string $text, int $code): never
    {
        http_response_code($code);
        render('site/order_message', ['title' => 'Order request · ' . $site['name'], 'site' => $site, 'text' => $text], 'layouts/plain');
    }

    private function renderTrack(array $site, array $data, int $code = 200): never
    {
        http_response_code($code);
        render('site/order_status', $data + [
            'title' => 'Track your order · ' . $site['name'], 'site' => $site, 'error' => null, 'order' => null,
            'new' => 0, 'labels' => Orders::LABELS,
            'steps' => ['new', 'confirmed', 'ready', 'completed'],
        ], 'layouts/plain');
    }
}
