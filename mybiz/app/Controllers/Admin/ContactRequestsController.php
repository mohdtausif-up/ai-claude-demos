<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\ContactRequests;

/** Contact-us requests from the public page (paid plan / feature interest). Uses the support permission area. */
final class ContactRequestsController extends Base
{
    protected string $area = 'support';

    /** GET /admin/contact-requests?status= */
    public function index(): void
    {
        $this->admin();
        $status = in_array($_GET['status'] ?? 'new', ContactRequests::STATUSES, true) ? (string)$_GET['status'] : 'new';
        $rows = DB::all(
            'SELECT id, ref, name, email, business_name, plan_key, feature_key, status, created_at
               FROM contact_requests WHERE status = ? ORDER BY created_at DESC LIMIT 200',
            [$status]
        );
        $counts = array_column(DB::all('SELECT status, COUNT(*) n FROM contact_requests GROUP BY status'), 'n', 'status');
        $this->view('contact-requests', [
            'title' => 'Contact requests', 'status' => $status, 'rows' => $rows, 'counts' => $counts,
        ]);
    }

    /** GET /admin/contact-requests/{id} */
    public function show(string $id): void
    {
        $this->admin();
        $r = DB::one('SELECT * FROM contact_requests WHERE id = ?', [(int)$id]) ?? not_found();
        $this->view('contact-request', [
            'title' => 'Request ' . $r['ref'],
            'r' => $r,
            'interest' => ContactRequests::interestLabel((string)$r['plan_key'], (string)$r['feature_key']),
        ]);
    }

    /** POST /admin/contact-requests/{id}  status, admin_notes */
    public function update(string $id): void
    {
        $admin = $this->admin(true);
        $r = DB::one('SELECT id, ref FROM contact_requests WHERE id = ?', [(int)$id]) ?? not_found();
        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status, ContactRequests::STATUSES, true)) {
            abort(422, 'Choose a valid status.');
        }
        ContactRequests::update((int)$r['id'], $status, trim((string)($_POST['admin_notes'] ?? '')));
        Audit::admin($admin, 'contact.update', 'contact_request', (int)$r['id'], ['status' => $status]);
        $this->done('Saved.', '/admin/contact-requests/' . $r['id']);
    }
}
