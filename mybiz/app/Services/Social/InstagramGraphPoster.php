<?php
declare(strict_types=1);

namespace App\Services\Social;

/**
 * Instagram Business posting via the Graph API container flow:
 *   1. POST /{ig-user-id}/media          (image_url + caption) -> creation id
 *   2. GET  /{creation-id}?fields=status_code until FINISHED
 *   3. POST /{ig-user-id}/media_publish  (creation_id)         -> media id
 *
 * Contract: the Poster interface has no image parameter, so $link must be a public https URL to a JPEG.
 * Posts without a JPEG are refused as non-retryable. Requires an Instagram professional account linked to a
 * Facebook Page and a token with instagram_content_publish. Not tested against the live API.
 */
final class InstagramGraphPoster implements Poster
{
    public function key(): string
    {
        return 'instagram_graph';
    }

    private static function version(): string
    {
        $v = (string)env('FB_GRAPH_VERSION', 'v21.0');
        return preg_match('/^v\d+\.\d+$/', $v) ? $v : 'v21.0';
    }

    /** Test seam: callable(string $method, string $url, ?array $form, ?string $bearer): array */
    public static $transport = null;

    public static function validImageUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        return (bool)preg_match('/\.jpe?g$/i', (string)($parts['path'] ?? ''));
    }

    /**
     * Request plan for a publish, without sending anything. Used by tests and for dry runs.
     * @return list<array{method:string,path:string,fields:array}>
     */
    public static function requestPlan(string $igUserId, string $message, string $imageUrl): array
    {
        if (!self::validImageUrl($imageUrl)) {
            throw new PosterException('Instagram posts need a public https JPEG image.', false);
        }
        $id = rawurlencode($igUserId);
        return [
            ['method' => 'POST', 'path' => "/$id/media", 'fields' => ['image_url' => $imageUrl, 'caption' => mb_substr($message, 0, 2200)]],
            ['method' => 'GET', 'path' => '/{creation_id}', 'fields' => ['fields' => 'status_code']],
            ['method' => 'POST', 'path' => "/$id/media_publish", 'fields' => ['creation_id' => '{creation_id}']],
        ];
    }

    public function post(string $pageId, string $token, string $message, string $link): array
    {
        if (!self::validImageUrl($link)) {
            throw new PosterException('Instagram posts need a public https JPEG image.', false);
        }
        $id = rawurlencode($pageId);
        $create = $this->call('POST', "/$id/media", ['image_url' => $link, 'caption' => mb_substr($message, 0, 2200), 'access_token' => $token]);
        $creation = (string)($create['id'] ?? '');
        if ($creation === '') {
            throw new PosterException('Instagram did not return a media container.', true);
        }
        $status = $this->call('GET', '/' . rawurlencode($creation) . '?' . http_build_query(['fields' => 'status_code']), null, $token);
        $code = (string)($status['status_code'] ?? '');
        if ($code === 'ERROR' || $code === 'EXPIRED') {
            throw new PosterException('Instagram could not process the image.', false);
        }
        if ($code !== 'FINISHED') {
            // Not ready yet: the cron retries later with back-off.
            throw new PosterException('Instagram is still processing the image.', true);
        }
        $pub = $this->call('POST', "/$id/media_publish", ['creation_id' => $creation, 'access_token' => $token]);
        return ['status' => 'sent', 'external_id' => (string)($pub['id'] ?? '') ?: null];
    }

    public function checkConnection(string $pageId, string $token): string
    {
        $res = $this->call('GET', '/' . rawurlencode($pageId) . '?' . http_build_query(['fields' => 'username']), null, $token);
        return mb_substr('@' . ltrim((string)($res['username'] ?? 'instagram'), '@'), 0, 120);
    }

    /**
     * Token placement: POST sends it in the form body; GET sends it as a Bearer header.
     * It never appears in a URL, so it cannot reach access logs.
     * @throws PosterException
     */
    private function call(string $method, string $pathAndQuery, ?array $form = null, ?string $bearer = null): array
    {
        $url = 'https://graph.facebook.com/' . self::version() . $pathAndQuery;
        if (self::$transport !== null) {
            $res = (self::$transport)($method, $url, $form, $bearer);
            return $this->decode($res['code'], $res['body']);
        }
        $ch = curl_init($url);
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 20];
        if ($bearer !== null) {
            $opts[CURLOPT_HTTPHEADER] = ['Authorization: Bearer ' . $bearer];
        }
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($form ?? []);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($raw === false) {
            throw new PosterException('Instagram could not be reached.', true);
        }
        return $this->decode($code, (string)$raw);
    }

    private function decode(int $code, string $raw): array
    {
        $data = json_decode($raw, true);
        if ($code >= 200 && $code < 300 && is_array($data)) {
            return $data;
        }
        $err = is_array($data) ? ($data['error'] ?? []) : [];
        $fbCode = (int)($err['code'] ?? 0);
        $msg = mb_substr((string)($err['message'] ?? "HTTP $code"), 0, 180);
        // 190 invalid token, 10/200 permissions: retrying will not help. 4/17/32/613 are rate limits: retry.
        $retryable = !in_array($fbCode, [190, 200, 10], true) && ($code === 429 || $code >= 500 || $code === 0 || in_array($fbCode, [4, 17, 32, 613], true));
        throw new PosterException('Instagram: ' . $msg, $retryable);
    }
}
