<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\Session;
use App\Services\Auth;
use App\Services\Entitlements;
use App\Services\Experiments;
use App\Services\Sites;
use App\Services\Sponsorships;
use App\Services\VisitorReferrals;
use App\Services\WebPush;
use RuntimeException;

/** Owner screens for the Phase 5 growth tools: hero A/B test, visitor referrals, push alerts, sponsored slot. */
final class GrowthOwnerController
{
    public function index(string $id): void
    {
        $user = Auth::requireOwner();
        $site = Sites::forOwner($id, $user);
        $ent = Entitlements::forSite($site);
        $running = Experiments::runningForSite((int)$site['id']);

        render('dashboard/growth', [
            'title' => 'Growth tools — ' . $site['name'],
            'user' => $user,
            'site' => $site,
            'canEdit' => Sites::can($site, 'edit'),
            'entitlements' => [
                'ab_test' => ($ent['ab_test']['status'] ?? '') === 'on',
                'visitor_referrals' => ($ent['visitor_referrals']['status'] ?? '') === 'on',
                'web_push' => ($ent['web_push']['status'] ?? '') === 'on',
                'sponsored_listing' => ($ent['sponsored_listing']['status'] ?? '') === 'on',
            ],
            'experiment' => $running,
            'experimentStats' => $running ? Experiments::stats($running) : null,
            'pastExperiments' => DB::all("SELECT * FROM experiments WHERE site_id = ? AND status = 'ended' ORDER BY id DESC LIMIT 5", [$site['id']]),
            'media' => DB::all("SELECT id, path FROM media WHERE user_id = ? AND mime LIKE 'image/%' ORDER BY id DESC LIMIT 60", [$site['user_id']]),
            'referrals' => VisitorReferrals::summary((int)$site['id']),
            'pushEnabled' => WebPush::enabled(),
            'pushPublicKey' => WebPush::publicKey(),
            'pushSubscribers' => (int)DB::value("SELECT COUNT(*) FROM push_subscriptions WHERE site_id = ? AND status = 'active'", [$site['id']]),
            'pushSentToday' => WebPush::usedToday((int)$site['id']),
            'pushLimit' => (int)Entitlements::limit($site, 'web_push', 'daily_sends', 1),
            'publicUrl' => rtrim(Sites::publicUrl($site), '/'),
            'pushCampaigns' => DB::all('SELECT * FROM push_campaigns WHERE site_id = ? ORDER BY id DESC LIMIT 5', [$site['id']]),
            'sponsorships' => DB::all('SELECT * FROM sponsorships WHERE site_id = ? ORDER BY starts_at DESC LIMIT 10', [$site['id']]),
            'sponsorPrice' => Sponsorships::priceMinorPerMonth(),
            'sponsorCurrency' => Sponsorships::currency(),
            'notice' => Session::flash('growth_notice'),
            'error' => Session::flash('growth_error'),
        ], 'layouts/dashboard');
    }

    public function startExperiment(string $id): void
    {
        [$user, $site] = $this->guard($id);
        $this->run($site, fn() => Experiments::start($site, $user, input()), 'Test started. Visitors will see version A or B from now on.');
    }

    public function finishExperiment(string $id, string $expId): void
    {
        [$user, $site] = $this->guard($id);
        $winner = (string)($_POST['winner'] ?? '');
        $winner = in_array($winner, ['A', 'B'], true) ? $winner : null;
        $this->run($site, fn() => Experiments::finish($site, $user, (int)$expId, $winner), 'Test ended.');
    }

    public function saveReferrals(string $id): void
    {
        [$user, $site] = $this->guard($id);
        $this->run($site, fn() => VisitorReferrals::saveProgram($site, $user, input()), 'Referral settings saved.');
    }

    public function sendPush(string $id): void
    {
        [$user, $site] = $this->guard($id);
        $in = input();
        $this->run($site, function () use ($site, $user, $in): void {
            $r = WebPush::campaign($site, $user, (string)($in['title'] ?? ''), (string)($in['body'] ?? ''), (string)($in['url'] ?? ''));
            Session::flash('growth_notice', "Alert sent to {$r['delivered']} of {$r['recipients']} subscribers.");
        }, null);
    }

    public function requestSponsorship(string $id): void
    {
        [$user, $site] = $this->guard($id);
        $in = input();
        $this->run($site, fn() => Sponsorships::request($site, $user, (string)($in['starts_at'] ?? ''), (string)($in['ends_at'] ?? '')),
            'Request sent. BizPage will confirm the Sponsored dates once payment is arranged.');
    }

    public function cancelSponsorship(string $id, string $spId): void
    {
        [, $site] = $this->guard($id);
        $this->run($site, fn() => Sponsorships::cancel($site, (int)$spId), 'Request cancelled.');
    }

    /** Owner-only actions need edit rights on the site (editors and owners; not viewers or moderators). */
    private function guard(string $id): array
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $site = Sites::forOwner($id, $user, 'edit');
        return [$user, $site];
    }

    /** Runs an action, flashing success or the readable error, then redirects back to the growth page. */
    private function run(array $site, callable $fn, ?string $ok): never
    {
        try {
            $fn();
            if ($ok !== null) {
                Session::flash('growth_notice', $ok);
            }
        } catch (RuntimeException $e) {
            Session::flash('growth_error', $e->getMessage());
        }
        redirect('/dashboard/sites/' . $site['id'] . '/growth');
    }
}
