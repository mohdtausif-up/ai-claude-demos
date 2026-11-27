<?php $m = fn($v, $c = 'USD') => ($c === 'USD' ? '$' : $c . ' ') . number_format((float)$v, 2); ?>
<h1>Billing <span class="pill"><?= e($gateway) ?> gateway</span></h1>
<div class="kpis">
  <div class="stat"><span class="stat-num"><?= e($m($mrr)) ?></span><span class="stat-label">MRR (active + past due)</span></div>
  <div class="stat"><span class="stat-num"><?= e($m($revenue30)) ?></span><span class="stat-label">Revenue, last 30 days</span></div>
  <?php foreach (['active' => 'Active', 'trialing' => 'Trials', 'past_due' => 'Past due', 'cancelled' => 'Cancelled'] as $k => $l): ?>
    <div class="stat"><span class="stat-num"><?= (int)($counts[$k] ?? 0) ?></span><span class="stat-label"><?= e($l) ?></span></div>
  <?php endforeach; ?>
</div>

<section class="panel">
  <div class="collection-head">
    <h2>Subscriptions</h2>
    <form method="get" class="inline-form"><select name="status" data-autosubmit aria-label="Status"><option value="">All</option>
      <?php foreach (['trialing', 'active', 'past_due', 'cancelled', 'expired'] as $s): ?><option <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select><button class="btn-sm">Filter</button></form>
  </div>
  <div class="table-wrap">
    <table class="tbl small">
      <thead><tr><th>#</th><th>User</th><th>Plan</th><th>Status</th><th>Amount</th><th>Period end</th><th>Gateway</th><th>Dunning</th><th></th></tr></thead>
      <?php foreach ($subs as $s): $meta = (array)jdecode($s['meta']); ?>
        <tr>
          <td><?= (int)$s['id'] ?></td>
          <td><a href="/admin/users/<?= (int)$s['user_id'] ?>"><?= e($s['email']) ?></a></td>
          <td><?= e($s['plan_name']) ?> / <?= e($s['interval']) ?></td>
          <td><span class="pill pill-<?= $s['status'] === 'past_due' ? 'suspended' : ($s['status'] === 'active' || $s['status'] === 'trialing' ? 'active' : 'unpublished') ?>"><?= e($s['status']) ?></span><?= $s['cancel_at_period_end'] ? ' <span class="pill">cancels at end</span>' : '' ?></td>
          <td><?= e($m($s['amount'], $s['currency'])) ?></td>
          <td><?= e($s['current_period_end']) ?></td>
          <td><?= e($s['gateway']) ?></td>
          <td><?= (int)$s['failed_attempts'] ?><?= $s['next_attempt_at'] ? ' · retry ' . e(substr($s['next_attempt_at'], 0, 10)) : '' ?></td>
          <td>
            <?php if ($s['gateway'] === 'sandbox' && in_array($s['status'], ['active', 'past_due'], true)): ?>
              <form method="post" action="/admin/billing/subscriptions/<?= (int)$s['id'] ?>/simulate" class="inline-form">
                <?= csrf_field() ?>
                <label class="check-inline small"><input type="checkbox" name="due_now" value="1"> due now</label>
                <button class="btn-sm"><?= !empty($meta['fail_next']) ? 'Next renewal: succeed' : 'Next renewal: fail' ?></button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$subs): ?><tr><td colspan="9" class="muted">No subscriptions.</td></tr><?php endif; ?>
    </table>
  </div>
</section>

<section class="panel">
  <h2>Invoices</h2>
  <div class="table-wrap">
    <table class="tbl small">
      <thead><tr><th>Number</th><th>User</th><th>Description</th><th class="num">Amount</th><th>Status</th><th>Date</th><th>Ref</th><th></th></tr></thead>
      <?php foreach ($invoices as $i): ?>
        <tr>
          <td><?= e($i['number']) ?></td>
          <td><?= e($i['email']) ?></td>
          <td><?= e($i['description']) ?><?= (float)$i['discount'] > 0 ? ' <span class="muted">(−' . e($m($i['discount'], $i['currency'])) . ' promo)</span>' : '' ?><?= (float)$i['credit'] > 0 ? ' <span class="muted">(−' . e($m($i['credit'], $i['currency'])) . ' credit)</span>' : '' ?></td>
          <td class="num"><?= e($m($i['amount'], $i['currency'])) ?></td>
          <td><span class="pill pill-<?= $i['status'] === 'paid' ? 'active' : ($i['status'] === 'failed' ? 'suspended' : 'unpublished') ?>"><?= e($i['status']) ?></span><?= (int)$i['attempts'] > 1 ? ' ×' . (int)$i['attempts'] : '' ?></td>
          <td><?= e(substr((string)($i['paid_at'] ?? $i['created_at']), 0, 10)) ?></td>
          <td><code><?= e(mb_substr((string)$i['gateway_ref'], 0, 22)) ?></code></td>
          <td><?php if ($i['status'] === 'paid' && (float)$i['amount'] > 0): ?>
            <form method="post" action="/admin/billing/invoices/<?= (int)$i['id'] ?>/refund"><?= csrf_field() ?><button class="btn-sm btn-ghost danger" data-confirm="Refund <?= e($m($i['amount'], $i['currency'])) ?>?">Refund</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</section>

<section class="panel">
  <h2>Webhook log</h2>
  <table class="tbl small"><?php foreach ($webhooks as $w): ?><tr><td><?= e($w['created_at']) ?></td><td><?= e($w['gateway']) ?></td><td><?= e($w['type']) ?></td><td><code><?= e($w['event_id']) ?></code></td><td><?= e($w['status']) ?></td><td><?= e((string)$w['error']) ?></td></tr><?php endforeach; ?></table>
</section>
