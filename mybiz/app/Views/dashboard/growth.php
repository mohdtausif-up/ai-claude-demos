<?php
/** @var array $site, $entitlements, $experiment, $experimentStats, $pastExperiments, $media, $referrals, $canEdit */
$sid = (int)$site['id'];
$base = '/dashboard/sites/' . $sid . '/growth';
$disabled = $canEdit ? '' : 'disabled';
$pct = fn($r) => number_format($r * 100, 1) . '%';
?>
<h1>Growth tools</h1>
<p class="muted">Experiments, referrals, alerts and directory placement for <strong><?= e($site['name']) ?></strong>.</p>

<?php if (!empty($notice)): ?><p class="notice notice-ok" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if (!empty($error)): ?><p class="notice notice-error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (!$canEdit): ?><p class="notice">Your role on this site is read-only for growth tools.</p><?php endif; ?>

<!-- ================================================================ G14 A/B test -->
<section class="panel" id="ab">
  <h2>Hero A/B test</h2>
  <?php if (!$entitlements['ab_test']): ?>
    <p class="muted">A/B testing is available on the Business plan.</p>
  <?php elseif ($experiment): ?>
    <?php $A = $experimentStats['A']; $B = $experimentStats['B']; $t = \App\Services\Experiments::ztest($A['converted'], $A['visitors'], $B['converted'], $B['visitors']); ?>
    <p>Running since <?= e(substr($experiment['started_at'], 0, 16)) ?> UTC · <?= (int)$experiment['split_pct'] ?>% of visitors see version B · needs <?= (int)$experiment['min_sample'] ?> visitors per version to decide.</p>
    <table class="tbl small">
      <thead><tr><th>Version</th><th>Hero</th><th>Visitors</th><th>Calls, WhatsApp &amp; directions</th><th>Conversion</th></tr></thead>
      <tr><td>A (current)</td><td>Your current tagline and photo</td><td><?= (int)$A['visitors'] ?></td><td><?= (int)$A['converted'] ?></td><td><?= $pct($A['rate']) ?></td></tr>
      <tr><td>B (test)</td><td>“<?= e($experiment['b_tagline'] ?: '(same tagline)') ?>”<?= $experiment['b_cover_media_id'] ? ' + new photo' : '' ?></td><td><?= (int)$B['visitors'] ?></td><td><?= (int)$B['converted'] ?></td><td><?= $pct($B['rate']) ?></td></tr>
    </table>
    <p class="fine">Significance: p = <?= number_format($t['p'], 3) ?> (a winner is picked automatically at p &lt; 0.05 once both versions have enough visitors). Visitors are counted per network per day; no tracking cookies are used.</p>
    <form method="post" action="<?= $base ?>/experiments/<?= (int)$experiment['id'] ?>/finish" class="actions">
      <?= csrf_field() ?>
      <button name="winner" value="B" class="btn btn-primary" <?= $disabled ?>>Apply B and end</button>
      <button name="winner" value="A" class="btn" <?= $disabled ?>>Keep A and end</button>
      <button name="winner" value="" class="btn btn-ghost" <?= $disabled ?>>End without change</button>
    </form>
  <?php else: ?>
    <p class="muted">Try a second tagline or photo. Each visitor sees one version; the winner is applied automatically when the result is clear.</p>
    <form method="post" action="<?= $base ?>/experiments" class="grid-2">
      <?= csrf_field() ?>
      <label>Version B tagline (leave blank to keep yours) <input name="b_tagline" maxlength="160" <?= $disabled ?>></label>
      <label>Version B photo (optional)
        <select name="b_cover_media_id" <?= $disabled ?>>
          <option value="">Keep the current photo</option>
          <?php foreach ($media as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e(basename((string)$m['path'])) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Share of visitors who see B <input type="number" name="split_pct" min="10" max="90" value="50" <?= $disabled ?>></label>
      <label>Visitors needed per version <input type="number" name="min_sample" min="50" max="5000" value="200" <?= $disabled ?>></label>
      <div><button class="btn btn-primary" <?= $disabled ?>>Start test</button></div>
    </form>
  <?php endif; ?>
  <?php if ($pastExperiments): ?>
    <h3>Recent tests</h3>
    <ul class="plain-list">
      <?php foreach ($pastExperiments as $p): ?>
        <li><?= e(substr((string)$p['ended_at'], 0, 10)) ?> — <?= $p['winner'] ? 'Version ' . e($p['winner']) . ' won' : 'no winner' ?> (<?= e($p['decided_by']) ?>)</li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<!-- ================================================================ G11 Visitor referrals -->
<section class="panel" id="referrals">
  <h2>Visitor referrals</h2>
  <?php if (!$entitlements['visitor_referrals']): ?>
    <p class="muted">Visitor referrals are available on the Business plan.</p>
  <?php else: ?>
    <p>Share link for customers: <a href="<?= e($publicUrl . '/refer') ?>"><?= e($publicUrl . '/refer') ?></a></p>
    <form method="post" action="<?= $base ?>/referrals" class="grid-2">
      <?= csrf_field() ?>
      <label class="check"><input type="checkbox" name="enabled" value="1" <?= $referrals['program']['enabled'] ? 'checked' : '' ?> <?= $disabled ?>> Referrals on</label>
      <label class="check"><input type="checkbox" name="require_sign_in" value="1" <?= $referrals['program']['require_sign_in'] ? 'checked' : '' ?> <?= $disabled ?>> Friends must sign in with Google (recommended)</label>
      <label>Reward your friends get <input name="reward_text" maxlength="160" value="<?= e($referrals['program']['reward_text']) ?>" placeholder="10% off your first visit" <?= $disabled ?>></label>
      <label>Uses per code <input type="number" name="per_code_limit" min="1" max="1000" value="<?= (int)$referrals['program']['per_code_limit'] ?>" <?= $disabled ?>></label>
      <label>Total uses for this offer <input type="number" name="site_cap" min="1" max="100000" value="<?= (int)$referrals['program']['site_cap'] ?>" <?= $disabled ?>></label>
      <div><button class="btn btn-primary" <?= $disabled ?>>Save referral settings</button></div>
    </form>
    <p class="fine"><?= (int)$referrals['codes'] ?> customer codes · <?= (int)$referrals['redeemed'] ?> redeemed · <?= (int)$referrals['remaining'] ?> uses left in total. BizPage records the redemption; the business honours the reward in person.</p>
    <?php if ($referrals['top']): ?>
      <table class="tbl small"><thead><tr><th>Code</th><th>Uses</th></tr></thead>
        <?php foreach ($referrals['top'] as $c): ?><tr><td><code><?= e($c['code']) ?></code></td><td><?= (int)$c['uses'] ?></td></tr><?php endforeach; ?>
      </table>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- ================================================================ V06 Push alerts -->
<section class="panel" id="push">
  <h2>Push alerts</h2>
  <?php if (!$entitlements['web_push']): ?>
    <p class="muted">Push alerts are available on the Business plan.</p>
  <?php elseif (!$pushEnabled): ?>
    <p class="muted">Push alerts are not configured on this server yet (VAPID keys missing).</p>
  <?php else: ?>
    <p><?= (int)$pushSubscribers ?> visitors subscribed · sent today <?= (int)$pushSentToday ?> of <?= $pushLimit < 0 ? 'unlimited' : $pushLimit ?>. Visitors subscribe at <a href="<?= e($publicUrl . '/alerts') ?>"><?= e($publicUrl . '/alerts') ?></a>.</p>
    <form method="post" action="<?= $base ?>/push" class="grid-2">
      <?= csrf_field() ?>
      <label>Title (up to 60) <input name="title" maxlength="60" required placeholder="New: Sunday brunch special" <?= $disabled ?>></label>
      <label>Link <input name="url" maxlength="255" placeholder="/ or an https:// link" <?= $disabled ?>></label>
      <label class="span-2">Message (up to 180) <textarea name="body" maxlength="180" rows="2" <?= $disabled ?>></textarea></label>
      <div><button class="btn btn-primary" <?= $disabled ?>>Send alert</button></div>
    </form>
    <?php if ($pushCampaigns): ?>
      <table class="tbl small"><thead><tr><th>Sent</th><th>Title</th><th>Delivered</th><th>Failed</th></tr></thead>
        <?php foreach ($pushCampaigns as $c): ?><tr><td><?= e(substr($c['created_at'], 0, 16)) ?></td><td><?= e($c['title']) ?></td><td><?= (int)$c['delivered'] ?></td><td><?= (int)$c['failed'] ?></td></tr><?php endforeach; ?>
      </table>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- ================================================================ G20 Sponsored slot -->
<section class="panel" id="sponsored">
  <h2>Sponsored directory slot</h2>
  <?php if (!$entitlements['sponsored_listing']): ?>
    <p class="muted">Sponsored listings are available on the Business plan.</p>
  <?php else: ?>
    <p class="muted">Sponsored listings rank first in your category and city and carry a “Sponsored” label. The price is <?= e($sponsorCurrency) ?> <?= number_format($sponsorPrice / 100, 2) ?> per month, billed by invoice; BizPage activates the slot after payment is confirmed.</p>
    <form method="post" action="<?= $base ?>/sponsorship" class="grid-2">
      <?= csrf_field() ?>
      <label>Start date <input type="date" name="starts_at" required <?= $disabled ?>></label>
      <label>End date <input type="date" name="ends_at" required <?= $disabled ?>></label>
      <div><button class="btn btn-primary" <?= $disabled ?>>Request slot</button></div>
    </form>
    <?php if ($sponsorships): ?>
      <table class="tbl small"><thead><tr><th>Dates (UTC)</th><th>Status</th><th>Amount</th><th></th></tr></thead>
        <?php foreach ($sponsorships as $s): ?>
          <tr>
            <td><?= e(substr($s['starts_at'], 0, 10)) ?> → <?= e(substr($s['ends_at'], 0, 10)) ?></td>
            <td><span class="pill"><?= e($s['status']) ?></span></td>
            <td><?= e($s['currency']) ?> <?= number_format($s['amount_minor'] / 100, 2) ?></td>
            <td><?php if ($s['status'] === 'requested'): ?>
              <form method="post" action="<?= $base ?>/sponsorship/<?= (int)$s['id'] ?>/cancel"><?= csrf_field() ?><button class="btn btn-sm" <?= $disabled ?>>Cancel</button></form>
            <?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>
  <?php endif; ?>
</section>
