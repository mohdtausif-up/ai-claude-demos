<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Services\Payments\Gateway;
use App\Services\Payments\PaypalGateway;
use App\Services\Payments\RazorpayGateway;
use App\Services\Payments\SandboxGateway;
use App\Services\Payments\StripeGateway;
use DateTimeImmutable;
use RuntimeException;

/**
 * Subscriptions, checkout, renewals, dunning, trials, proration and refunds (Phase 2: A07, A08).
 * Billing writes user_plans; Entitlements keeps reading user_plans — one source of truth for access.
 */
final class Billing
{
    public const MAX_ATTEMPTS = 3;          // dunning: retries before cancelling
    public const RETRY_DAYS = 3;
    public const ACTIVE = ['trialing', 'active', 'past_due'];

    // ---------------------------------------------------------------- pure helpers (unit tested)

    public static function addInterval(DateTimeImmutable $d, string $interval): DateTimeImmutable
    {
        return $d->modify($interval === 'year' ? '+1 year' : '+1 month');
    }

    /** Unused value of the current period, credited on upgrade. */
    public static function prorationCredit(float $paid, string $start, string $end, DateTimeImmutable $now): float
    {
        $s = strtotime($start . ' UTC');
        $e = strtotime($end . ' UTC');
        $n = $now->getTimestamp();
        if ($paid <= 0 || $e <= $s || $n >= $e) {
            return 0.0;
        }
        $remaining = max(0, $e - max($n, $s));
        return round($paid * $remaining / ($e - $s), 2);
    }

    public static function price(array $plan, string $interval): float
    {
        return (float)($interval === 'year' ? $plan['price_yearly'] : $plan['price_monthly']);
    }

    public static function invoiceNumber(int $id, ?string $date = null): string
    {
        return 'BP-' . substr($date ?? gmdate('Y'), 0, 4) . '-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
    }

    // ---------------------------------------------------------------- gateways

    /** Live drivers selected by PAYMENT_GATEWAY; each only when its credentials are present. */
    public const LIVE_GATEWAYS = ['stripe' => StripeGateway::class, 'razorpay' => RazorpayGateway::class, 'paypal' => PaypalGateway::class];

    /**
     * Payments are OFF by default ("none"): paid plans are activated through the Contact us page.
     * The sandbox only runs when explicitly selected in local development. Live drivers stay dormant
     * until PAYMENT_GATEWAY names them AND their credentials are present.
     */
    public static function gatewayKey(): string
    {
        $k = strtolower(trim((string)env('PAYMENT_GATEWAY', 'none')));
        if ($k === 'sandbox' && is_local()) {
            return 'sandbox';
        }
        if (isset(self::LIVE_GATEWAYS[$k]) && (self::LIVE_GATEWAYS[$k])::configured()) {
            return $k;
        }
        return 'none';
    }

    /** True only when a payment gateway is actually available for self-serve checkout. */
    public static function paymentsEnabled(): bool
    {
        return self::gatewayKey() !== 'none';
    }

    public static function gateway(?string $key = null): Gateway
    {
        return match ($key ?? self::gatewayKey()) {
            'stripe' => new StripeGateway(),
            'razorpay' => new RazorpayGateway(),
            'paypal' => new PaypalGateway(),
            'sandbox' => new SandboxGateway(),
            default => throw new RuntimeException('Online payments are not configured.'),
        };
    }

    // ---------------------------------------------------------------- queries

    public static function current(int $userId): ?array
    {
        return DB::one(
            "SELECT s.*, p.name AS plan_name, p.`key` AS plan_key FROM subscriptions s JOIN plans p ON p.id = s.plan_id
              WHERE s.user_id = ? AND s.status IN ('trialing','active','past_due') ORDER BY s.id DESC LIMIT 1",
            [$userId]
        );
    }

    public static function hasTrialed(int $userId): bool
    {
        return (bool)DB::value("SELECT 1 FROM subscriptions WHERE user_id = ? AND (status = 'trialing' OR JSON_EXTRACT(meta, '$.trial') = true) LIMIT 1", [$userId])
            || (bool)DB::value("SELECT 1 FROM user_plans WHERE user_id = ? AND source = 'trial' LIMIT 1", [$userId]);
    }

    /**
     * Price a plan change for a user.
     * @return array{list:float,discount:float,credit:float,amount:float,coupon:?array,replaces:?array,mode:string,error:?string,currency:string,trial_days:int}
     */
    public static function quote(array $user, array $plan, string $interval, string $couponCode = ''): array
    {
        $interval = $interval === 'year' ? 'year' : 'month';
        $list = self::price($plan, $interval);
        $q = ['list' => $list, 'discount' => 0.0, 'credit' => 0.0, 'amount' => $list, 'coupon' => null, 'replaces' => null,
            'mode' => 'checkout', 'error' => null, 'currency' => $plan['currency'], 'trial_days' => 0, 'interval' => $interval];
        if ($list <= 0 || $plan['is_default']) {
            return ['mode' => 'downgrade_free'] + $q;
        }
        $cur = self::current((int)$user['id']);
        if ($cur && $cur['status'] !== 'trialing') {
            $curPlan = DB::one('SELECT * FROM plans WHERE id = ?', [$cur['plan_id']]);
            if ((int)$cur['plan_id'] === (int)$plan['id'] && $cur['interval'] === $interval) {
                return ['error' => 'You are already on this plan.'] + $q;
            }
            $curMonthly = self::price($curPlan, 'month');
            if (self::price($plan, 'month') < $curMonthly) {
                return ['mode' => 'schedule_downgrade', 'replaces' => $cur] + $q;
            }
            $q['credit'] = min($list, self::prorationCredit((float)$cur['amount'], $cur['current_period_start'], $cur['current_period_end'], now()));
            $q['replaces'] = $cur;
        }
        if ($couponCode !== '') {
            [$coupon, $err] = Coupons::find($couponCode, (int)$user['id'], (int)$plan['id']);
            if ($err) {
                return ['error' => $err] + $q;
            }
            $q['coupon'] = $coupon;
            if ($coupon['type'] === 'trial') {
                if ($cur && $cur['status'] !== 'trialing') {
                    return ['error' => 'Trial codes are for accounts without an active subscription.'] + $q;
                }
                return ['mode' => 'trial', 'trial_days' => (int)$coupon['value']] + $q;
            }
            $q['discount'] = Coupons::discount($coupon, $list);
        }
        $q['amount'] = round(max(0, $list - $q['discount'] - $q['credit']), 2);
        return $q;
    }

    /** @return array{redirect:string} */
    public static function checkout(array $user, array $plan, string $interval, string $couponCode = ''): array
    {
        if (!self::paymentsEnabled()) {
            throw new RuntimeException('Online payments are not available. Contact us to change your plan.');
        }
        $q = self::quote($user, $plan, $interval, $couponCode);
        if ($q['error']) {
            throw new RuntimeException($q['error']);
        }
        switch ($q['mode']) {
            case 'downgrade_free':
                self::cancel($user, true);
                return ['redirect' => '/dashboard/billing?msg=cancelled'];
            case 'schedule_downgrade':
                self::scheduleDowngrade($q['replaces'], $plan, $q['interval']);
                return ['redirect' => '/dashboard/billing?msg=downgrade'];
            case 'trial':
                self::startTrial($user, $plan, $q['trial_days'], $q['coupon']);
                return ['redirect' => '/dashboard/billing?msg=trial'];
        }
        $ref = bin2hex(random_bytes(16));
        $gw = self::gateway();
        $row = [
            'ref' => $ref, 'user_id' => $user['id'], 'plan_id' => $plan['id'], 'interval' => $q['interval'],
            'list_amount' => $q['list'], 'discount' => $q['discount'], 'credit' => $q['credit'], 'amount' => $q['amount'],
            'currency' => $q['currency'], 'coupon_id' => $q['coupon']['id'] ?? null,
            'replaces_subscription_id' => $q['replaces']['id'] ?? null, 'gateway' => $gw->key(),
        ];
        DB::insert('checkouts', $row);
        if ($q['amount'] <= 0) {
            // Fully covered by coupon/credit — no payment page needed.
            self::completeCheckout($ref, null, null, null);
            return ['redirect' => '/dashboard/billing?msg=paid'];
        }
        $s = $gw->createCheckout($row, $plan, $user, app_url('/dashboard/billing?msg=paid&ref=' . $ref), app_url('/dashboard/billing?msg=cancel_checkout'));
        DB::update('checkouts', ['gateway_session_id' => $s['session_id']], ['ref' => $ref]);
        return ['redirect' => $s['url']];
    }

    /** Idempotent: a checkout completes once regardless of webhook redelivery. */
    public static function completeCheckout(string $ref, ?string $gatewaySubId, ?string $customerId, ?string $paymentRef): ?array
    {
        $result = DB::transaction(function () use ($ref, $gatewaySubId, $customerId, $paymentRef) {
            $c = DB::one("SELECT * FROM checkouts WHERE ref = ? FOR UPDATE", [$ref]);
            if (!$c || $c['status'] !== 'pending') {
                return null;
            }
            $plan = DB::one('SELECT * FROM plans WHERE id = ?', [$c['plan_id']]);
            $replaced = $c['replaces_subscription_id'] ? DB::one('SELECT * FROM subscriptions WHERE id = ?', [$c['replaces_subscription_id']]) : null;
            if ($replaced) {
                DB::update('subscriptions', ['status' => 'cancelled'], ['id' => $replaced['id']]);
            }
            // A trial being converted to paid also ends here.
            DB::query("UPDATE subscriptions SET status = 'cancelled' WHERE user_id = ? AND status = 'trialing'", [$c['user_id']]);
            $start = now();
            $end = self::addInterval($start, $c['interval']);
            $subId = DB::insert('subscriptions', [
                'user_id' => $c['user_id'], 'plan_id' => $c['plan_id'], 'interval' => $c['interval'], 'status' => 'active',
                'gateway' => $c['gateway'], 'gateway_sub_id' => $gatewaySubId ?? ($c['gateway'] . '_' . $ref),
                'gateway_customer_id' => $customerId, 'amount' => $c['list_amount'], 'currency' => $c['currency'],
                'current_period_start' => $start->format('Y-m-d H:i:s'), 'current_period_end' => $end->format('Y-m-d H:i:s'),
            ]);
            $invId = DB::insert('invoices', [
                'user_id' => $c['user_id'], 'subscription_id' => $subId,
                'description' => "BizPage {$plan['name']} — " . ($c['interval'] === 'year' ? 'yearly' : 'monthly'),
                'list_amount' => $c['list_amount'], 'discount' => $c['discount'], 'credit' => $c['credit'], 'amount' => $c['amount'],
                'currency' => $c['currency'], 'status' => 'paid', 'period_start' => $start->format('Y-m-d H:i:s'),
                'period_end' => $end->format('Y-m-d H:i:s'), 'gateway' => $c['gateway'], 'gateway_ref' => $paymentRef, 'paid_at' => now_sql(),
            ] + Tax::forInvoice((int)$c['user_id'], (float)$c['amount']));
            DB::update('invoices', ['number' => self::invoiceNumber($invId)], ['id' => $invId]);
            if ($c['coupon_id']) {
                Coupons::redeem((int)$c['coupon_id'], (int)$c['user_id']);
            }
            DB::update('checkouts', ['status' => 'completed'], ['id' => $c['id']]);
            $sub = DB::one('SELECT * FROM subscriptions WHERE id = ?', [$subId]);
            self::syncUserPlan($sub, 'payment');
            return ['sub' => $sub, 'replaced' => $replaced, 'plan' => $plan, 'invoice_id' => $invId, 'checkout' => $c];
        });
        if (!$result) {
            return null;
        }
        if ($result['replaced'] && $result['replaced']['gateway'] !== 'none') {
            try {
                self::gateway($result['replaced']['gateway'])->cancelNow($result['replaced']);
            } catch (\Throwable $e) {
                error_log('Cancel replaced subscription failed: ' . $e->getMessage());
            }
        }
        $c = $result['checkout'];
        Notify::owner((int)$c['user_id'], null, 'payment', "Payment received — welcome to {$result['plan']['name']}!",
            sprintf('We received %s %s. Your %s plan is active until %s.', $c['currency'], number_format((float)$c['amount'], 2),
                $result['plan']['name'], substr($result['sub']['current_period_end'], 0, 10)), '/dashboard/billing');
        Audit::log('owner', (int)$c['user_id'], 'billing.checkout_completed', 'subscription', (int)$result['sub']['id'], ['ref' => $ref, 'amount' => $c['amount']]);
        return $result['sub'];
    }

    public static function failCheckout(string $ref): void
    {
        DB::query("UPDATE checkouts SET status = 'failed' WHERE ref = ? AND status = 'pending'", [$ref]);
    }

    public static function renewalPaid(array $sub, float $amount, ?string $periodStart, ?string $periodEnd, ?string $paymentRef): void
    {
        $start = $periodStart ?? $sub['current_period_end'];
        $end = $periodEnd ?? self::addInterval(new DateTimeImmutable($start, new \DateTimeZone('UTC')), $sub['interval'])->format('Y-m-d H:i:s');
        $plan = DB::one('SELECT * FROM plans WHERE id = ?', [$sub['pending_plan_id'] ?: $sub['plan_id']]);
        DB::transaction(function () use ($sub, $amount, $start, $end, $paymentRef, $plan) {
            DB::update('subscriptions', [
                'status' => 'active', 'plan_id' => $plan['id'], 'pending_plan_id' => null,
                'amount' => $sub['pending_plan_id'] ? self::price($plan, $sub['interval']) : $sub['amount'],
                'current_period_start' => $start, 'current_period_end' => $end, 'failed_attempts' => 0, 'next_attempt_at' => null,
            ], ['id' => $sub['id']]);
            // Close any failed invoice for this subscription and record the payment.
            DB::query("UPDATE invoices SET status = 'void' WHERE subscription_id = ? AND status IN ('failed','open')", [$sub['id']]);
            $invId = DB::insert('invoices', [
                'user_id' => $sub['user_id'], 'subscription_id' => $sub['id'],
                'description' => "BizPage {$plan['name']} — renewal", 'list_amount' => $amount, 'amount' => $amount,
                'currency' => $sub['currency'], 'status' => 'paid', 'period_start' => $start, 'period_end' => $end,
                'gateway' => $sub['gateway'], 'gateway_ref' => $paymentRef, 'paid_at' => now_sql(),
            ] + Tax::forInvoice((int)$sub['user_id'], $amount));
            DB::update('invoices', ['number' => self::invoiceNumber($invId)], ['id' => $invId]);
            self::syncUserPlan(DB::one('SELECT * FROM subscriptions WHERE id = ?', [$sub['id']]), 'payment');
        });
        Notify::owner((int)$sub['user_id'], null, 'payment', 'Your BizPage subscription renewed',
            sprintf('We received %s %s. Your plan is active until %s.', $sub['currency'], number_format($amount, 2), substr($end, 0, 10)), '/dashboard/billing', false);
    }

    /** Dunning (A08): record failure, notify, retry; cancel after MAX_ATTEMPTS. */
    public static function paymentFailed(array $sub, float $amount, ?string $nextAttemptAt): void
    {
        $attempts = (int)$sub['failed_attempts'] + 1;
        $final = $sub['gateway'] === 'sandbox' ? $attempts >= self::MAX_ATTEMPTS : $nextAttemptAt === null && $attempts > 1;
        $next = $final ? null : ($nextAttemptAt ?? gmdate('Y-m-d H:i:s', time() + self::RETRY_DAYS * 86400));
        DB::transaction(function () use ($sub, $amount, $attempts, $next, $final) {
            $open = DB::one("SELECT id FROM invoices WHERE subscription_id = ? AND status = 'failed' ORDER BY id DESC LIMIT 1", [$sub['id']]);
            if ($open) {
                DB::query('UPDATE invoices SET attempts = attempts + 1 WHERE id = ?', [$open['id']]);
            } else {
                $invId = DB::insert('invoices', [
                    'user_id' => $sub['user_id'], 'subscription_id' => $sub['id'], 'description' => 'BizPage renewal (payment failed)',
                    'list_amount' => $amount, 'amount' => $amount, 'currency' => $sub['currency'], 'status' => 'failed', 'attempts' => 1,
                    'gateway' => $sub['gateway'],
                ] + Tax::forInvoice((int)$sub['user_id'], $amount));
                DB::update('invoices', ['number' => self::invoiceNumber($invId)], ['id' => $invId]);
            }
            DB::update('subscriptions', ['status' => $final ? 'cancelled' : 'past_due', 'failed_attempts' => $attempts, 'next_attempt_at' => $next], ['id' => $sub['id']]);
            if ($final) {
                DB::query("UPDATE user_plans SET ends_at = UTC_TIMESTAMP() WHERE subscription_id = ? AND status = 'active'", [$sub['id']]);
            }
        });
        self::flushUser((int)$sub['user_id']);
        $title = $final ? 'Your subscription was cancelled after failed payments' : 'Payment failed — please update your payment method';
        $body = $final
            ? 'We could not collect your payment after several attempts. Premium features stay on for a 7-day grace period; subscribe again to keep them. Your content is safe.'
            : sprintf('We could not collect %s %s. We will retry on %s. Premium features stay on in the meantime.', $sub['currency'], number_format($amount, 2), substr((string)$next, 0, 10));
        Notify::owner((int)$sub['user_id'], null, 'payment_failed', $title, $body, '/dashboard/billing');
    }

    public static function cancelledByGateway(array $sub): void
    {
        DB::update('subscriptions', ['status' => 'cancelled'], ['id' => $sub['id']]);
        DB::query("UPDATE user_plans SET ends_at = LEAST(COALESCE(ends_at, UTC_TIMESTAMP()), UTC_TIMESTAMP()) WHERE subscription_id = ? AND status = 'active'", [$sub['id']]);
        self::flushUser((int)$sub['user_id']);
    }

    /** Owner cancels (at period end) or resumes. */
    public static function cancel(array $user, bool $cancel): void
    {
        $sub = self::current((int)$user['id']);
        if (!$sub) {
            return;
        }
        if ($sub['status'] === 'trialing') {
            if ($cancel) {
                DB::update('subscriptions', ['status' => 'cancelled'], ['id' => $sub['id']]);
                DB::query("UPDATE user_plans SET ends_at = UTC_TIMESTAMP(), status = 'cancelled' WHERE subscription_id = ?", [$sub['id']]);
                self::flushUser((int)$user['id']);
            }
            return;
        }
        self::gateway($sub['gateway'])->cancelAtPeriodEnd($sub, $cancel);
        DB::update('subscriptions', ['cancel_at_period_end' => $cancel ? 1 : 0, 'pending_plan_id' => null], ['id' => $sub['id']]);
        Audit::log('owner', (int)$user['id'], $cancel ? 'billing.cancel' : 'billing.resume', 'subscription', (int)$sub['id']);
    }

    public static function scheduleDowngrade(array $sub, array $plan, string $interval): void
    {
        // Gateways that bill the subscription's own price point cannot switch to a cheaper plan mid-term.
        if (in_array($sub['gateway'], ['stripe', 'razorpay', 'paypal'], true)) {
            throw new RuntimeException('To move to a cheaper plan, cancel your current plan; it stays active until the period ends, then subscribe to the new plan.');
        }
        DB::update('subscriptions', ['pending_plan_id' => $plan['id'], 'cancel_at_period_end' => 0], ['id' => $sub['id']]);
        Audit::log('owner', (int)$sub['user_id'], 'billing.schedule_downgrade', 'subscription', (int)$sub['id'], ['to' => $plan['key']]);
    }

    /** No-card trial (§18): one per account. */
    public static function startTrial(array $user, array $plan, int $days = 0, ?array $coupon = null): array
    {
        $days = $days ?: (int)$plan['trial_days'];
        if ($days <= 0) {
            throw new RuntimeException('This plan has no free trial.');
        }
        if (self::hasTrialed((int)$user['id'])) {
            throw new RuntimeException('You have already used your free trial.');
        }
        if (($cur = self::current((int)$user['id'])) && $cur['status'] !== 'trialing') {
            throw new RuntimeException('You already have an active subscription.');
        }
        $start = now();
        $end = $start->modify("+$days days");
        $id = DB::insert('subscriptions', [
            'user_id' => $user['id'], 'plan_id' => $plan['id'], 'status' => 'trialing', 'gateway' => 'none',
            'amount' => 0, 'currency' => $plan['currency'], 'current_period_start' => $start->format('Y-m-d H:i:s'),
            'current_period_end' => $end->format('Y-m-d H:i:s'), 'meta' => jencode(['trial' => true]),
        ]);
        if ($coupon) {
            Coupons::redeem((int)$coupon['id'], (int)$user['id']);
        }
        $sub = DB::one('SELECT * FROM subscriptions WHERE id = ?', [$id]);
        self::syncUserPlan($sub, 'trial');
        Notify::owner((int)$user['id'], null, 'trial', "Your {$days}-day {$plan['name']} trial has started",
            "Enjoy every {$plan['name']} feature until " . $end->format('j M Y') . '. No card needed — we will remind you before it ends.', '/dashboard/billing');
        Audit::log('owner', (int)$user['id'], 'billing.trial_start', 'subscription', $id, ['plan' => $plan['key'], 'days' => $days]);
        return $sub;
    }

    /** Mirror a subscription into user_plans so Entitlements sees it. */
    public static function syncUserPlan(array $sub, string $source): void
    {
        DB::query("UPDATE user_plans SET status = 'cancelled' WHERE user_id = ? AND status = 'active'", [$sub['user_id']]);
        DB::insert('user_plans', [
            'user_id' => $sub['user_id'], 'plan_id' => $sub['plan_id'], 'subscription_id' => $sub['id'],
            'starts_at' => $sub['current_period_start'], 'ends_at' => $sub['current_period_end'], 'status' => 'active', 'source' => $source,
        ]);
        self::flushUser((int)$sub['user_id']);
    }

    private static function flushUser(int $userId): void
    {
        Entitlements::flush();
        PageCache::forgetUser($userId);
    }

    public static function refund(array $invoice, array $admin): void
    {
        if ($invoice['status'] !== 'paid' || (float)$invoice['amount'] <= 0) {
            throw new RuntimeException('Only paid invoices with an amount can be refunded.');
        }
        if ($invoice['gateway'] !== 'none') {
            self::gateway($invoice['gateway'])->refund($invoice);
        }
        DB::update('invoices', ['status' => 'refunded', 'refunded_at' => now_sql()], ['id' => $invoice['id']]);
        Audit::admin($admin, 'billing.refund', 'invoice', (int)$invoice['id'], ['amount' => $invoice['amount']]);
        Notify::owner((int)$invoice['user_id'], null, 'payment', 'Refund issued',
            sprintf('We refunded %s %s for invoice %s.', $invoice['currency'], number_format((float)$invoice['amount'], 2), $invoice['number']), '/dashboard/billing');
    }

    // ---------------------------------------------------------------- webhooks

    /** Idempotent webhook processing (event ids are stored once). */
    public static function handleEvent(string $gateway, array $e, string $raw): string
    {
        try {
            DB::insert('webhook_events', ['gateway' => $gateway, 'event_id' => $e['id'], 'type' => $e['type'], 'payload' => $raw]);
        } catch (\PDOException $ex) {
            if ($ex->getCode() === '23000') {
                return 'duplicate';
            }
            throw $ex;
        }
        try {
            $sub = !empty($e['sub_id']) ? DB::one('SELECT * FROM subscriptions WHERE gateway = ? AND gateway_sub_id = ?', [$gateway, $e['sub_id']]) : null;
            switch ($e['type']) {
                case 'checkout.completed':
                    self::completeCheckout((string)$e['checkout_ref'], $e['sub_id'] ?? null, $e['customer_id'] ?? null, $e['payment_ref'] ?? null);
                    break;
                case 'checkout.failed':
                    self::failCheckout((string)$e['checkout_ref']);
                    break;
                case 'invoice.paid':
                    if ($sub) {
                        self::renewalPaid($sub, (float)$e['amount'], $e['period_start'] ?? null, $e['period_end'] ?? null, $e['payment_ref'] ?? null);
                    }
                    break;
                case 'invoice.failed':
                    if ($sub) {
                        self::paymentFailed($sub, (float)$e['amount'], $e['next_attempt_at'] ?? null);
                    }
                    break;
                case 'subscription.cancelled':
                    if ($sub) {
                        self::cancelledByGateway($sub);
                    }
                    break;
                default:
                    DB::query("UPDATE webhook_events SET status = 'ignored' WHERE gateway = ? AND event_id = ?", [$gateway, $e['id']]);
                    return 'ignored';
            }
            return 'processed';
        } catch (\Throwable $ex) {
            DB::query("UPDATE webhook_events SET status = 'failed', error = ? WHERE gateway = ? AND event_id = ?", [mb_substr($ex->getMessage(), 0, 500), $gateway, $e['id']]);
            throw $ex;
        }
    }

    // ---------------------------------------------------------------- scheduled jobs (bin/cron.php)

    public static function runScheduled(): array
    {
        $log = [];
        // 1. Ends: trials, cancelled-at-period-end, gateway-less subscriptions.
        $due = DB::all("SELECT * FROM subscriptions WHERE status IN ('trialing','active') AND current_period_end <= UTC_TIMESTAMP()
                         AND (status = 'trialing' OR cancel_at_period_end = 1 OR gateway = 'none')");
        foreach ($due as $s) {
            DB::update('subscriptions', ['status' => 'expired'], ['id' => $s['id']]);
            self::flushUser((int)$s['user_id']);
            Notify::owner((int)$s['user_id'], null, 'expiring', $s['status'] === 'trialing' ? 'Your free trial has ended' : 'Your plan has ended',
                'Your page now uses the Free plan after a 7-day grace period. Nothing was deleted — contact us anytime to bring every feature back.', '/dashboard/billing');
            $log[] = "expired sub {$s['id']}";
        }
        // 2. Sandbox renewals & dunning retries (real gateways renew themselves and send webhooks).
        $renew = DB::all("SELECT * FROM subscriptions WHERE gateway = 'sandbox' AND (
                            (status = 'active' AND cancel_at_period_end = 0 AND current_period_end <= UTC_TIMESTAMP())
                         OR (status = 'past_due' AND next_attempt_at <= UTC_TIMESTAMP()))");
        foreach ($renew as $s) {
            $plan = DB::one('SELECT * FROM plans WHERE id = ?', [$s['pending_plan_id'] ?: $s['plan_id']]);
            $amount = self::price($plan, $s['interval']);
            $meta = jdecode($s['meta']);
            if (!empty($meta['fail_next'])) {
                self::paymentFailed($s, $amount, null);
                $log[] = "sandbox renewal FAILED sub {$s['id']}";
            } else {
                self::renewalPaid($s, $amount, $s['current_period_end'], null, 'sbx_renew_' . bin2hex(random_bytes(6)));
                $log[] = "sandbox renewal ok sub {$s['id']}";
            }
        }
        // 3. Reminders: trial ending (3 days), plan ending after cancel (7 days). Once per period.
        $soon = DB::all("SELECT * FROM subscriptions WHERE status IN ('trialing','active')
                          AND (status = 'trialing' OR cancel_at_period_end = 1)
                          AND current_period_end BETWEEN UTC_TIMESTAMP() AND UTC_TIMESTAMP() + INTERVAL IF(status = 'trialing', 3, 7) DAY");
        foreach ($soon as $s) {
            $meta = jdecode($s['meta']);
            if (($meta['reminded'] ?? '') === $s['current_period_end']) {
                continue;
            }
            $meta['reminded'] = $s['current_period_end'];
            DB::update('subscriptions', ['meta' => jencode($meta)], ['id' => $s['id']]);
            Notify::owner((int)$s['user_id'], null, 'expiring',
                $s['status'] === 'trialing' ? 'Your free trial ends soon' : 'Your plan ends soon',
                'Your premium features end on ' . substr($s['current_period_end'], 0, 10) . '. Subscribe to keep them — your content is always kept.', '/dashboard/billing');
            $log[] = "reminded sub {$s['id']}";
        }
        // 4. Abandoned checkouts.
        DB::query("UPDATE checkouts SET status = 'expired' WHERE status = 'pending' AND created_at < UTC_TIMESTAMP() - INTERVAL 1 DAY");
        return $log;
    }
}
