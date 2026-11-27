<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\Billing;

/** Billing admin (A08): subscriptions, invoices, refunds, failed payments, webhook log. */
final class BillingController extends Base
{
    protected string $area = 'billing';

    public function index(): void
    {
        $this->admin();
        $status = (string)($_GET['status'] ?? '');
        $p = [];
        $w = '1=1';
        if (in_array($status, ['trialing', 'active', 'past_due', 'cancelled', 'expired'], true)) {
            $w = 's.status = ?';
            $p[] = $status;
        }
        $this->view('billing', [
            'title' => 'Billing',
            'status' => $status,
            'mrr' => (float)DB::value("SELECT COALESCE(SUM(IF(`interval` = 'year', amount / 12, amount)), 0) FROM subscriptions WHERE status IN ('active','past_due')"),
            'counts' => array_column(DB::all('SELECT status, COUNT(*) n FROM subscriptions GROUP BY status'), 'n', 'status'),
            'revenue30' => (float)DB::value("SELECT COALESCE(SUM(amount), 0) FROM invoices WHERE status = 'paid' AND paid_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY"),
            'subs' => DB::all("SELECT s.*, u.email, p.name AS plan_name FROM subscriptions s JOIN users u ON u.id = s.user_id JOIN plans p ON p.id = s.plan_id WHERE $w ORDER BY s.id DESC LIMIT 200", $p),
            'invoices' => DB::all('SELECT i.*, u.email FROM invoices i JOIN users u ON u.id = i.user_id ORDER BY i.id DESC LIMIT 100'),
            'webhooks' => DB::all('SELECT id, gateway, event_id, type, status, error, created_at FROM webhook_events ORDER BY id DESC LIMIT 30'),
            'gateway' => Billing::gatewayKey(),
        ]);
    }

    public function refund(string $id): void
    {
        $admin = $this->admin(true);
        $inv = DB::one('SELECT * FROM invoices WHERE id = ?', [(int)$id]) ?? not_found();
        try {
            Billing::refund($inv, $admin);
        } catch (\Throwable $e) {
            abort(422, $e->getMessage());
        }
        $this->done("Invoice {$inv['number']} refunded.", '/admin/billing');
    }

    /** Sandbox QA helper: make the next renewal fail to exercise dunning. */
    public function simulate(string $id): void
    {
        $admin = $this->admin(true);
        $sub = DB::one("SELECT * FROM subscriptions WHERE id = ? AND gateway = 'sandbox'", [(int)$id]) ?? abort(422, 'Only sandbox subscriptions can be simulated.');
        $meta = jdecode($sub['meta']);
        $meta['fail_next'] = empty($meta['fail_next']);
        $data = ['meta' => jencode($meta)];
        if (!empty($_POST['due_now'])) {
            $data['current_period_end'] = now_sql(); // renew on the next cron run
            if ($sub['status'] === 'past_due') {
                $data['next_attempt_at'] = now_sql();
            }
        }
        DB::update('subscriptions', $data, ['id' => $sub['id']]);
        Audit::admin($admin, 'billing.simulate', 'subscription', (int)$sub['id'], $meta);
        $this->done('Sandbox: next renewal will ' . ($meta['fail_next'] ? 'FAIL' : 'succeed') . (!empty($_POST['due_now']) ? ' (due now — run bin/cron.php)' : '') . '.', '/admin/billing');
    }
}
