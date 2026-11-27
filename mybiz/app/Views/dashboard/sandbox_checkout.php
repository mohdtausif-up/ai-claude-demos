<div class="err-emoji">🧪</div>
<h1>Sandbox checkout</h1>
<p class="muted">This simulates a hosted payment page. No real card is charged.</p>
<table class="tbl small" style="text-align:left;margin:16px 0">
  <tr><th>Plan</th><td><?= e($c['plan_name']) ?> (<?= e($c['interval']) ?>ly)</td></tr>
  <tr><th>Price</th><td><?= e($c['currency']) ?> <?= e(number_format((float)$c['list_amount'], 2)) ?></td></tr>
  <?php if ((float)$c['discount'] > 0): ?><tr><th>Promo discount</th><td>− <?= e(number_format((float)$c['discount'], 2)) ?></td></tr><?php endif; ?>
  <?php if ((float)$c['credit'] > 0): ?><tr><th>Credit for unused time</th><td>− <?= e(number_format((float)$c['credit'], 2)) ?></td></tr><?php endif; ?>
  <tr><th>Due today</th><td><strong><?= e($c['currency']) ?> <?= e(number_format((float)$c['amount'], 2)) ?></strong></td></tr>
</table>
<?php if ($c['status'] !== 'pending'): ?>
  <div class="alert">This checkout is already <?= e($c['status']) ?>.</div>
  <a class="btn" href="/dashboard/billing">Back to billing</a>
<?php else: ?>
  <form method="post" action="/billing/sandbox/<?= e($c['ref']) ?>">
    <?= csrf_field() ?>
    <button class="btn btn-primary btn-block" name="outcome" value="pay">Pay <?= e($c['currency']) ?> <?= e(number_format((float)$c['amount'], 2)) ?> (test card succeeds)</button>
    <button class="btn btn-block" style="margin-top:8px" name="outcome" value="decline">Simulate a declined card</button>
  </form>
  <p><a class="small" href="/dashboard/billing?msg=cancel_checkout">Cancel and go back</a></p>
<?php endif; ?>
