<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Outbound webhooks (M15) and Zapier/Make REST hooks (M16).
 *
 * Delivery: POST JSON, headers
 *   BizPage-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, "<t>.<raw body>")>
 *   BizPage-Event:     event type (e.g. lead.created)
 *   BizPage-Delivery:  event id (stable across retries — use it for de-duplication)
 * Receivers should reject timestamps older than 5 minutes (verifySignature() does this).
 *
 * Queue: emit() writes pending rows; cron() claims and sends them. Failed sends retry after
 * RETRY_DELAYS (1m, 5m, 30m, 2h, 12h) → 6 attempts in total, then the delivery is marked dead.
 * Target URLs must be public https (SSRF guard); the DNS result checked at send time is pinned into curl.
 */
final class Webhooks
{
    public const EVENTS = [
        'lead.created' => 'A new enquiry arrives',
        'review.created' => 'A new review is posted (pending approval)',
        'booking.created' => 'A new booking / reservation request',
        'offer.published' => 'A new offer is created and active',
    ];

    /** Seconds to wait after the Nth failed attempt (index 0 = after attempt 1). */
    public const RETRY_DELAYS = [60, 300, 1800, 7200, 43200];
    public const TOLERANCE = 300;
    public const MAX_ENDPOINTS_PER_SITE = 10;
    /** Consecutive dead deliveries before an endpoint is paused automatically. */
    public const AUTO_DISABLE_AFTER = 10;

    // ------------------------------------------------------------------ signing & secrets

    public static function newSecret(): string
    {
        return 'whsec_' . bin2hex(random_bytes(24));
    }

    public static function sign(string $secret, int $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    public static function signatureHeader(string $secret, int $timestamp, string $body): string
    {
        return 't=' . $timestamp . ',v1=' . self::sign($secret, $timestamp, $body);
    }

    /** Receiver-side check (also used in tests). */
    public static function verifySignature(string $secret, string $header, string $body, int $now, int $tolerance = self::TOLERANCE): bool
    {
        if (!preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $header, $m)) {
            return false;
        }
        if (abs($now - (int)$m[1]) > $tolerance) {
            return false;
        }
        return hash_equals(self::sign($secret, (int)$m[1], $body), $m[2]);
    }

    private static function cipherKey(): string
    {
        return hash('sha256', 'webhook-secret|' . env('APP_KEY', ''), true);
    }

    /** Secrets are stored AES-256-GCM encrypted (iv 12 bytes | tag 16 bytes | ciphertext), keyed from APP_KEY. */
    public static function encryptSecret(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::cipherKey(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decryptSecret(string $stored): ?string
    {
        $raw = base64_decode($stored, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::cipherKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }

    // ------------------------------------------------------------------ SSRF guard

    /**
     * Validate a webhook target. Returns [normalisedUrl, error, pinnedIp].
     * Public https on port 443 only. Local development may set APP_ENV=local and
     * WEBHOOK_ALLOW_PRIVATE=true to target localhost receivers (never enable in production).
     * @param callable|null $resolve fn(string $host): string[]  (injected in tests)
     * @param bool|null $allowPrivate  override for tests; default from env
     * @return array{0:?string,1:?string,2:?string}
     */
    public static function guardUrl(string $url, ?callable $resolve = null, ?bool $allowPrivate = null): array
    {
        $bad = 'Enter a public https:// address, e.g. https://example.com/hooks/bizpage.';
        $url = trim($url);
        if ($url === '' || strlen($url) > 500 || preg_match('/\s/', $url)) {
            return [null, $bad, null];
        }
        $p = parse_url($url);
        if (!$p || empty($p['host']) || empty($p['scheme'])) {
            return [null, $bad, null];
        }
        $scheme = strtolower($p['scheme']);
        $allowPrivate ??= is_local() && env('WEBHOOK_ALLOW_PRIVATE') === 'true';
        if ($scheme !== 'https' && !($scheme === 'http' && $allowPrivate)) {
            return [null, 'Webhook URLs must use https://.', null];
        }
        if (isset($p['user']) || isset($p['pass'])) {
            return [null, 'Credentials in the URL are not allowed.', null];
        }
        $port = (int)($p['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!$allowPrivate && $port !== 443) {
            return [null, 'Webhook URLs must use the standard https port (443).', null];
        }
        $host = strtolower(rtrim(trim((string)$p['host'], '[]'), '.'));
        if (!$allowPrivate && ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal'))) {
            return [null, 'That host is not reachable from the internet.', null];
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host]; // IP literal: no DNS involved
        } else {
            $ips = $resolve ? $resolve($host) : self::resolve($host);
        }
        if (!$ips) {
            return [null, 'That host could not be found. Check the address and try again.', null];
        }
        foreach ($ips as $ip) {
            if (!$allowPrivate && !self::isPublicIp($ip)) {
                return [null, 'Webhook URLs must point to a public server.', null];
            }
        }
        return [$url, null, $ips[0]];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        // Belt and braces for ranges PHP's filter does not flag on every build.
        return !preg_match('#^(::1$|fc|fd|fe80:|::ffff:127\.|127\.|0\.)#i', $ip);
    }

    /** @return string[] */
    private static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $ips = [];
        foreach ((array)@gethostbynamel($host) as $ip) {
            $ips[] = (string)$ip;
        }
        foreach ((array)@dns_get_record($host, DNS_AAAA) as $r) {
            if (!empty($r['ipv6'])) {
                $ips[] = (string)$r['ipv6'];
            }
        }
        return array_values(array_unique($ips));
    }

    // ------------------------------------------------------------------ retry schedule

    /** Delay in seconds after the given number of failed attempts, or null when retries are exhausted. */
    public static function retryDelay(int $failedAttempts): ?int
    {
        if ($failedAttempts < 1) {
            return null;
        }
        return self::RETRY_DELAYS[$failedAttempts - 1] ?? null;
    }

    // ------------------------------------------------------------------ payloads

    public static function envelope(array $site, string $event, array $data, string $eventId, bool $sample = false): array
    {
        $env = [
            'id' => $eventId,
            'type' => $event,
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'site' => ['id' => (int)$site['id'], 'slug' => (string)$site['slug'], 'name' => (string)$site['name']],
            'data' => $data,
        ];
        if ($sample) {
            $env['sample'] = true;
        }
        return $env;
    }

    public static function newEventId(): string
    {
        return 'evt_' . bin2hex(random_bytes(12));
    }

    /** Realistic example data for Zapier/Make sample requests and the docs. */
    public static function samplePayload(array $site, string $event): array
    {
        $samples = [
            'lead.created' => ['id' => 101, 'name' => 'Asha Rao', 'email' => 'asha@example.com', 'phone' => '+91 98765 43210', 'message' => 'Do you deliver on Sundays?', 'source' => 'form', 'data' => []],
            'review.created' => ['id' => 55, 'rating' => 5, 'author_name' => 'Sample Reviewer', 'comment' => 'Friendly staff and great food.', 'status' => 'pending'],
            'booking.created' => ['id' => 17, 'name' => 'Sample Guest', 'phone' => '+1 555 0100', 'email' => 'guest@example.com', 'message' => '', 'status' => 'requested'],
            'offer.published' => ['id' => 9, 'title' => 'Weekend 20% off', 'description' => 'Valid Saturdays and Sundays.', 'code' => 'WEEKEND20', 'ends_at' => null],
        ];
        if (!isset($samples[$event])) {
            throw new \InvalidArgumentException('Unknown event.');
        }
        return self::envelope($site, $event, $samples[$event], self::newEventId(), true);
    }

    // ------------------------------------------------------------------ queue

    /** Queue an event for every active endpoint of the site subscribed to it. Never throws into the caller. */
    public static function emit(array $site, string $event, array $data): void
    {
        try {
            if (!isset(self::EVENTS[$event])) {
                return;
            }
            $endpoints = DB::all("SELECT id, events FROM webhook_endpoints WHERE site_id = ? AND status = 'active'", [$site['id']]);
            $targets = array_filter($endpoints, fn($ep) => in_array($event, (array)jdecode($ep['events'], []), true));
            if (!$targets) {
                return;
            }
            $eventId = self::newEventId();
            $payload = jencode(self::envelope($site, $event, $data, $eventId));
            foreach ($targets as $ep) {
                DB::insert('webhook_deliveries', [
                    'endpoint_id' => $ep['id'], 'site_id' => $site['id'], 'event_id' => $eventId,
                    'event' => $event, 'payload' => $payload, 'status' => 'pending',
                ]);
            }
        } catch (\Throwable $e) {
            error_log('webhook emit failed: ' . $e->getMessage());
        }
    }

    /**
     * Send one request. Returns ['ok','code','error','permanent'].
     * permanent=true means the target is unusable (fails the SSRF guard now) — no retries.
     * @return array{ok:bool,code:?int,error:?string,permanent:bool}
     */
    public static function send(string $url, string $secret, string $event, string $eventId, string $body, ?callable $resolve = null): array
    {
        [$safe, $err, $ip] = self::guardUrl($url, $resolve);
        if ($err !== null) {
            return ['ok' => false, 'code' => null, 'error' => $err, 'permanent' => true];
        }
        $p = parse_url($safe);
        $port = (int)($p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80));
        $host = trim((string)$p['host'], '[]');
        $ts = time();
        $ch = curl_init($safe);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'User-Agent: BizPage-Webhooks/1.0',
                'BizPage-Event: ' . $event,
                'BizPage-Delivery: ' . $eventId,
                'BizPage-Signature: ' . self::signatureHeader($secret, $ts, $body),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,           // redirects are not followed (SSRF)
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
            // Connect to the IP we just validated, so a DNS change cannot point us at an internal host.
            CURLOPT_RESOLVE => [$host . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)],
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            return ['ok' => false, 'code' => null, 'error' => substr($curlErr !== '' ? $curlErr : 'Connection failed', 0, 255), 'permanent' => false];
        }
        $ok = $code >= 200 && $code < 300;
        return ['ok' => $ok, 'code' => $code, 'error' => $ok ? null : "HTTP $code", 'permanent' => false];
    }

    /** Scheduled dispatcher. Call every minute (see bin/cron.php). @return string[] log lines */
    public static function cron(int $limit = 100): array
    {
        $due = DB::all(
            "SELECT d.id, d.attempts, d.event, d.event_id, d.payload, e.id AS endpoint_id, e.url, e.secret_enc, e.status AS ep_status, e.consecutive_failures
               FROM webhook_deliveries d JOIN webhook_endpoints e ON e.id = d.endpoint_id
              WHERE d.status IN ('pending','sending') AND d.next_attempt_at <= UTC_TIMESTAMP()
              ORDER BY d.id LIMIT " . (int)$limit
        );
        $lines = [];
        $counts = ['delivered' => 0, 'retry' => 0, 'dead' => 0];
        foreach ($due as $row) {
            // Atomic claim: only one runner can move a row to sending; a stale claim (5 min) is reclaimable.
            $claimed = DB::query(
                "UPDATE webhook_deliveries SET status = 'sending', attempts = attempts + 1, next_attempt_at = UTC_TIMESTAMP() + INTERVAL 5 MINUTE
                  WHERE id = ? AND status IN ('pending','sending') AND next_attempt_at <= UTC_TIMESTAMP()",
                [$row['id']]
            )->rowCount();
            if ($claimed !== 1) {
                continue;
            }
            $attempts = (int)$row['attempts'] + 1;
            $secret = self::decryptSecret((string)$row['secret_enc']);
            if ($row['ep_status'] !== 'active') {
                $res = ['ok' => false, 'code' => null, 'error' => 'Endpoint is disabled', 'permanent' => true];
            } elseif ($secret === null) {
                $res = ['ok' => false, 'code' => null, 'error' => 'Signing secret unavailable', 'permanent' => true];
            } else {
                $res = self::send($row['url'], $secret, $row['event'], $row['event_id'], $row['payload']);
            }
            if ($res['ok']) {
                DB::query("UPDATE webhook_deliveries SET status = 'delivered', response_code = ?, last_error = NULL, delivered_at = UTC_TIMESTAMP() WHERE id = ?", [$res['code'], $row['id']]);
                DB::query('UPDATE webhook_endpoints SET consecutive_failures = 0, last_status = ?, last_error = NULL, last_delivered_at = UTC_TIMESTAMP() WHERE id = ?', [$res['code'], $row['endpoint_id']]);
                $counts['delivered']++;
                continue;
            }
            $delay = $res['permanent'] ? null : self::retryDelay($attempts);
            if ($delay === null) {
                DB::query("UPDATE webhook_deliveries SET status = 'dead', response_code = ?, last_error = ? WHERE id = ?", [$res['code'], $res['error'], $row['id']]);
                // Atomic increment (not a value read earlier in this batch). `status` is assigned first, so the
                // threshold check sees the pre-increment count: the 10th consecutive dead delivery pauses the endpoint.
                DB::query(
                    "UPDATE webhook_endpoints SET status = IF(consecutive_failures + 1 >= ?, 'disabled', status),
                            consecutive_failures = consecutive_failures + 1, last_status = ?, last_error = ? WHERE id = ?",
                    [self::AUTO_DISABLE_AFTER, $res['code'], $res['error'], $row['endpoint_id']]
                );
                $counts['dead']++;
                $lines[] = "webhook #{$row['id']} ({$row['event']}) gave up after $attempts attempt(s): {$res['error']}";
            } else {
                DB::query(
                    "UPDATE webhook_deliveries SET status = 'pending', response_code = ?, last_error = ?, next_attempt_at = UTC_TIMESTAMP() + INTERVAL ? SECOND WHERE id = ?",
                    [$res['code'], $res['error'], $delay, $row['id']]
                );
                DB::query('UPDATE webhook_endpoints SET last_status = ?, last_error = ? WHERE id = ?', [$res['code'], $res['error'], $row['endpoint_id']]);
                $counts['retry']++;
            }
        }
        array_unshift($lines, sprintf('%d delivered, %d scheduled for retry, %d given up', $counts['delivered'], $counts['retry'], $counts['dead']));
        return $lines;
    }

    // ------------------------------------------------------------------ management

    /**
     * Create an endpoint. Throws \InvalidArgumentException with an owner-facing message.
     * @return array{id:int,secret:string,url:string,events:string[]}
     */
    public static function create(int $siteId, string $url, array $events, ?int $apiKeyId = null): array
    {
        $events = array_values(array_intersect(array_keys(self::EVENTS), $events));
        if (!$events) {
            throw new \InvalidArgumentException('Choose at least one event.');
        }
        if ((int)DB::value('SELECT COUNT(*) FROM webhook_endpoints WHERE site_id = ?', [$siteId]) >= self::MAX_ENDPOINTS_PER_SITE) {
            throw new \InvalidArgumentException('You can add up to ' . self::MAX_ENDPOINTS_PER_SITE . ' webhook endpoints per business.');
        }
        [$safe, $err] = self::guardUrl($url);
        if ($err !== null) {
            throw new \InvalidArgumentException($err);
        }
        $secret = self::newSecret();
        $id = DB::insert('webhook_endpoints', [
            'site_id' => $siteId, 'api_key_id' => $apiKeyId, 'url' => $safe, 'events' => jencode($events),
            'secret_enc' => self::encryptSecret($secret), 'status' => 'active',
        ]);
        return ['id' => $id, 'secret' => $secret, 'url' => $safe, 'events' => $events];
    }

    /** Returns the new secret (shown once). */
    public static function rotateSecret(int $siteId, int $id): ?string
    {
        $secret = self::newSecret();
        $n = DB::update('webhook_endpoints', ['secret_enc' => self::encryptSecret($secret)], ['id' => $id, 'site_id' => $siteId]);
        return $n ? $secret : null;
    }

    public static function setStatus(int $siteId, int $id, bool $active): bool
    {
        $data = ['status' => $active ? 'active' : 'disabled'];
        if ($active) {
            $data['consecutive_failures'] = 0;
        }
        return DB::update('webhook_endpoints', $data, ['id' => $id, 'site_id' => $siteId]) > 0;
    }

    public static function delete(int $siteId, int $id): bool
    {
        return DB::delete('webhook_endpoints', ['id' => $id, 'site_id' => $siteId]) > 0;
    }

    public static function forSite(int $siteId): array
    {
        $rows = DB::all('SELECT id, api_key_id, url, events, status, consecutive_failures, last_status, last_error, last_delivered_at, created_at FROM webhook_endpoints WHERE site_id = ? ORDER BY id DESC', [$siteId]);
        foreach ($rows as &$r) {
            $r['events'] = (array)jdecode($r['events'], []);
        }
        return $rows;
    }

    public static function find(int $siteId, int $id): ?array
    {
        $row = DB::one('SELECT * FROM webhook_endpoints WHERE id = ? AND site_id = ?', [$id, $siteId]);
        if ($row) {
            $row['events'] = (array)jdecode($row['events'], []);
        }
        return $row;
    }

    public static function deliveries(int $siteId, int $limit = 50): array
    {
        return DB::all(
            'SELECT d.id, d.endpoint_id, d.event, d.event_id, d.status, d.attempts, d.response_code, d.last_error, d.created_at, d.delivered_at, d.next_attempt_at
               FROM webhook_deliveries d WHERE d.site_id = ? ORDER BY d.id DESC LIMIT ' . (int)$limit,
            [$siteId]
        );
    }

    /** Synchronous test event (owner "Send test" button). Logged like any other delivery. */
    public static function sendTest(array $site, int $endpointId): array
    {
        $ep = self::find((int)$site['id'], $endpointId);
        if (!$ep) {
            return ['ok' => false, 'code' => null, 'error' => 'Endpoint not found', 'permanent' => true];
        }
        $secret = self::decryptSecret((string)$ep['secret_enc']);
        $eventId = self::newEventId();
        $body = jencode(self::envelope($site, 'ping', ['message' => 'Test delivery from BizPage.'], $eventId, true));
        $res = $secret === null
            ? ['ok' => false, 'code' => null, 'error' => 'Signing secret unavailable', 'permanent' => true]
            : self::send($ep['url'], $secret, 'ping', $eventId, $body);
        DB::insert('webhook_deliveries', [
            'endpoint_id' => $endpointId, 'site_id' => $site['id'], 'event_id' => $eventId, 'event' => 'ping', 'payload' => $body,
            'status' => $res['ok'] ? 'delivered' : 'dead', 'attempts' => 1, 'response_code' => $res['code'],
            'last_error' => $res['error'], 'delivered_at' => $res['ok'] ? now_sql() : null,
        ]);
        return $res;
    }
}
