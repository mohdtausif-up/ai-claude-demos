<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\PageCache;

/** Plans manager (FR-S6): price, visibility, plan limits, and per-feature inclusion + limits. */
final class PlansController extends Base
{
    protected string $area = 'plans';

    public function index(): void
    {
        $this->admin();
        $plans = DB::all('SELECT * FROM plans ORDER BY sort');
        $features = DB::all('SELECT * FROM features ORDER BY kind DESC, sort');
        $pf = [];
        foreach (DB::all('SELECT * FROM plan_features') as $r) {
            $pf[$r['plan_id']][$r['feature_id']] = $r;
        }
        $this->view('plans', ['title' => 'Plans', 'plans' => $plans, 'features' => $features, 'pf' => $pf]);
    }

    public function update(string $id): void
    {
        $admin = $this->admin(true);
        $plan = DB::one('SELECT * FROM plans WHERE id = ?', [(int)$id]) ?? not_found();
        $limits = $this->json((string)($_POST['limits'] ?? '{}'), 'plan limits', []);
        $data = [
            'name' => mb_substr(trim((string)($_POST['name'] ?? $plan['name'])), 0, 60),
            'tagline' => mb_substr(trim((string)($_POST['tagline'] ?? '')), 0, 160),
            'price_monthly' => max(0, (float)($_POST['price_monthly'] ?? 0)),
            'price_yearly' => max(0, (float)($_POST['price_yearly'] ?? 0)),
            'currency' => strtoupper(substr((string)($_POST['currency'] ?? 'USD'), 0, 3)),
            'trial_days' => max(0, (int)($_POST['trial_days'] ?? 0)),
            'is_public' => !empty($_POST['is_public']) ? 1 : 0,
            'is_highlighted' => !empty($_POST['is_highlighted']) ? 1 : 0,
            'sort' => (int)($_POST['sort'] ?? $plan['sort']),
            'limits' => jencode((object)$limits),
        ];
        DB::transaction(function () use ($plan, $data) {
            DB::update('plans', $data, ['id' => $plan['id']]);
            foreach ((array)($_POST['pf'] ?? []) as $featureId => $row) {
                $l = trim((string)($row['limits'] ?? ''));
                $decoded = $l === '' ? null : json_decode($l, true);
                if ($l !== '' && !is_array($decoded)) {
                    abort(422, "Invalid JSON limits for feature #$featureId");
                }
                DB::query(
                    'INSERT INTO plan_features (plan_id, feature_id, is_included, limits) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE is_included = VALUES(is_included), limits = VALUES(limits)',
                    [$plan['id'], (int)$featureId, !empty($row['included']) ? 1 : 0, $decoded !== null ? jencode((object)$decoded) : null]
                );
            }
        });
        PageCache::flushAll();
        Audit::admin($admin, 'plan.update', 'plan', (int)$plan['id'], ['after' => $data]);
        $this->done("Plan “{$data['name']}” saved. The Plans page reflects it immediately.", '/admin/plans#p' . $plan['id']);
    }
}
