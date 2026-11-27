<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Services\Auth;
use App\Services\Entitlements;
use App\Services\Social\PosterException;
use App\Services\Social\SocialPoster;
use App\Services\Sites;
use RuntimeException;

/** G18 social auto-post — owner page and JSON API. Connecting a Page token needs the site owner role. */
final class SocialController
{
    private function guard(string $id, string $need): array
    {
        $user = Auth::requireOwner();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Csrf::check();
        }
        return [$user, Sites::forOwner($id, $user, $need)];
    }

    private function requireFeature(array $site): void
    {
        $st = Entitlements::status($site, SocialPoster::FEATURE);
        if ($st !== 'on') {
            json_response(['error' => $st === 'locked'
                ? 'Social auto-post is part of the Business plan. Contact us to unlock it.'
                : 'Social auto-post is turned off for your account.', 'locked' => true], 403);
        }
    }

    /** GET /dashboard/sites/{id}/social */
    public function page(string $id): void
    {
        [$user, $site] = $this->guard($id, 'view');
        render('dashboard/social', [
            'title' => 'Social posting · ' . $site['name'],
            'user' => $user,
            'site' => $site,
            'status' => Entitlements::status($site, SocialPoster::FEATURE),
            'cap' => (int)Entitlements::limit($site, SocialPoster::FEATURE, 'posts_per_day', 0),
            'config' => SocialPoster::config($site),
            'connection' => SocialPoster::connection($site),
            'posts' => SocialPoster::recent($site),
            'driver' => SocialPoster::driver()->key(),
            'canEdit' => in_array('edit', Sites::ROLE_CAN[$site['_role']] ?? [], true),
            'isOwner' => $site['_role'] === 'owner',
        ], 'layouts/dashboard');
    }

    /** POST /api/sites/{id}/social/connect  {page_id, token} */
    public function connect(string $id): void
    {
        [, $site] = $this->guard($id, 'owner');
        $this->requireFeature($site);
        $in = input();
        try {
            $res = SocialPoster::connect($site, trim((string)($in['page_id'] ?? '')), trim((string)($in['token'] ?? '')));
        } catch (PosterException $e) {
            json_response(['error' => 'Could not connect: ' . $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            json_response(['error' => $e->getMessage()], 422);
        }
        json_response(['ok' => true, 'message' => 'Connected to ' . $res['page_name'] . '.']);
    }

    /** POST /api/sites/{id}/social/disconnect */
    public function disconnect(string $id): void
    {
        [, $site] = $this->guard($id, 'owner');
        SocialPoster::disconnect($site);
        json_response(['ok' => true, 'message' => 'Page disconnected. Waiting posts were cancelled.']);
    }

    /** POST /api/sites/{id}/social/settings  {enabled, include: ["offers","events"]} */
    public function settings(string $id): void
    {
        [, $site] = $this->guard($id, 'edit');
        $this->requireFeature($site);
        $in = input();
        $enabled = !empty($in['enabled']) && $in['enabled'] !== 'false';
        $include = array_map('strval', (array)($in['include'] ?? []));
        SocialPoster::saveConfig($site, $enabled, $include);
        json_response(['ok' => true, 'message' => 'Saved']);
    }

    /** POST /api/sites/{id}/social/posts  {message} — post on demand. */
    public function post(string $id): void
    {
        [, $site] = $this->guard($id, 'edit');
        $this->requireFeature($site);
        try {
            SocialPoster::queueManual($site, (string)(input()['message'] ?? ''));
        } catch (RuntimeException $e) {
            json_response(['error' => $e->getMessage()], 422);
        }
        json_response(['ok' => true, 'message' => 'Queued. It will go out shortly.']);
    }

    /** POST /api/sites/{id}/social/posts/{postId}/cancel */
    public function cancel(string $id, string $postId): void
    {
        [, $site] = $this->guard($id, 'edit');
        SocialPoster::cancel($site, (int)$postId);
        json_response(['ok' => true, 'message' => 'Cancelled']);
    }

    /** POST /api/sites/{id}/social/posts/{postId}/retry */
    public function retry(string $id, string $postId): void
    {
        [, $site] = $this->guard($id, 'edit');
        $this->requireFeature($site);
        SocialPoster::retry($site, (int)$postId);
        json_response(['ok' => true, 'message' => 'Queued for another attempt']);
    }
}
