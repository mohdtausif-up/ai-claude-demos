<?php
declare(strict_types=1);

namespace App\Services;

/** Safe third-party embeds: only whitelisted providers, built from parsed IDs — never raw user HTML. */
final class Embeds
{
    /** @return ?array{provider:string,id:string,embed:string,thumb:string} */
    public static function video(string $url): ?array
    {
        $u = parse_url(trim($url));
        $host = strtolower(preg_replace('/^(www\.|m\.)/', '', $u['host'] ?? ''));
        $path = $u['path'] ?? '';
        parse_str($u['query'] ?? '', $q);
        $yt = null;
        if ($host === 'youtu.be') {
            $yt = trim($path, '/');
        } elseif (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
            $yt = $q['v'] ?? (preg_match('#^/(embed|shorts|live)/([^/?]+)#', $path, $m) ? $m[2] : null);
        }
        if ($yt && preg_match('/^[A-Za-z0-9_-]{11}$/', $yt)) {
            return ['provider' => 'youtube', 'id' => $yt,
                'embed' => 'https://www.youtube-nocookie.com/embed/' . $yt . '?autoplay=1&rel=0',
                'thumb' => 'https://i.ytimg.com/vi/' . $yt . '/hqdefault.jpg'];
        }
        if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true) && preg_match('#/(?:video/)?(\d{6,12})#', $path, $m)) {
            return ['provider' => 'vimeo', 'id' => $m[1], 'embed' => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1', 'thumb' => ''];
        }
        return null;
    }

    /** Instagram post / reel permalink → embed iframe URL. */
    public static function instagram(string $url): ?string
    {
        $u = parse_url(trim($url));
        $host = strtolower(preg_replace('/^www\./', '', $u['host'] ?? ''));
        if ($host === 'instagram.com' && preg_match('#^/(p|reel)/([A-Za-z0-9_-]{5,40})#', $u['path'] ?? '', $m)) {
            return 'https://www.instagram.com/' . $m[1] . '/' . $m[2] . '/embed';
        }
        return null;
    }

    /** Facebook Page timeline plugin URL. */
    public static function facebookPage(string $url): ?string
    {
        $u = parse_url(trim($url));
        $host = strtolower(preg_replace('/^(www\.|m\.)/', '', $u['host'] ?? ''));
        if (!in_array($host, ['facebook.com', 'fb.com'], true) || trim($u['path'] ?? '', '/') === '') {
            return null;
        }
        $page = 'https://www.facebook.com/' . trim($u['path'], '/');
        return 'https://www.facebook.com/plugins/page.php?' . http_build_query([
            'href' => $page, 'tabs' => 'timeline', 'width' => 500, 'height' => 600, 'small_header' => 'true', 'hide_cover' => 'false',
        ]);
    }
}
