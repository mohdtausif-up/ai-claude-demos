<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Services\Entitlements;
use App\Services\RateLimit;
use App\Services\Visitor;
use App\Services\VisitorReferrals;
use App\Services\WebPush;

/**
 * Visitor-facing growth pages and endpoints: referral codes (G11) and push opt-in (V06).
 * Endpoints are anonymous, same-origin checked and rate limited; nothing here sets a cookie unless a visitor
 * asks for a code or redeems one (the existing anonymous visitor cookie is reused).
 */
final class GrowthPublicController
{
    /** GET /{slug}/refer — share your code, or enter a friend's code. */
    public function refer(string $slug): void
    {
        $site = $this->pageSite($slug);
        $program = VisitorReferrals::program((int)$site['id']);
        $enabled = $program['enabled'] && Entitlements::can($site, 'visitor_referrals');
        render('site/refer', [
            'title' => 'Refer a friend — ' . $site['name'],
            'site' => $site,
            'enabled' => $enabled,
            'reward' => $program['reward_text'],
            'requireSignIn' => $program['require_sign_in'],
            'prefill' => preg_replace('/[^A-Za-z0-9]/', '', strtoupper((string)($_GET['code'] ?? ''))) ?: '',
            'signInUrl' => '/auth/visitor/start',
        ], 'layouts/plain');
    }

    /** GET /{slug}/alerts — opt in to device notifications for new offers and events. */
    public function alerts(string $slug): void
    {
        $site = $this->pageSite($slug);
        $on = Entitlements::can($site, 'web_push') && WebPush::enabled();
        render('site/alerts', [
            'title' => 'Get alerts — ' . $site['name'],
            'site' => $site,
            'enabled' => $on,
            'publicKey' => WebPush::publicKey(),
        ], 'layouts/plain');
    }

    /** POST /api/public/{slug}/referral/code */
    public function referralCode(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'visitor_referrals') || !VisitorReferrals::program((int)$site['id'])['enabled']) {
            json_response(['error' => 'Referrals are not available here.'], 403);
        }
        if (!RateLimit::hit('vref-code:' . ip_hash(), 30, 3600)) {
            json_response(['error' => 'Too many requests. Please try later.'], 429);
        }
        $code = VisitorReferrals::codeFor($site, Visitor::current(true));
        json_response(['ok' => true, 'code' => $code, 'share_url' => rtrim(\App\Services\Sites::publicUrl($site), '/') . '/refer?code=' . $code]);
    }

    /** POST /api/public/{slug}/referral/redeem  body: {code} */
    public function redeem(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'visitor_referrals')) {
            json_response(['error' => 'Referrals are not available here.'], 403);
        }
        if (!RateLimit::hit('vref-redeem:' . ip_hash(), 10, 3600)) {
            json_response(['error' => 'Too many attempts. Please try later.'], 429);
        }
        $in = input();
        try {
            $reward = VisitorReferrals::redeem($site, (string)($in['code'] ?? ''), Visitor::current(true), ip_hash());
        } catch (\RuntimeException $e) {
            $needsSignIn = str_contains($e->getMessage(), 'Sign in');
            json_response(['error' => $e->getMessage(), 'sign_in' => $needsSignIn], 422);
        }
        json_response(['ok' => true, 'reward' => $reward, 'message' => 'Enjoy: ' . $reward]);
    }

    /** POST /api/public/{slug}/push/subscribe  body: PushSubscription JSON */
    public function pushSubscribe(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'web_push') || !WebPush::enabled()) {
            json_response(['error' => 'Alerts are not available here.'], 403);
        }
        if (!RateLimit::hit('push-sub:' . ip_hash(), 20, 3600)) {
            json_response(['error' => 'Too many requests. Please try later.'], 429);
        }
        try {
            WebPush::subscribe($site, Visitor::current(false), input());
        } catch (\RuntimeException $e) {
            json_response(['error' => $e->getMessage()], 422);
        }
        json_response(['ok' => true, 'message' => 'You will get alerts from ' . $site['name'] . '.']);
    }

    /** POST /api/public/{slug}/push/unsubscribe  body: {endpoint} */
    public function pushUnsubscribe(string $slug): void
    {
        $site = $this->site($slug);
        WebPush::unsubscribe($site, (string)(input()['endpoint'] ?? ''));
        json_response(['ok' => true, 'message' => 'Alerts turned off.']);
    }

    /** Published, owner-active site for a visitor page. */
    private function pageSite(string $slug): array
    {
        $site = DB::one(
            "SELECT s.* FROM sites s JOIN users u ON u.id = s.user_id
              WHERE s.slug = ? AND s.status = 'published' AND s.deleted_at IS NULL AND u.status = 'active' AND u.deleted_at IS NULL",
            [strtolower($slug)]
        );
        if (!$site) {
            not_found('This page does not exist.');
        }
        return $site;
    }

    /** Published site for an API call, with the same-origin check used by PublicApiController. */
    private function site(string $slug): array
    {
        $site = $this->pageSite($slug);
        $origin = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
        $oh = strtolower((string)parse_url($origin, PHP_URL_HOST));
        if ($origin !== '' && $oh !== parse_url(app_url(), PHP_URL_HOST)
            && !DB::value("SELECT 1 FROM domains WHERE hostname = ? AND site_id = ? AND status = 'active'", [$oh, $site['id']])) {
            json_response(['error' => 'Cross-site request rejected.'], 403);
        }
        return $site;
    }
}
