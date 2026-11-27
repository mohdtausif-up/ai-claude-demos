<?php
/** @var array $site @var array $user @var string $status @var int $cap @var array $config @var ?array $connection @var array $posts @var string $driver @var bool $canEdit @var bool $isOwner */
$siteId = (int)$site['id'];
$base = '/api/sites/' . $siteId . '/social';
$labels = ['queued' => 'Waiting', 'sent' => 'Posted', 'simulated' => 'Simulated', 'failed' => 'Failed', 'cancelled' => 'Cancelled'];
$pillFor = ['queued' => 'pending', 'sent' => 'active', 'simulated' => 'active', 'failed' => 'suspended', 'cancelled' => ''];
?>
<h1>Social posting</h1>
<p class="muted">When you add an offer or event, BizPage can share it to your Facebook Page. You can also write a post by hand.</p>

<?php if ($status !== 'on'): ?>
  <section class="panel">
    <h2>Available on the Business plan</h2>
    <p><?= $status === 'locked' ? 'Social auto-post is included in the Business plan.' : 'Social auto-post is turned off for your account.' ?></p>
    <a class="btn btn-primary" href="/dashboard/billing">View plans</a>
  </section>
<?php else: ?>

  <section class="panel">
    <h2>Facebook Page</h2>
    <?php if ($connection): ?>
      <p>
        Connected to <strong><?= e($connection['page_name'] ?: 'Facebook Page') ?></strong>
        <span class="pill pill-<?= $connection['status'] === 'error' ? 'suspended' : 'active' ?>"><?= $connection['status'] === 'error' ? 'Needs attention' : 'Connected' ?></span>
      </p>
      <?php if ($connection['last_error']): ?><p class="alert alert-err"><?= e($connection['last_error']) ?></p><?php endif; ?>
      <?php if ($isOwner): ?>
        <button type="button" class="btn btn-sm" data-action-endpoint="<?= e($base . '/disconnect') ?>" data-confirm="Disconnect this Page? Waiting posts will be cancelled." data-reload>Disconnect</button>
      <?php endif; ?>
    <?php elseif ($isOwner): ?>
      <p class="small muted">Use a Page access token with permission to post to your Page. Tokens are encrypted when stored.</p>
      <form data-json-form data-endpoint="<?= e($base . '/connect') ?>" data-reload>
        <label>Page ID <input name="page_id" inputmode="numeric" maxlength="20" required autocomplete="off"></label>
        <label>Page access token <input name="token" type="password" maxlength="600" required autocomplete="new-password"></label>
        <button class="btn btn-primary" type="submit">Connect Page</button>
        <p class="small" data-msg role="status"></p>
      </form>
    <?php else: ?>
      <p class="muted">Only the site owner can connect a Facebook Page.</p>
    <?php endif; ?>
    <p class="small muted">Sending mode: <?= $driver === 'facebook_graph' ? 'live to Facebook' : 'simulated (posts are recorded but not sent)' ?>.</p>
  </section>

  <section class="panel">
    <h2>Auto-post settings</h2>
    <form data-json-form data-endpoint="<?= e($base . '/settings') ?>" data-reload <?= $canEdit ? '' : 'data-disabled' ?>>
      <label class="check"><input type="checkbox" name="enabled" <?= $config['enabled'] ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> Post automatically when I add an item</label>
      <fieldset>
        <legend class="small">What to share</legend>
        <label class="check"><input type="checkbox" name="include[]" value="offers" <?= in_array('offers', $config['include'], true) ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> New offers</label>
        <label class="check"><input type="checkbox" name="include[]" value="events" <?= in_array('events', $config['include'], true) ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> New events</label>
      </fieldset>
      <p class="small muted">Up to <?= $cap === -1 ? 'unlimited' : (int)$cap ?> posts per day. Extra posts wait until the next day.</p>
      <?php if ($canEdit): ?><button class="btn btn-sm" type="submit">Save settings</button><?php endif; ?>
      <p class="small" data-msg role="status"></p>
    </form>
  </section>

  <?php if ($canEdit && $connection): ?>
  <section class="panel">
    <h2>Post now</h2>
    <form data-json-form data-endpoint="<?= e($base . '/posts') ?>" data-reload>
      <label>Message <textarea name="message" rows="3" maxlength="480" required></textarea></label>
      <button class="btn btn-primary" type="submit">Add to queue</button>
      <p class="small" data-msg role="status"></p>
    </form>
  </section>
  <?php endif; ?>

  <section class="panel" data-api-base="<?= e($base) ?>">
    <h2>Queue &amp; history</h2>
    <?php if (!$posts): ?>
      <p class="empty">Nothing has been posted yet.</p>
    <?php else: ?>
      <table class="tbl small">
        <thead><tr><th>Message</th><th>Status</th><th>When</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($posts as $p): ?>
          <tr>
            <td><?= e(mb_substr($p['message'], 0, 140)) ?>
              <?php if ($p['last_error']): ?><br><span class="muted">Last error: <?= e($p['last_error']) ?></span><?php endif; ?></td>
            <td><span class="pill pill-<?= e($pillFor[$p['status']] ?? '') ?>"><?= e($labels[$p['status']] ?? $p['status']) ?></span>
              <?php if ($p['status'] === 'queued' && (int)$p['attempts'] > 0): ?><br><span class="muted">Attempt <?= (int)$p['attempts'] ?></span><?php endif; ?></td>
            <td><?= e(substr((string)($p['sent_at'] ?: $p['created_at']), 0, 16)) ?></td>
            <td>
              <?php if ($canEdit && $p['status'] === 'queued'): ?>
                <button type="button" class="btn btn-sm" data-action-endpoint="<?= e($base . '/posts/' . (int)$p['id'] . '/cancel') ?>" data-reload>Cancel</button>
              <?php elseif ($canEdit && $p['status'] === 'failed'): ?>
                <button type="button" class="btn btn-sm" data-action-endpoint="<?= e($base . '/posts/' . (int)$p['id'] . '/retry') ?>" data-reload>Retry</button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
<?php endif; ?>

<script type="module" src="<?= asset('js/phase5-ai-social.js') ?>"></script>
