<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Sponsorships;
use RuntimeException;

/** G20 — approve owner requests for Sponsored directory slots, or grant one directly (A-area: sites). */
final class GrowthSponsorshipsController extends Base
{
    protected string $area = 'sites';

    public function index(): void
    {
        $this->admin();
        $this->view('sponsorships', [
            'title' => 'Sponsored listings',
            'requests' => DB::all("SELECT sp.*, s.name AS site_name, s.slug, s.city FROM sponsorships sp JOIN sites s ON s.id = sp.site_id
                                    WHERE sp.status = 'requested' ORDER BY sp.created_at"),
            'current' => DB::all("SELECT sp.*, s.name AS site_name, s.slug, s.city FROM sponsorships sp JOIN sites s ON s.id = sp.site_id
                                   WHERE sp.status = 'approved' AND sp.ends_at > UTC_TIMESTAMP() ORDER BY sp.starts_at"),
            'price' => Sponsorships::priceMinorPerMonth(),
            'currency' => Sponsorships::currency(),
        ]);
    }

    /** Grant a window. The site is identified by its numeric id (shown in the admin site screen). */
    public function grant(): void
    {
        $admin = $this->admin(true);
        try {
            $siteId = (int)($_POST['site_id'] ?? 0);
            Sponsorships::grant($siteId, $admin, (string)($_POST['starts_at'] ?? ''), (string)($_POST['ends_at'] ?? ''),
                (string)($_POST['note'] ?? ''), (int)round((float)($_POST['amount'] ?? 0) * 100));
            $this->done('Sponsored window granted.', '/admin/sponsorships');
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
    }

    public function decide(string $id): void
    {
        $admin = $this->admin(true);
        try {
            Sponsorships::decide((int)$id, $admin, (string)($_POST['action'] ?? ''), (string)($_POST['note'] ?? ''));
            $this->done('Request updated.', '/admin/sponsorships');
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
    }
}
