<?php
declare(strict_types=1);

namespace App\Services\Social;

use App\Core\DB;
use App\Services\Entitlements;
use App\Services\Sites;
use RuntimeException;

/**
 * G18 social auto-post: queue → rate-capped, retried delivery to the site's connected Facebook Page.
 * Auto-posts are created when an offer or event is added (idempotent per item); owners can also post manually.
 */
final class SocialPoster
{
    public const FEATURE = 'social_autopost';
    public const MAX_ATTEMPTS = 5;
    public const AUTO_FEATURES = ['offers', 'events'];
    private const MAX_MESSAGE = 480;

    // ---------------------------------------------------------------- pure decisions (unit tested)

    /** Per-day cap. $cap -1 = unlimited. */
    public static function capDecision(int $cap, int $sentToday): bool
    {
        return $cap === Entitlements::UNLIMITED || $sentToday < $cap;
    }

    /** Back-off after the n-th failed attempt: 5 min, 10, 20, 40 … capped at 6 hours. */
    public static function retryDelaySeconds(int $attempts): int
    {
        $attempts = max(1, $attempts);
        return (int)min(6 * 3600, 300 * (2 ** min($attempts - 1, 10)));
    }

    /** Owner-facing post text for an auto-post. Only business content, never contact details. */
    public static function buildMessage(string $feature, array $row, string $siteName): string
    {
        $title = trim((string)($row['title'] ?? ''));
        if ($feature === 'events') {
            $when = !empty($row['starts_at']) ? date('j M Y, g:i a', strtotime($row['starts_at'] . ' UTC')) : '';
            $venue = trim((string)($row['venue'] ?? ''));
            $msg = "Upcoming at $siteName: $title" . ($when !== '' ? " on $when" : '') . ($venue !== '' ? " at $venue" : '') . '.';
        } else {
            $desc = trim((string)preg_replace('/\s+/', ' ', (string)($row['description'] ?? '')));
            $msg = "New offer at $siteName: $title." . ($desc !== '' ? ' ' . mb_substr($desc, 0, 160) : '');
        }
        return mb_substr(trim($msg), 0, self::MAX_MESSAGE);
    }

    // ---------------------------------------------------------------- drivers

    public static function driver(): Poster
    {
        return match (strtolower((string)env('SOCIAL_DRIVER', 'log'))) {
            'facebook_graph' => new FacebookGraphPoster(),
            'instagram_graph' => new InstagramGraphPoster(),
            default => new LogPoster(),
        };
    }

    // ---------------------------------------------------------------- owner settings & connection

    public static function config(array $site): array
    {
        $cfg = Sites::featureConfig($site, self::FEATURE);
        $include = array_values(array_intersect((array)($cfg['include'] ?? self::AUTO_FEATURES), self::AUTO_FEATURES));
        return ['enabled' => !empty($cfg['enabled']), 'include' => $include];
    }

    public static function connection(array $site): ?array
    {
        return DB::one('SELECT id, platform, page_id, page_name, status, last_error, updated_at FROM social_connections WHERE site_id = ?', [$site['id']]);
    }

    /** Store (encrypted) a Page token after checking it with the active driver. */
    public static function connect(array $site, string $pageId, string $token): array
    {
        if (!preg_match('/^\d{5,20}$/', $pageId)) {
            throw new RuntimeException('The Page ID should be the number shown in your Facebook Page settings.');
        }
        if (strlen($token) < 20 || strlen($token) > 600 || preg_match('/\s/', $token)) {
            throw new RuntimeException('That does not look like a Page access token.');
        }
        $name = self::driver()->checkConnection($pageId, $token);
        DB::query(
            'INSERT INTO social_connections (site_id, platform, page_id, page_name, token_enc, status, last_error)
             VALUES (?, \'facebook\', ?, ?, ?, \'connected\', NULL)
             ON DUPLICATE KEY UPDATE page_id = VALUES(page_id), page_name = VALUES(page_name), token_enc = VALUES(token_enc), status = \'connected\', last_error = NULL',
            [$site['id'], $pageId, $name, Vault::encrypt($token)]
        );
        return ['page_name' => $name];
    }

    /** Remove the connection and cancel anything still waiting to go out. */
    public static function disconnect(array $site): void
    {
        DB::delete('social_connections', ['site_id' => $site['id']]);
        DB::query("UPDATE social_posts SET status = 'cancelled', last_error = 'Page disconnected' WHERE site_id = ? AND status = 'queued'", [$site['id']]);
    }

    public static function saveConfig(array $site, bool $enabled, array $include): void
    {
        $include = array_values(array_intersect($include, self::AUTO_FEATURES));
        Sites::saveFeatureConfig($site, self::FEATURE, ['enabled' => $enabled, 'include' => $include]);
    }

    // ---------------------------------------------------------------- queueing

    /** Called after an offer/event is created. Never throws into the save path. */
    public static function onCreated(array $site, string $feature, int $itemId, array $row): void
    {
        try {
            if (!in_array($feature, self::AUTO_FEATURES, true) || !Entitlements::can($site, self::FEATURE)) {
                return;
            }
            $cfg = self::config($site);
            if (!$cfg['enabled'] || !in_array($feature, $cfg['include'], true) || !self::connection($site)) {
                return;
            }
            self::enqueue($site, $feature, $itemId, self::buildMessage($feature, $row, (string)$site['name']));
        } catch (\Throwable $e) {
            error_log('social onCreated: ' . $e->getMessage());
        }
    }

    public const NO_PHOTO_MESSAGE = 'Instagram posts need a photo. Add an image to this offer or event, or to your site cover, then post again.';

    /** INSERT IGNORE on (site, source) keeps auto-posts idempotent. Instagram posts without a photo are recorded as failed. */
    public static function enqueue(array $site, string $feature, ?int $sourceId, string $message): void
    {
        $link = self::linkFor($site, $feature, $sourceId);
        $noPhoto = self::isInstagram() && $link === '';
        DB::query(
            'INSERT IGNORE INTO social_posts (site_id, source_feature, source_id, message, link, status, last_error, next_attempt_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ' . ($noPhoto ? 'NULL' : 'UTC_TIMESTAMP()') . ')',
            [$site['id'], $feature, $sourceId, mb_substr($message, 0, self::MAX_MESSAGE), $link,
                $noPhoto ? 'failed' : 'queued', $noPhoto ? self::NO_PHOTO_MESSAGE : null]
        );
    }

    public static function queueManual(array $site, string $message): void
    {
        $message = trim($message);
        if ($message === '' || mb_strlen($message) > self::MAX_MESSAGE) {
            throw new RuntimeException('Write a message of up to ' . self::MAX_MESSAGE . ' characters.');
        }
        if (!self::connection($site)) {
            throw new RuntimeException('Connect a Facebook Page first.');
        }
        $link = self::linkFor($site, 'manual', null);
        if (self::isInstagram() && $link === '') {
            throw new RuntimeException(self::NO_PHOTO_MESSAGE);
        }
        DB::insert('social_posts', [
            'site_id' => $site['id'], 'source_feature' => 'manual', 'source_id' => null,
            'message' => $message, 'link' => $link,
            'status' => 'queued', 'next_attempt_at' => now_sql(),
        ]);
    }

    private static function isInstagram(): bool
    {
        return strtolower((string)env('SOCIAL_DRIVER', 'log')) === 'instagram_graph';
    }

    /**
     * The link sent with each post. Facebook and the log driver keep the site URL. Instagram needs a public
     * https JPEG (the poster interface has no image parameter), so it gets the item's image, else the site cover.
     * Returns '' when no usable photo exists.
     */
    public static function linkFor(array $site, string $feature, ?int $sourceId): string
    {
        if (!self::isInstagram()) {
            return mb_substr(Sites::publicUrl($site), 0, 255);
        }
        $mediaId = 0;
        if ($sourceId && $feature === 'offers') {
            $mediaId = (int)DB::value('SELECT media_id FROM offers WHERE id = ? AND site_id = ?', [$sourceId, $site['id']]);
        } elseif ($sourceId && $feature === 'events') {
            $mediaId = (int)DB::value('SELECT banner_media_id FROM events WHERE id = ? AND site_id = ?', [$sourceId, $site['id']]);
        }
        $mediaId = $mediaId ?: (int)($site['cover_media_id'] ?? 0);
        if ($mediaId <= 0) {
            return '';
        }
        $media = DB::one('SELECT path, mime FROM media WHERE id = ?', [$mediaId]);
        if (!$media) {
            return '';
        }
        $rel = $media['mime'] === 'image/jpeg' ? (string)$media['path'] : self::jpegCopy($mediaId, (string)$media['path']);
        if ($rel === null) {
            return '';
        }
        $url = self::publicUploadUrl($rel);
        return \App\Services\Social\InstagramGraphPoster::validImageUrl($url) ? mb_substr($url, 0, 255) : '';
    }

    private static function publicUploadUrl(string $rel): string
    {
        $cdn = rtrim((string)env('MEDIA_CDN_URL', ''), '/');
        return ($cdn !== '' ? $cdn : rtrim(app_url(''), '/')) . '/uploads/' . ltrim($rel, '/');
    }

    /** Instagram accepts JPEG only. Re-encode a WebP/PNG media file once into uploads/social/ and reuse it. */
    private static function jpegCopy(int $mediaId, string $path): ?string
    {
        $rel = 'social/' . $mediaId . '.jpg';
        $dest = PUBLIC_PATH . '/uploads/' . $rel;
        if (is_file($dest)) {
            return $rel;
        }
        $src = PUBLIC_PATH . '/uploads/' . ltrim($path, '/');
        if (!is_file($src) || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $im = @imagecreatefromstring((string)file_get_contents($src));
        if ($im === false) {
            return null;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $flat = imagecreatetruecolor($w, $h);
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255)); // flatten transparency onto white
        imagecopy($flat, $im, 0, 0, 0, 0, $w, $h);
        if (!is_dir(dirname($dest))) {
            @mkdir(dirname($dest), 0775, true);
        }
        $ok = imagejpeg($flat, $dest, 90);
        imagedestroy($im);
        imagedestroy($flat);
        return $ok ? $rel : null;
    }

    public static function cancel(array $site, int $postId): void
    {
        DB::query("UPDATE social_posts SET status = 'cancelled' WHERE id = ? AND site_id = ? AND status = 'queued'", [$postId, $site['id']]);
    }

    public static function retry(array $site, int $postId): void
    {
        DB::query("UPDATE social_posts SET status = 'queued', attempts = 0, next_attempt_at = UTC_TIMESTAMP(), last_error = NULL WHERE id = ? AND site_id = ? AND status = 'failed'", [$postId, $site['id']]);
    }

    public static function recent(array $site, int $limit = 50): array
    {
        return DB::all('SELECT id, source_feature, message, status, attempts, last_error, created_at, sent_at, next_attempt_at
                          FROM social_posts WHERE site_id = ? ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)), [$site['id']]);
    }

    // ---------------------------------------------------------------- delivery (cron)

    /** Deliver due posts. Returns one human-readable line per post for the cron log. */
    public static function cron(int $batch = 100): array
    {
        $lines = [];
        $due = DB::all(
            "SELECT * FROM social_posts WHERE status = 'queued' AND (next_attempt_at IS NULL OR next_attempt_at <= UTC_TIMESTAMP())
              ORDER BY id LIMIT " . max(1, min(500, $batch))
        );
        $sites = [];
        $poster = self::driver();
        foreach ($due as $post) {
            $sid = (int)$post['site_id'];
            if (!array_key_exists($sid, $sites)) {
                $sites[$sid] = DB::one('SELECT * FROM sites WHERE id = ? AND deleted_at IS NULL', [$sid]);
                if ($sites[$sid]) {
                    $sites[$sid]['_sent_today'] = (int)DB::value(
                        "SELECT COUNT(*) FROM social_posts WHERE site_id = ? AND status IN ('sent','simulated') AND sent_at >= UTC_DATE()",
                        [$sid]
                    );
                }
            }
            $site = $sites[$sid];
            $id = (int)$post['id'];
            if (!$site || $site['status'] !== 'published') {
                DB::update('social_posts', ['status' => 'cancelled', 'last_error' => 'Page is not published'], ['id' => $id]);
                $lines[] = "post #$id: cancelled (page not published)";
                continue;
            }
            if (!Entitlements::can($site, self::FEATURE)) {
                DB::update('social_posts', ['status' => 'cancelled', 'last_error' => 'Auto-post is not on your plan'], ['id' => $id]);
                $lines[] = "post #$id: cancelled (feature off)";
                continue;
            }
            $cap = (int)Entitlements::limit($site, self::FEATURE, 'posts_per_day', 0);
            if (!self::capDecision($cap, $site['_sent_today'])) {
                $lines[] = "post #$id: deferred (daily cap $cap reached)";
                continue;
            }
            $conn = DB::one('SELECT * FROM social_connections WHERE site_id = ?', [$sid]);
            $token = $conn ? Vault::decrypt($conn['token_enc'] ?? '') : null;
            if (!$conn || $token === null) {
                DB::update('social_posts', ['status' => 'cancelled', 'last_error' => 'Page not connected'], ['id' => $id]);
                $lines[] = "post #$id: cancelled (no usable connection)";
                continue;
            }
            $attempts = (int)$post['attempts'] + 1;
            try {
                $res = $poster->post((string)$conn['page_id'], $token, (string)$post['message'], (string)$post['link']);
                DB::update('social_posts', [
                    'status' => $res['status'], 'external_id' => $res['external_id'], 'sent_at' => now_sql(),
                    'attempts' => $attempts, 'last_error' => null,
                ], ['id' => $id]);
                $sites[$sid]['_sent_today']++;
                DB::update('social_connections', ['status' => 'connected', 'last_error' => null], ['site_id' => $sid]);
                $lines[] = "post #$id: {$res['status']}";
            } catch (PosterException $e) {
                $give = $e->retryable() && $attempts < self::MAX_ATTEMPTS;
                $data = ['attempts' => $attempts, 'last_error' => mb_substr($e->getMessage(), 0, 250)];
                if ($give) {
                    $delay = self::retryDelaySeconds($attempts);
                    $data['next_attempt_at'] = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify("+$delay seconds")->format('Y-m-d H:i:s');
                    $lines[] = "post #$id: retry in {$delay}s (" . $e->getMessage() . ')';
                } else {
                    $data['status'] = 'failed';
                    $lines[] = "post #$id: failed (" . $e->getMessage() . ')';
                    if (!$e->retryable()) {
                        DB::update('social_connections', ['status' => 'error', 'last_error' => $data['last_error']], ['site_id' => $sid]);
                    }
                }
                DB::update('social_posts', $data, ['id' => $id]);
            }
        }
        return $lines;
    }
}
