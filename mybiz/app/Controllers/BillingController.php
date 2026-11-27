<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\Session;
use App\Services\Auth;
use App\Services\Billing;
use App\Services\ContactRequests;
use App\Services\Entitlements;
use App\Services\Flags;
use App\Services\Payments\SandboxGateway;
use App\Services\Pdf;

final class BillingController
{
    private const MESSAGES = [
        'paid' => 'Payment successful — your new plan is active. Thank you!',
        'trial' => 'Your free trial has started. Enjoy!',
        'cancelled' => 'Your subscription will end at the end of the current period. You keep all features until then.',
        'resumed' => 'Your subscription will continue.',
        'downgrade' => 'Your plan change is scheduled for the end of the current period.',
        'cancel_checkout' => 'Checkout was cancelled — nothing was charged.',
        'declined' => 'The payment was declined. Nothing was charged; please try again.',
    ];

    public function index(): void
    {
        $user = Auth::requireOwner();
        $plan = Entitlements::planFor((int)$user['id']);
        $msg = self::MESSAGES[$_GET['msg'] ?? ''] ?? null;
        if (($_GET['msg'] ?? '') === 'paid' && !empty($_GET['ref'])) {
            $c = DB::one('SELECT status FROM checkouts WHERE ref = ? AND user_id = ?', [(string)$_GET['ref'], $user['id']]);
            if ($c && $c['status'] === 'pending') {
                $msg = 'Payment received — we are confirming it with the payment provider. This page will show your new plan in a moment.';
            }
        }
        render('dashboard/billing', [
            'title' => 'Plan & billing', 'user' => $user, 'plan' => $plan, 'msg' => $msg, 'error' => Session::flash('error'),
            'sub' => Billing::current((int)$user['id']),
            'plans' => DB::all('SELECT * FROM plans WHERE is_public = 1 ORDER BY sort'),
            'invoices' => DB::all('SELECT * FROM invoices WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$user['id']]),
            'canTrial' => !Billing::hasTrialed((int)$user['id']),
            'payments' => Billing::paymentsEnabled() && Flags::on('online_payments', (int)$user['id']),
            'gateway' => Billing::gatewayKey(),
        ], 'layouts/dashboard');
    }

    public function quote(): void
    {
        $user = Auth::requireOwner();
        $plan = DB::one('SELECT * FROM plans WHERE id = ? AND is_public = 1', [(int)($_GET['plan_id'] ?? 0)]) ?? not_found();
        $q = Billing::quote($user, $plan, (string)($_GET['interval'] ?? 'month'), (string)($_GET['coupon'] ?? ''));
        unset($q['replaces'], $q['coupon']);
        json_response($q);
    }

    /**
     * Self-serve checkout is off while payments are not configured: the owner is sent to Contact us.
     * The checkout code path itself only runs when a gateway is explicitly enabled.
     */
    public function checkout(): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $plan = DB::one('SELECT * FROM plans WHERE id = ? AND is_public = 1', [(int)($_POST['plan_id'] ?? 0)]) ?? not_found();
        if (!Billing::paymentsEnabled() || !Flags::on('online_payments', (int)$user['id'])) {
            redirect(ContactRequests::ctaUrl((string)$plan['key']));
        }
        try {
            $r = Billing::checkout($user, $plan, (string)($_POST['interval'] ?? 'month'), (string)($_POST['coupon'] ?? ''));
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            redirect('/dashboard/billing');
        }
        redirect($r['redirect']);
    }

    /** Self-serve trials are handled through Contact us while payments are off. */
    public function trial(): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $plan = DB::one('SELECT * FROM plans WHERE id = ? AND is_public = 1', [(int)($_POST['plan_id'] ?? 0)]) ?? not_found();
        if (!Billing::paymentsEnabled()) {
            redirect(ContactRequests::ctaUrl((string)$plan['key']));
        }
        try {
            Billing::startTrial($user, $plan);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            redirect('/dashboard/billing');
        }
        redirect('/dashboard/billing?msg=trial');
    }

    public function cancel(): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $cancel = ($_POST['cancel'] ?? '1') === '1';
        try {
            Billing::cancel($user, $cancel);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            redirect('/dashboard/billing');
        }
        redirect('/dashboard/billing?msg=' . ($cancel ? 'cancelled' : 'resumed'));
    }

    public function invoice(string $id): void
    {
        $user = Auth::requireOwner();
        $inv = DB::one('SELECT * FROM invoices WHERE id = ? AND user_id = ?', [(int)$id, $user['id']]) ?? not_found();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $inv['number'] . '.pdf"');
        echo self::invoicePdf($inv, $user);
    }

    public static function invoicePdf(array $inv, array $user): string
    {
        $money = fn($v) => \App\Services\Money::format((float)$v, (string)$inv['currency']);
        $taxed = (float)($inv['tax_rate'] ?? 0) > 0;
        $p = new Pdf();
        $p->rect(0, 0, 595.28, 90, [0.043, 0.42, 0.796])
          ->text(48, 52, 'BizPage', 26, true, 'left', [1, 1, 1])
          ->text(547, 46, strtoupper($inv['status'] === 'paid' ? 'Receipt' : 'Invoice'), 16, true, 'right', [1, 1, 1])
          ->text(547, 66, (string)$inv['number'], 11, false, 'right', [1, 1, 1]);
        $y = 130;
        $p->text(48, $y, 'Billed to', 9, true, 'left', [0.4, 0.4, 0.45])->text(330, $y, 'Details', 9, true, 'left', [0.4, 0.4, 0.45]);
        $p->text(48, $y + 16, (string)($inv['legal_name'] ?: ($user['name'] ?: $user['email'])), 11)
          ->text(48, $y + 31, $user['email'], 10, false, 'left', [0.3, 0.3, 0.35]);
        if (!empty($inv['billing_address'])) {
            $p->text(48, $y + 46, mb_substr((string)$inv['billing_address'], 0, 90), 9, false, 'left', [0.3, 0.3, 0.35]);
        }
        if ($taxed && $inv['tax_number']) {
            $p->text(48, $y + 61, $inv['tax_label'] . ' No: ' . $inv['tax_number'], 9, false, 'left', [0.3, 0.3, 0.35]);
        }
        $rows = [['Date', substr((string)($inv['paid_at'] ?? $inv['created_at']), 0, 10)], ['Status', ucfirst($inv['status'])]];
        if ($inv['period_start']) {
            $rows[] = ['Period', substr($inv['period_start'], 0, 10) . ' to ' . substr((string)$inv['period_end'], 0, 10)];
        }
        foreach ($rows as $i => [$k, $v]) {
            $p->text(330, $y + 16 + $i * 15, $k, 10, false, 'left', [0.4, 0.4, 0.45])->text(400, $y + 16 + $i * 15, $v, 10);
        }
        $y = 240;
        $p->rect(48, $y, 499, 24, [0.95, 0.96, 0.98])->text(58, $y + 16, 'Description', 10, true)->text(537, $y + 16, 'Amount', 10, true, 'right');
        $y += 44;
        $p->text(58, $y, (string)$inv['description'], 11)->text(537, $y, $money($inv['list_amount'] ?: $inv['amount']), 11, false, 'right');
        foreach ([['Discount', $inv['discount']], ['Credit from previous plan', $inv['credit']]] as [$k, $v]) {
            if ((float)$v > 0) {
                $y += 20;
                $p->text(58, $y, $k, 10, false, 'left', [0.35, 0.35, 0.4])->text(537, $y, '- ' . $money($v), 10, false, 'right', [0.35, 0.35, 0.4]);
            }
        }
        $y += 18;
        $p->line(48, $y, 547, $y);
        $y += 22;
        $p->text(58, $y, $inv['status'] === 'refunded' ? 'Total (refunded)' : 'Total', 12, true)->text(537, $y, $money($inv['amount']), 12, true, 'right');
        if ($taxed) {
            // Prices are tax-inclusive: the total above is what was charged; this shows the split.
            $split = \App\Services\Tax::split((float)$inv['amount'], (float)$inv['tax_rate']);
            $y += 22;
            $p->text(58, $y, 'Taxable value (net)', 10, false, 'left', [0.35, 0.35, 0.4])->text(537, $y, $money($split['net']), 10, false, 'right', [0.35, 0.35, 0.4]);
            $y += 16;
            $p->text(58, $y, $inv['tax_label'] . ' @ ' . rtrim(rtrim(number_format((float)$inv['tax_rate'], 2), '0'), '.') . '% (included)', 10, false, 'left', [0.35, 0.35, 0.4])
              ->text(537, $y, $money($split['tax']), 10, false, 'right', [0.35, 0.35, 0.4]);
            if ($inv['sac_code'] || $inv['place_of_supply']) {
                $y += 16;
                $p->text(58, $y, trim('Code ' . $inv['sac_code'] . '  Place of supply ' . $inv['place_of_supply']), 9, false, 'left', [0.45, 0.45, 0.5]);
            }
        }
        $p->text(48, 790, 'Thank you for using BizPage. Payments are processed securely by our payment partner; BizPage never stores card details.', 8, false, 'left', [0.45, 0.45, 0.5]);
        $p->text(48, 804, $taxed
            ? 'Tax shown is included in the total. Questions? Reply to your receipt email.'
            : 'No tax is charged on this document. Questions? Reply to your receipt email.', 8, false, 'left', [0.45, 0.45, 0.5]);
        return $p->output();
    }

    // ---------------------------------------------------------------- sandbox "hosted checkout"

    public function sandbox(string $ref): void
    {
        $user = Auth::requireOwner();
        if (Billing::gatewayKey() !== 'sandbox') {
            not_found();
        }
        $c = DB::one("SELECT c.*, p.name AS plan_name FROM checkouts c JOIN plans p ON p.id = c.plan_id WHERE c.ref = ? AND c.user_id = ? AND c.gateway = 'sandbox'", [$ref, $user['id']]) ?? not_found();
        render('dashboard/sandbox_checkout', ['title' => 'Sandbox checkout', 'c' => $c], 'layouts/plain');
    }

    /** Simulates the gateway: emits a signed webhook to our own receiver, then redirects like a real checkout would. */
    public function sandboxComplete(string $ref): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        if (Billing::gatewayKey() !== 'sandbox') {
            not_found();
        }
        $c = DB::one("SELECT * FROM checkouts WHERE ref = ? AND user_id = ? AND gateway = 'sandbox'", [$ref, $user['id']]) ?? not_found();
        $pay = ($_POST['outcome'] ?? '') === 'pay';
        $event = $pay
            ? ['id' => 'evt_' . bin2hex(random_bytes(8)), 'type' => 'checkout.completed', 'checkout_ref' => $ref,
               'sub_id' => 'sbx_sub_' . bin2hex(random_bytes(6)), 'customer_id' => 'sbx_cus_' . $user['id'], 'payment_ref' => 'sbx_pay_' . bin2hex(random_bytes(6))]
            : ['id' => 'evt_' . bin2hex(random_bytes(8)), 'type' => 'checkout.failed', 'checkout_ref' => $ref];
        $raw = jencode($event);
        WebhookController::process('sandbox', $raw, ['x-sandbox-signature' => SandboxGateway::sign($raw)]);
        redirect($pay ? '/dashboard/billing?msg=paid&ref=' . $c['ref'] : '/dashboard/billing?msg=declined');
    }
}
