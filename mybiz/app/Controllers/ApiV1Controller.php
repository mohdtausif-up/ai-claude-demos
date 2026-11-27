<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Services\ApiKeys;
use App\Services\Entitlements;
use App\Services\EventStatus;
use App\Services\Notify;
use App\Services\RateLimit;
use App\Services\Sites;
use App\Services\Webhooks;

/**
 * Public REST API v1 (M15) and Zapier/Make REST hooks (M16).
 * Auth: `Authorization: Bearer bzk_...` per site key. Only published sites are served.
 * Plan: the `api_access` feature (Business by default). Rate limit: 120 requests / minute per key.
 * Responses are JSON; errors are {"error": "..."} with an HTTP status code.
 */
final class ApiV1Controller
{
    private const RATE_MAX = 120;
    private const PER_PAGE_MAX = 100;

    /** @return array{0: array, 1: array} [key row, site row] */
    private function auth(string $needScope): array
    {
        // Brute-force guard for bad tokens, independent of any key.
        if (!RateLimit::hit('api-auth:' . ip_hash(), 600, 60)) {
            $this->fail(429, 'Too many failed authentication attempts. Try again in a minute.');
        }
        $token = $this->bearer();
        $key = $token !== null ? ApiKeys::authenticate($token) : null;
        if (!$key) {
            $this->fail(401, 'Missing or invalid API key. Send it as "Authorization: Bearer <key>".');
        }
        if (!RateLimit::hit('api:' . $key['id'], self::RATE_MAX, 60)) {
            header('Retry-After: 60');
            $this->fail(429, 'Rate limit exceeded: ' . self::RATE_MAX . ' requests per minute per key.');
        }
        $site = Sites::find((int)$key['site_id']);
        if (!$site || $site['status'] !== 'published') {
            $this->fail(404, 'Site not found or not published.');
        }
        if (!Entitlements::can($site, 'api_access')) {
            $this->fail(403, 'API access is not included in this business\'s plan.');
        }
        if (!ApiKeys::allows($key['scopes'], $needScope)) {
            $this->fail(403, "This key does not have the '$needScope' permission.");
        }
        return [$key, $site];
    }

    /**
     * Key from `Authorization: Bearer <key>` or `X-API-Key: <key>`. Some Apache setups (mod_php without the
     * .htaccess rewrite in public/.htaccess) do not expose Authorization to PHP, so X-API-Key is the fallback.
     */
    private function bearer(): ?string
    {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Bearer\s+(\S+)$/i', (string)$h, $m)) {
            return $m[1];
        }
        $x = trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
        return $x !== '' ? $x : null;
    }

    private function fail(int $code, string $message): never
    {
        json_response(['error' => $message], $code);
    }

    /** @return array{0:int,1:int} [page, perPage] */
    private function paging(): array
    {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = min(self::PER_PAGE_MAX, max(1, (int)($_GET['per_page'] ?? 25)));
        return [$page, $perPage];
    }

    /** @param array<int,array> $rows fetched with LIMIT perPage+1 */
    private function page(array $rows, int $page, int $perPage): array
    {
        $hasMore = count($rows) > $perPage;
        return ['data' => array_slice($rows, 0, $perPage), 'page' => $page, 'per_page' => $perPage, 'has_more' => $hasMore];
    }

    // ---------------------------------------------------------------- read endpoints

    /** GET /v1/site — business details. Scope: read:site */
    public function site(): void
    {
        [, $site] = $this->auth('read:site');
        json_response(['data' => [
            'id' => (int)$site['id'],
            'name' => $site['name'],
            'slug' => $site['slug'],
            'url' => app_url('/' . $site['slug']),
            'tagline' => $site['tagline'],
            'description' => $site['description'],
            'established_year' => $site['established_year'] ? (int)$site['established_year'] : null,
            'currency' => $site['currency'],
            'timezone' => $site['timezone'],
            'category' => DB::value('SELECT `key` FROM categories WHERE id = ?', [$site['category_id']]),
            'updated_at' => $site['updated_at'],
        ]]);
    }

    /** GET /v1/hours — weekly opening hours (ISO weekday 1 = Monday). Scope: read:site */
    public function hours(): void
    {
        [, $site] = $this->auth('read:site');
        $rows = DB::all('SELECT weekday, opens, closes, is_closed FROM opening_hours WHERE site_id = ? ORDER BY weekday', [$site['id']]);
        json_response(['data' => array_map(fn($r) => [
            'weekday' => (int)$r['weekday'],
            'opens' => $r['opens'] ? substr($r['opens'], 0, 5) : null,
            'closes' => $r['closes'] ? substr($r['closes'], 0, 5) : null,
            'is_closed' => (bool)$r['is_closed'],
        ], $rows)]);
    }

    /** GET /v1/catalog — active catalogue / menu items. Scope: read:catalog */
    public function catalog(): void
    {
        [, $site] = $this->auth('read:catalog');
        [$page, $perPage] = $this->paging();
        $rows = DB::all(
            'SELECT c.id, c.title, c.description, c.price, c.is_available, c.tags, c.sort_order, m.path AS image_path
               FROM catalog_items c LEFT JOIN media m ON m.id = c.media_id
              WHERE c.site_id = ? AND c.is_active = 1 ORDER BY c.sort_order, c.id LIMIT ' . ($perPage + 1) . ' OFFSET ' . (($page - 1) * $perPage),
            [$site['id']]
        );
        $out = array_map(fn($r) => [
            'id' => (int)$r['id'],
            'title' => $r['title'],
            'description' => $r['description'],
            'price' => $r['price'] !== null ? (float)$r['price'] : null,
            'currency' => $site['currency'],
            'is_available' => (bool)$r['is_available'],
            'tags' => (array)jdecode($r['tags'], []),
            'image_url' => $r['image_path'] ? media_url($r['image_path']) : null,
        ], $rows);
        json_response($this->page($out, $page, $perPage));
    }

    /** GET /v1/events — upcoming and live events (status computed like the public page). Scope: read:events */
    public function events(): void
    {
        [, $site] = $this->auth('read:events');
        [$page, $perPage] = $this->paging();
        $now = now();
        $rows = DB::all(
            'SELECT id, title, description, starts_at, ends_at, venue, link, expires_at, status_override
               FROM events WHERE site_id = ? AND is_active = 1 ORDER BY starts_at, id',
            [$site['id']]
        );
        $out = [];
        foreach ($rows as $r) {
            $status = EventStatus::compute($r['starts_at'], $r['ends_at'], $r['status_override'], $now);
            if (!EventStatus::isVisible($status, false, $r['expires_at'], $now) || $status === 'past') {
                continue;
            }
            $out[] = [
                'id' => (int)$r['id'], 'title' => $r['title'], 'description' => $r['description'],
                'starts_at' => $r['starts_at'], 'ends_at' => $r['ends_at'], 'venue' => $r['venue'],
                'link' => $r['link'] ?: null, 'status' => $status,
            ];
        }
        $slice = array_slice($out, ($page - 1) * $perPage, $perPage + 1);
        json_response($this->page($slice, $page, $perPage));
    }

    /** GET /v1/reviews — approved reviews only. Scope: read:reviews */
    public function reviews(): void
    {
        [, $site] = $this->auth('read:reviews');
        [$page, $perPage] = $this->paging();
        $rows = DB::all(
            "SELECT id, author_name, rating, comment, owner_reply, replied_at, created_at FROM reviews
              WHERE site_id = ? AND status = 'approved' ORDER BY created_at DESC, id DESC LIMIT " . ($perPage + 1) . ' OFFSET ' . (($page - 1) * $perPage),
            [$site['id']]
        );
        $out = array_map(fn($r) => [
            'id' => (int)$r['id'], 'author_name' => $r['author_name'], 'rating' => (int)$r['rating'],
            'comment' => $r['comment'], 'owner_reply' => $r['owner_reply'], 'created_at' => $r['created_at'],
        ], $rows);
        json_response($this->page($out, $page, $perPage));
    }

    // ---------------------------------------------------------------- write endpoints

    /** POST /v1/leads — create an enquiry. Scope: write:leads. Body: name, email?, phone?, message? */
    public function createLead(): void
    {
        [$key, $site] = $this->auth('write:leads');
        $in = input();
        $name = str_in($in, 'name', 100);
        $email = str_in($in, 'email', 190);
        $phone = str_in($in, 'phone', 40);
        $message = str_in($in, 'message', 3000);
        if (mb_strlen($name) < 2 || ($email === '' && $phone === '')) {
            $this->fail(422, 'name (2+ characters) and either phone or email are required.');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->fail(422, 'email is not a valid address.');
        }
        $limit = Entitlements::limit($site, 'leads', 'per_month', 0);
        $used = (int)DB::value("SELECT COUNT(*) FROM leads WHERE site_id = ? AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')", [$site['id']]);
        if (!Entitlements::withinLimit($used, $limit)) {
            $this->fail(429, 'This business has reached its monthly enquiry limit.');
        }
        $id = DB::insert('leads', [
            'site_id' => $site['id'], 'name' => $name, 'email' => $email, 'phone' => $phone, 'message' => $message,
            'data' => null, 'ip_hash' => ip_hash(), 'source' => 'api',
        ]);
        Notify::siteOwner($site, 'lead', "New enquiry for {$site['name']} (via API)", "From: $name" . ($phone ? "\nPhone: $phone" : '') . ($email ? "\nEmail: $email" : '') . ($message ? "\n\n$message" : ''), 'leads');
        Webhooks::emit($site, 'lead.created', ['id' => $id, 'name' => $name, 'email' => $email, 'phone' => $phone, 'message' => $message, 'source' => 'api']);
        json_response(['data' => ['id' => $id, 'status' => 'received']], 201);
    }

    // ---------------------------------------------------------------- Zapier / Make REST hooks (M16)

    /** POST /v1/hooks — subscribe. Body: target_url, event. Returns id + signing secret (shown once). Scope: webhooks:manage */
    public function subscribe(): void
    {
        [$key, $site] = $this->auth('webhooks:manage');
        $in = input();
        $event = str_in($in, 'event', 40);
        $url = str_in($in, 'target_url', 500);
        if (!isset(Webhooks::EVENTS[$event])) {
            $this->fail(422, 'event must be one of: ' . implode(', ', array_keys(Webhooks::EVENTS)) . '.');
        }
        try {
            $hook = Webhooks::create((int)$site['id'], $url, [$event], (int)$key['id']);
        } catch (\InvalidArgumentException $e) {
            $this->fail(422, $e->getMessage());
        }
        json_response(['data' => ['id' => $hook['id'], 'event' => $event, 'target_url' => $hook['url'], 'secret' => $hook['secret']]], 201);
    }

    /** POST /v1/hooks/{id}/unsubscribe — Zapier/Make removes a subscription. Scope: webhooks:manage */
    public function unsubscribe(string $id): void
    {
        [, $site] = $this->auth('webhooks:manage');
        if (!Webhooks::delete((int)$site['id'], (int)$id)) {
            $this->fail(404, 'Subscription not found.');
        }
        json_response(['data' => ['deleted' => true]]);
    }

    /** GET /v1/hooks/samples?event=lead.created — example payload for building triggers. Scope: webhooks:manage */
    public function sample(): void
    {
        [, $site] = $this->auth('webhooks:manage');
        $event = (string)($_GET['event'] ?? '');
        if (!isset(Webhooks::EVENTS[$event])) {
            $this->fail(422, 'event must be one of: ' . implode(', ', array_keys(Webhooks::EVENTS)) . '.');
        }
        json_response(['data' => Webhooks::samplePayload($site, $event)]);
    }
}
