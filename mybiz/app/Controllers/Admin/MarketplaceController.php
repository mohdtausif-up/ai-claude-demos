<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\Marketplace;

/** Template marketplace review (A12): queue, approve/reject with notes, publish, unpublish. */
final class MarketplaceController extends Base
{
    // Reuses the catalog permission area (templates, themes, categories are managed there too).
    protected string $area = 'catalog';

    public function index(): void
    {
        $admin = $this->admin();
        $filter = (string)($_GET['status'] ?? 'submitted');
        if (!array_key_exists($filter, Marketplace::STATUS_LABELS)) {
            $filter = 'submitted';
        }
        $rows = DB::all(
            "SELECT m.*, d.display_name, d.contact_email, mp.media_path
               FROM marketplace_templates m
               JOIN designer_profiles d ON d.id = m.designer_id
               LEFT JOIN (SELECT id, path AS media_path FROM media) mp ON mp.id = m.preview_media_id
              WHERE m.status = ? ORDER BY m.updated_at DESC LIMIT 200",
            [$filter]
        );
        $counts = [];
        foreach (DB::all('SELECT status, COUNT(*) AS n FROM marketplace_templates GROUP BY status') as $c) {
            $counts[$c['status']] = (int)$c['n'];
        }
        $this->view('marketplace', [
            'title' => 'Template marketplace', 'admin' => $admin, 'rows' => $rows, 'filter' => $filter,
            'labels' => Marketplace::STATUS_LABELS, 'counts' => $counts, 'actions' => Marketplace::ACTIONS,
            'flash' => \App\Core\Session::flash('admin'),
        ]);
    }

    public function act(string $id, string $action): void
    {
        $admin = $this->admin(true);
        if (!isset(Marketplace::ACTIONS[$action])) {
            abort(404, 'Unknown action');
        }
        $share = null;
        if ($action === 'approve') {
            $share = Marketplace::validateShare($_POST['revenue_share_pct'] ?? Marketplace::DEFAULT_SHARE);
            if ($share === null) {
                abort(422, 'Revenue share must be a number between 0 and 100.');
            }
        }
        [$ok, $msg] = Marketplace::act((int)$id, $action, ['id' => $admin['id'] ?? null], (string)($_POST['note'] ?? ''), $share);
        if ($ok) {
            Audit::admin($admin, 'marketplace.' . $action, 'marketplace_template', (int)$id, ['note' => mb_substr((string)($_POST['note'] ?? ''), 0, 200)]);
        }
        $back = (string)($_POST['back'] ?? 'submitted');
        $back = array_key_exists($back, Marketplace::STATUS_LABELS) ? $back : 'submitted';
        $this->done($msg, '/admin/marketplace?status=' . $back);
    }
}
