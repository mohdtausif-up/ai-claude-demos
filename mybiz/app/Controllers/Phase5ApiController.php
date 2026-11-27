<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Session;
use App\Services\ApiKeys;
use App\Services\Auth;
use App\Services\Entitlements;
use App\Services\Sites;
use App\Services\Webhooks;

/** Owner pages for API keys and webhooks (M15), plus the public developer docs (/docs/api). */
final class Phase5ApiController
{
    /** Owner-level only: keys and signing secrets are never granted to staff roles. */
    private function siteFor(string $id): array
    {
        $user = Auth::requireOwner();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Csrf::check();
        }
        return [$user, Sites::forOwner($id, $user, 'owner')];
    }

    private function back(string $id): never
    {
        redirect('/dashboard/sites/' . (int)$id . '/api');
    }

    private function requirePlan(array $site): void
    {
        if (!Entitlements::can($site, 'api_access')) {
            Session::flash('notice', 'The public API and webhooks are part of the Business plan.');
            $this->back((string)$site['id']);
        }
    }

    public function index(string $id): void
    {
        [$user, $site] = $this->siteFor($id);
        render('dashboard/api', [
            'title' => 'API & webhooks · ' . $site['name'],
            'user' => $user,
            'site' => $site,
            'allowed' => Entitlements::can($site, 'api_access'),
            'scopes' => ApiKeys::SCOPES,
            'events' => Webhooks::EVENTS,
            'keys' => ApiKeys::forSite((int)$site['id']),
            'hooks' => Webhooks::forSite((int)$site['id']),
            'deliveries' => Webhooks::deliveries((int)$site['id'], 50),
            'newToken' => Session::flash('new_token'),
            'newSecret' => Session::flash('new_secret'),
            'notice' => Session::flash('notice'),
            'baseUrl' => app_url('/v1'),
            'maxKeys' => ApiKeys::MAX_KEYS_PER_SITE,
            'maxHooks' => Webhooks::MAX_ENDPOINTS_PER_SITE,
        ], 'layouts/dashboard');
    }

    public function createKey(string $id): void
    {
        [$user, $site] = $this->siteFor($id);
        $this->requirePlan($site);
        if (ApiKeys::activeCount((int)$site['id']) >= ApiKeys::MAX_KEYS_PER_SITE) {
            Session::flash('notice', 'You can have up to ' . ApiKeys::MAX_KEYS_PER_SITE . ' active API keys. Revoke one first.');
            $this->back($id);
        }
        $in = input();
        $scopes = is_array($in['scopes'] ?? null) ? array_map('strval', $in['scopes']) : [];
        try {
            $key = ApiKeys::create((int)$site['id'], str_in($in, 'name', 80), $scopes, (int)$user['id']);
        } catch (\InvalidArgumentException $e) {
            Session::flash('notice', $e->getMessage());
            $this->back($id);
        }
        Session::flash('new_token', $key['token']); // shown once; only the hash is stored
        Session::flash('notice', 'API key created. Copy it now — it will not be shown again.');
        $this->back($id);
    }

    public function revokeKey(string $id, string $keyId): void
    {
        [, $site] = $this->siteFor($id);
        Session::flash('notice', ApiKeys::revoke((int)$site['id'], (int)$keyId)
            ? 'API key revoked. Webhooks created with it were paused.'
            : 'That key was not found or is already revoked.');
        $this->back($id);
    }

    public function createHook(string $id): void
    {
        [, $site] = $this->siteFor($id);
        $this->requirePlan($site);
        $in = input();
        $events = is_array($in['events'] ?? null) ? array_map('strval', $in['events']) : [];
        try {
            $hook = Webhooks::create((int)$site['id'], str_in($in, 'url', 500), $events, null);
        } catch (\InvalidArgumentException $e) {
            Session::flash('notice', $e->getMessage());
            $this->back($id);
        }
        Session::flash('new_secret', $hook['secret']); // shown once
        Session::flash('notice', 'Webhook added. Copy the signing secret now — it will not be shown again.');
        $this->back($id);
    }

    public function toggleHook(string $id, string $hookId): void
    {
        [, $site] = $this->siteFor($id);
        $active = (string)(input()['active'] ?? '') === '1';
        Webhooks::setStatus((int)$site['id'], (int)$hookId, $active);
        Session::flash('notice', $active ? 'Webhook resumed.' : 'Webhook paused.');
        $this->back($id);
    }

    public function rotateHook(string $id, string $hookId): void
    {
        [, $site] = $this->siteFor($id);
        $secret = Webhooks::rotateSecret((int)$site['id'], (int)$hookId);
        if ($secret !== null) {
            Session::flash('new_secret', $secret);
            Session::flash('notice', 'Signing secret rotated. Update your receiver now — the old secret stops working immediately.');
        } else {
            Session::flash('notice', 'Webhook not found.');
        }
        $this->back($id);
    }

    public function deleteHook(string $id, string $hookId): void
    {
        [, $site] = $this->siteFor($id);
        Session::flash('notice', Webhooks::delete((int)$site['id'], (int)$hookId) ? 'Webhook removed.' : 'Webhook not found.');
        $this->back($id);
    }

    public function testHook(string $id, string $hookId): void
    {
        [, $site] = $this->siteFor($id);
        $res = Webhooks::sendTest($site, (int)$hookId);
        Session::flash('notice', $res['ok']
            ? 'Test delivered — your server responded with HTTP ' . $res['code'] . '.'
            : 'Test failed: ' . ($res['error'] ?? 'unknown error') . '. Check the URL and that it accepts POST requests over https.');
        $this->back($id);
    }

    /** GET /docs/api — public developer documentation. */
    public function docs(): void
    {
        $sample = ['id' => 1, 'name' => 'Example Cafe', 'slug' => 'example-cafe'];
        render('docs/api', [
            'title' => 'API & webhooks — developer docs',
            'base' => app_url('/v1'),
            'scopes' => ApiKeys::SCOPES,
            'events' => Webhooks::EVENTS,
            'retry' => Webhooks::RETRY_DELAYS,
            'samples' => array_combine(array_keys(Webhooks::EVENTS), array_map(
                fn($e) => Webhooks::samplePayload($sample, $e),
                array_keys(Webhooks::EVENTS)
            )),
            'signatureExample' => 'BizPage-Signature: t=1767225600,v1=<hex>',
        ], 'layouts/marketing');
    }
}
