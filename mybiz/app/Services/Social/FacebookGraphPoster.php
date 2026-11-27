<?php
declare(strict_types=1);

namespace App\Services\Social;

/**
 * Facebook Page feed posts via the Graph API (POST /{page-id}/feed).
 * The Page access token is sent in the form body, never in the URL, so it cannot end up in access logs.
 * Requires a Page token with pages_manage_posts. Instagram is not covered by this driver.
 */
final class FacebookGraphPoster implements Poster
{
    public function key(): string
    {
        return 'facebook_graph';
    }

    private function version(): string
    {
        $v = (string)env('FB_GRAPH_VERSION', 'v21.0');
        return preg_match('/^v\d+\.\d+$/', $v) ? $v : 'v21.0';
    }

    public function post(string $pageId, string $token, string $message, string $link): array
    {
        $fields = ['message' => $message, 'access_token' => $token];
        if ($link !== '') {
            $fields['link'] = $link;
        }
        $res = $this->call('POST', '/' . rawurlencode($pageId) . '/feed', $fields);
        return ['status' => 'sent', 'external_id' => (string)($res['id'] ?? '') ?: null];
    }

    public function checkConnection(string $pageId, string $token): string
    {
        $res = $this->call('GET', '/' . rawurlencode($pageId) . '?' . http_build_query(['fields' => 'name']), null, $token);
        return mb_substr((string)($res['name'] ?? 'Facebook Page'), 0, 120);
    }

    /** @return array decoded JSON @throws PosterException */
    private function call(string $method, string $pathAndQuery, ?array $form, ?string $bearer = null): array
    {
        $ch = curl_init('https://graph.facebook.com/' . $this->version() . $pathAndQuery);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 15,
        ];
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
            throw new PosterException('Facebook could not be reached.', true);
        }
        $data = json_decode((string)$raw, true);
        if ($code >= 200 && $code < 300 && is_array($data)) {
            return $data;
        }
        $err = is_array($data) ? ($data['error'] ?? []) : [];
        $fbCode = (int)($err['code'] ?? 0);
        $msg = mb_substr((string)($err['message'] ?? "HTTP $code"), 0, 180);
        // 190 = invalid/expired token, 200/10 = permission problems: retrying will not help.
        $retryable = !in_array($fbCode, [190, 200, 10], true) && ($code === 429 || $code >= 500 || $code === 0);
        throw new PosterException('Facebook: ' . $msg, $retryable);
    }
}
