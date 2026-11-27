<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;

final class DashboardController extends Base
{
    public function index(): void
    {
        $this->admin();
        $kpi = [
            'Users' => DB::value('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL'),
            'Sites' => DB::value('SELECT COUNT(*) FROM sites WHERE deleted_at IS NULL'),
            'Published' => DB::value("SELECT COUNT(*) FROM sites WHERE status = 'published' AND deleted_at IS NULL"),
            'MAU (owners)' => DB::value('SELECT COUNT(*) FROM users WHERE last_login_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY'),
            'Paid / trial users' => DB::value("SELECT COUNT(DISTINCT up.user_id) FROM user_plans up JOIN plans p ON p.id = up.plan_id
                                               WHERE up.status = 'active' AND p.is_default = 0 AND (up.ends_at IS NULL OR up.ends_at > UTC_TIMESTAMP())"),
            'Storage used (MB)' => round((int)DB::value('SELECT COALESCE(SUM(size),0) FROM media') / 1048576, 1),
            'Page views (7d)' => DB::value("SELECT COUNT(*) FROM analytics_events WHERE type = 'view' AND created_at >= UTC_TIMESTAMP() - INTERVAL 7 DAY"),
            'Open reports' => DB::value("SELECT COUNT(*) FROM reports WHERE status = 'open'"),
        ];
        $signups = [];
        for ($i = 29; $i >= 0; $i--) {
            $signups[gmdate('Y-m-d', time() - $i * 86400)] = 0;
        }
        foreach (DB::all('SELECT DATE(created_at) d, COUNT(*) c FROM users WHERE created_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY GROUP BY DATE(created_at)') as $r) {
            $signups[$r['d']] = (int)$r['c'];
        }
        $byCategory = DB::all('SELECT c.name, COUNT(s.id) n FROM categories c LEFT JOIN sites s ON s.category_id = c.id AND s.deleted_at IS NULL GROUP BY c.id ORDER BY n DESC');
        $recent = DB::all('SELECT s.id, s.name, s.slug, s.status, s.created_at, u.email FROM sites s JOIN users u ON u.id = s.user_id ORDER BY s.id DESC LIMIT 8');
        $this->view('dashboard', ['title' => 'Dashboard', 'kpi' => $kpi, 'signups' => $signups, 'byCategory' => $byCategory, 'recent' => $recent]);
    }
}
