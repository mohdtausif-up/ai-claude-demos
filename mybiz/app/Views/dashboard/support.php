<h1>Support</h1>
<p class="muted">Quick answers live in the <a href="/help" target="_blank">help centre</a>. <?= $plan['is_default'] ? 'Free plan: we reply within a few business days.' : 'Your plan includes priority support.' ?></p>
<?php if ($notice = \App\Core\Session::flash('notice')): ?><div class="alert"><?= e($notice) ?></div><?php endif; ?>
<form method="post" action="/dashboard/support" class="panel">
  <?= csrf_field() ?>
  <h2>New ticket</h2>
  <div class="grid-2">
    <label>Subject <input name="subject" maxlength="190" required></label>
    <label>Site (optional) <select name="site_id"><option value="">—</option><?php foreach ($sites as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
  </div>
  <label>How can we help? <textarea name="body" rows="5" maxlength="5000" required></textarea></label>
  <button class="btn btn-primary">Send</button>
</form>
<section class="panel">
  <h2>Your tickets</h2>
  <?php if (!$tickets): ?><p class="muted small">No tickets yet.</p><?php endif; ?>
  <table class="tbl small">
    <?php foreach ($tickets as $t): ?>
      <tr><td><a href="/dashboard/support/<?= (int)$t['id'] ?>">#<?= (int)$t['id'] ?> <?= e($t['subject']) ?></a></td>
        <td><span class="pill pill-<?= $t['status'] === 'solved' ? 'active' : ($t['status'] === 'waiting' ? 'pending' : 'draft') ?>"><?= e($t['status'] === 'waiting' ? 'replied' : $t['status']) ?></span></td>
        <td><?= e($t['updated_at']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
