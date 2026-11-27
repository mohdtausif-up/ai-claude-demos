<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;

/** Platform analytics (A11): funnel, churn, MRR trend, feature adoption heatmap. */
final class AnalyticsController extends Base
{
    protected string $area = 'dashboard';

    public function index(): void
    {
        $this->admin();
        $days = in_array((int)($_GET['days'] ?? 30), [7, 30, 90, 365], true) ? (int)$_GET['days'] : 30;
        $since = gmdate('Y-m-d H:i:s', time() - $days * 86400);

        // Funnel of owners who signed up in the window (PRD §10 metrics).
        $cohort = "SELECT id FROM users WHERE created_at >= ? AND deleted_at IS NULL";
        $signups = (int)DB::value("SELECT COUNT(*) FROM ($cohort) c", [$since]);
        $created = (int)DB::value("SELECT COUNT(DISTINCT s.user_id) FROM sites s WHERE s.user_id IN ($cohort)", [$since]);
        $published = (int)DB::value("SELECT COUNT(DISTINCT s.user_id) FROM sites s WHERE s.published_at IS NOT NULL AND s.user_id IN ($cohort)", [$since]);
        $paid = (int)DB::value("SELECT COUNT(DISTINCT user_id) FROM invoices WHERE status = 'paid' AND amount > 0 AND user_id IN ($cohort)", [$since]);
        $ttp = DB::value("SELECT ROUND(AVG(TIMESTAMPDIFF(MINUTE, u.created_at, s.published_at))) FROM users u JOIN sites s ON s.user_id = u.id
                            WHERE u.created_at >= ? AND s.published_at IS NOT NULL", [$since]);

        // Churn: paid subscriptions active at window start that ended during the window.
        $activeStart = (int)DB::value("SELECT COUNT(*) FROM subscriptions WHERE gateway <> 'none' AND created_at < ? AND (status IN ('active','past_due') OR updated_at >= ?)", [$since, $since]);
        $churned = (int)DB::value("SELECT COUNT(*) FROM subscriptions WHERE gateway <> 'none' AND created_at < ? AND status IN ('cancelled','expired') AND updated_at >= ?", [$since, $since]);

        $mrr = [];
        for ($i = 11; $i >= 0; $i--) {
            $mrr[gmdate('Y-m', strtotime("first day of -$i month"))] = 0.0;
        }
        foreach (DB::all("SELECT DATE_FORMAT(paid_at, '%Y-%m') m, SUM(amount) a FROM invoices WHERE status = 'paid' AND paid_at >= DATE_FORMAT(UTC_TIMESTAMP() - INTERVAL 11 MONTH, '%Y-%m-01') GROUP BY m") as $r) {
            if (isset($mrr[$r['m']])) {
                $mrr[$r['m']] = (float)$r['a'];
            }
        }

        // Feature adoption: share of published sites showing each section, split free vs paid owners.
        $pub = DB::all("SELECT s.id, s.user_id FROM sites s WHERE s.status = 'published' AND s.deleted_at IS NULL");
        $paidUsers = array_flip(array_map('intval', array_column(DB::all("SELECT DISTINCT up.user_id FROM user_plans up JOIN plans p ON p.id = up.plan_id
                        WHERE up.status = 'active' AND p.is_default = 0 AND (up.ends_at IS NULL OR up.ends_at > UTC_TIMESTAMP())"), 'user_id')));
        $tot = ['free' => 0, 'paid' => 0];
        $siteSeg = [];
        foreach ($pub as $s) {
            $seg = isset($paidUsers[(int)$s['user_id']]) ? 'paid' : 'free';
            $siteSeg[(int)$s['id']] = $seg;
            $tot[$seg]++;
        }
        $adoption = [];
        foreach (DB::all("SELECT f.`key`, f.name, sf.site_id FROM site_features sf JOIN features f ON f.id = sf.feature_id WHERE sf.is_visible = 1 AND f.kind = 'section'") as $r) {
            if (!isset($siteSeg[(int)$r['site_id']])) {
                continue;
            }
            $adoption[$r['key']] ??= ['name' => $r['name'], 'free' => 0, 'paid' => 0];
            $adoption[$r['key']][$siteSeg[(int)$r['site_id']]]++;
        }
        uasort($adoption, fn($a, $b) => ($b['free'] + $b['paid']) <=> ($a['free'] + $a['paid']));

        $this->view('analytics', compact('days', 'signups', 'created', 'published', 'paid', 'ttp', 'activeStart', 'churned', 'mrr', 'adoption', 'tot') + ['title' => 'Platform analytics']);
    }
}
