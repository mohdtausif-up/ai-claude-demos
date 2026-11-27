<h1>Account</h1>
<?php if ($error): ?><div class="alert alert-err"><?= e($error) ?></div><?php endif; ?>
<div class="grid-2 gap">
  <section class="panel">
    <h2>Profile</h2>
    <p><strong><?= e($user['name']) ?></strong><br><span class="muted"><?= e($user['email']) ?></span></p>
    <p class="small muted">Signed in with: <?= e(implode(', ', array_map(fn($i) => ucfirst($i['provider']), $identities))) ?></p>
    <p class="small muted">Member since <?= e(substr($user['created_at'], 0, 10)) ?></p>
  </section>
  <section class="panel" id="plan">
    <h2>Your plan</h2>
    <p class="plan-name"><?= e($plan['name']) ?><?= $plan['plan_ends_at'] ? ' <span class="muted small">until ' . e(substr($plan['plan_ends_at'], 0, 10)) . '</span>' : '' ?></p>
    <ul class="usage">
      <li>Sites: <?= (int)$siteCount ?> / <?= (int)($plan['limits']['sites'] ?? 1) === -1 ? '∞' : (int)($plan['limits']['sites'] ?? 1) ?></li>
      <li>Storage: <?= e(round($storageUsed / 1048576, 1)) ?> MB / <?= (int)($plan['limits']['storage_mb'] ?? 50) ?> MB</li>
    </ul>
    <p><a class="btn btn-primary" href="/dashboard/billing">Manage plan &amp; billing</a> <a class="btn" href="/plans">Compare plans</a></p>
    
  </section>
</div>
<section class="panel">
  <h2>Your data</h2>
  <p class="muted small">Download everything BizPage stores about your account and sites — content, enquiries, bookings, reviews, invoices — as a JSON file.</p>
  <a class="btn" href="/dashboard/account/export">Download my data</a>
</section>
<section class="panel danger-zone">
  <h2>Delete account</h2>
  <p>Your sites go offline immediately. You can restore the account by signing in within 30 days; after that all data is permanently deleted.</p>
  <form method="post" action="/dashboard/account/delete" class="inline-form">
    <?= csrf_field() ?>
    <label>Type <strong>DELETE</strong> to confirm <input name="confirm" required autocomplete="off"></label>
    <button class="btn btn-danger">Delete my account</button>
  </form>
</section>
