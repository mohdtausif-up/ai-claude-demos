<?php
use App\Services\Billing;
/** @var array $plan @var ?array $sub @var array $plans @var array $invoices */
$fmt = fn($n, $cur) => ($cur === 'USD' ? '$' : $cur . ' ') . number_format((float)$n, 2);
$curPlanId = (int)$plan['id'];
$statusLabel = ['trialing' => 'Free trial', 'active' => 'Active', 'past_due' => 'Payment overdue', 'cancelled' => 'Cancelled', 'expired' => 'Ended'];
?>
<h1>Plan & billing</h1>
<p class="fine"><a href="/dashboard/billing/tax">Tax invoice settings</a></p>
<?php if ($msg): ?><div class="alert alert-ok"><?= e($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-err"><?= e($error) ?></div><?php endif; ?>

<section class="panel">
  <h2>Current plan: <?= e($plan['name']) ?></h2>
  <?php if ($sub): ?>
    <p>
      <span class="pill pill-<?= $sub['status'] === 'past_due' ? 'suspended' : 'active' ?>"><?= e($statusLabel[$sub['status']]) ?></span>
      <?php if ($sub['status'] === 'trialing'): ?>
        Trial ends <strong><?= e(substr($sub['current_period_end'], 0, 10)) ?></strong>. No card needed — subscribe any time to keep your features.
      <?php elseif ($sub['cancel_at_period_end']): ?>
        Ends on <strong><?= e(substr($sub['current_period_end'], 0, 10)) ?></strong> — you keep every feature until then.
      <?php else: ?>
        <?= e($fmt($sub['amount'], $sub['currency'])) ?> / <?= e($sub['interval']) ?> · renews <strong><?= e(substr($sub['current_period_end'], 0, 10)) ?></strong>
      <?php endif; ?>
      <?php if ($sub['pending_plan_id']): ?><br><span class="small muted">Changes to a different plan at the next renewal.</span><?php endif; ?>
    </p>
    <?php if ($sub['status'] === 'past_due'): ?>
      <div class="alert alert-warn">We couldn't collect your last payment<?= $sub['next_attempt_at'] ? ' — we will retry on ' . e(substr($sub['next_attempt_at'], 0, 10)) : '' ?>. Premium features stay on meanwhile.</div>
    <?php endif; ?>
    <form method="post" action="/dashboard/billing/cancel" class="inline-form">
      <?= csrf_field() ?>
      <?php if ($sub['cancel_at_period_end']): ?>
        <input type="hidden" name="cancel" value="0"><button class="btn">Keep my subscription</button>
      <?php else: ?>
        <input type="hidden" name="cancel" value="1"><button class="btn btn-ghost danger" data-confirm="<?= $sub['status'] === 'trialing' ? 'End your free trial now?' : 'Cancel at the end of this billing period?' ?>"><?= $sub['status'] === 'trialing' ? 'End trial' : 'Cancel subscription' ?></button>
      <?php endif; ?>
    </form>
  <?php elseif (!empty($plan['in_grace'])): ?>
    <div class="alert alert-warn">Your previous plan has ended. You're in a 7-day grace period — subscribe to keep premium features.</div>
  <?php else: ?>
    <p class="muted">You're on the Free plan. Contact us any time to upgrade; downgrading never deletes your content.</p>
  <?php endif; ?>
</section>

<?php if (!$payments): ?>
  <div class="alert">Paid plans are activated by our team. Use <strong>Contact us</strong> on the plan you want and we'll set it up for you.</div>
<?php endif; ?>

<div class="billing-toggle" role="radiogroup" aria-label="Billing period">
  <button type="button" class="is-active" data-billing="monthly" role="radio" aria-checked="true">Monthly</button>
  <button type="button" data-billing="yearly" role="radio" aria-checked="false">Yearly <span class="save">2 months free</span></button>
</div>
<div class="plan-cards">
  <?php foreach ($plans as $p): $isCur = (int)$p['id'] === $curPlanId; $paid = (float)$p['price_monthly'] > 0; ?>
    <article class="plan-card<?= $p['is_highlighted'] ? ' is-highlight' : '' ?>">
      <h2><?= e($p['name']) ?><?= $isCur ? ' <span class="pill pill-active">Current</span>' : '' ?></h2>
      <p class="muted small"><?= e($p['tagline']) ?></p>
      <p class="plan-price">
        <span data-price-monthly><?= $paid ? e($fmt($p['price_monthly'], $p['currency'])) : 'Free' ?></span>
        <span data-price-yearly hidden><?= $paid ? e($fmt($p['price_yearly'], $p['currency'])) : 'Free' ?></span>
        <?php if ($paid): ?><small data-price-monthly>/ month</small><small data-price-yearly hidden>/ year</small><?php endif; ?>
      </p>
      <?php if ($paid && $payments): ?>
        <form method="post" action="/dashboard/billing/checkout" data-checkout-form data-plan="<?= (int)$p['id'] ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="plan_id" value="<?= (int)$p['id'] ?>">
          <input type="hidden" name="interval" value="month" data-interval>
          <label class="small">Promo code <input name="coupon" maxlength="40" autocomplete="off" data-coupon placeholder="e.g. LAUNCH30"></label>
          <p class="small" data-quote aria-live="polite"></p>
          <button class="btn btn-primary btn-block"><?= $isCur ? 'Switch billing period' : (($sub && $sub['status'] !== 'trialing') ? 'Change to ' . e($p['name']) : 'Subscribe') ?></button>
        </form>
        <?php if ($canTrial && $p['trial_days'] && !$sub): ?>
          <form method="post" action="/dashboard/billing/trial" style="margin-top:8px">
            <?= csrf_field() ?><input type="hidden" name="plan_id" value="<?= (int)$p['id'] ?>">
            <button class="btn btn-block">Start <?= (int)$p['trial_days'] ?>-day free trial — no card</button>
          </form>
        <?php endif; ?>
      <?php elseif ($paid && !$isCur): ?>
        <?= view('contact/cta', ['plan' => (string)$p['key'], 'feature' => '', 'label' => 'Contact us about ' . $p['name']], null) ?>
      <?php elseif (!$paid && $sub && $sub['status'] !== 'trialing' && !$sub['cancel_at_period_end']): ?>
        <form method="post" action="/dashboard/billing/cancel"><?= csrf_field() ?><input type="hidden" name="cancel" value="1"><button class="btn btn-block" data-confirm="Downgrade to Free at the end of your billing period?">Downgrade to Free</button></form>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
</div>
<p class="small muted"><a href="/plans" target="_blank">Compare every feature →</a>
  <?= $gateway === 'sandbox' ? ' · <strong>Sandbox mode:</strong> no real money is charged.' : ' · Payments are processed securely by Stripe; BizPage never sees your card details.' ?></p>

<section class="panel">
  <h2>Invoices & receipts</h2>
  <?php if (!$invoices): ?><p class="muted small">No invoices yet.</p><?php else: ?>
    <div class="table-wrap">
      <table class="tbl small">
        <thead><tr><th>Number</th><th>Date</th><th>Description</th><th class="num">Amount</th><th>Status</th><th></th></tr></thead>
        <?php foreach ($invoices as $inv): ?>
          <tr>
            <td><?= e($inv['number']) ?></td>
            <td><?= e(substr((string)($inv['paid_at'] ?? $inv['created_at']), 0, 10)) ?></td>
            <td><?= e($inv['description']) ?></td>
            <td class="num"><?= e($fmt($inv['amount'], $inv['currency'])) ?></td>
            <td><span class="pill pill-<?= $inv['status'] === 'paid' ? 'active' : ($inv['status'] === 'failed' ? 'suspended' : 'unpublished') ?>"><?= e($inv['status']) ?></span></td>
            <td><a href="/dashboard/billing/invoices/<?= (int)$inv['id'] ?>" target="_blank">PDF</a></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endif; ?>
</section>
