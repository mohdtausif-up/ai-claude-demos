<?php /** @var array $site, $scopes, $events, $keys, $hooks, $deliveries, $baseUrl, $allowed, $newToken, $newSecret, $notice, $maxKeys, $maxHooks */
$sid = (int)$site['id'];
$statusPill = fn(string $s) => '<span class="pill pill-' . ($s === 'delivered' || $s === 'active' ? 'active' : ($s === 'pending' || $s === 'sending' ? 'pending' : 'draft')) . '">' . e($s) . '</span>';
?>
<p class="muted small"><a href="/dashboard/sites/<?= $sid ?>">← Back to <?= e($site['name']) ?></a> · <a href="/docs/api" target="_blank" rel="noopener">Developer docs</a></p>
<h1>API &amp; webhooks</h1>
<p class="muted">Connect your business to your other tools. Read your menu, events and reviews, send enquiries from your own systems, and get notified the moment something happens — or connect Zapier / Make without writing code.</p>

<?php if ($notice): ?><div class="alert" role="status"><?= e($notice) ?></div><?php endif; ?>

<?php if (!$allowed): ?>
  <section class="panel">
    <h2>Available on the Business plan</h2>
    <p class="muted">API keys, webhooks and Zapier / Make connections are part of the Business plan.</p>
    <p><a class="btn btn-primary" href="/plans">See plans</a></p>
  </section>
<?php endif; ?>

<?php if ($newToken): ?>
  <section class="panel alert-success" role="alert">
    <h2>Your new API key</h2>
    <p><strong>Copy it now.</strong> For your security it will not be shown again. Only a fingerprint is stored.</p>
    <div class="copy-row"><input readonly value="<?= e($newToken) ?>" aria-label="New API key" data-copy-source><button type="button" class="btn btn-primary" data-copy-btn>Copy</button></div>
  </section>
<?php endif; ?>

<?php if ($newSecret): ?>
  <section class="panel alert-success" role="alert">
    <h2>Your webhook signing secret</h2>
    <p><strong>Copy it now.</strong> Use it to verify the <code>BizPage-Signature</code> header on each delivery. It will not be shown again.</p>
    <div class="copy-row"><input readonly value="<?= e($newSecret) ?>" aria-label="Webhook signing secret" data-copy-source><button type="button" class="btn btn-primary" data-copy-btn>Copy</button></div>
  </section>
<?php endif; ?>

<section class="panel">
  <h2>Base URL</h2>
  <p><code><?= e($baseUrl) ?></code> — send <code>Authorization: Bearer &lt;your key&gt;</code>. Rate limit: 120 requests per minute per key.</p>
  <table class="tbl small">
    <thead><tr><th>Method</th><th>Path</th><th>Permission</th></tr></thead>
    <tbody>
      <tr><td>GET</td><td>/v1/site</td><td>read:site</td></tr>
      <tr><td>GET</td><td>/v1/hours</td><td>read:site</td></tr>
      <tr><td>GET</td><td>/v1/catalog?page=1&amp;per_page=25</td><td>read:catalog</td></tr>
      <tr><td>GET</td><td>/v1/events</td><td>read:events</td></tr>
      <tr><td>GET</td><td>/v1/reviews</td><td>read:reviews</td></tr>
      <tr><td>POST</td><td>/v1/leads</td><td>write:leads</td></tr>
      <tr><td>POST</td><td>/v1/hooks</td><td>webhooks:manage (Zapier / Make)</td></tr>
      <tr><td>POST</td><td>/v1/hooks/{id}/unsubscribe</td><td>webhooks:manage</td></tr>
      <tr><td>GET</td><td>/v1/hooks/samples?event=…</td><td>webhooks:manage</td></tr>
    </tbody>
  </table>
</section>

<section class="panel">
  <h2>API keys</h2>
  <?php if (!$keys): ?><p class="muted small">No keys yet.</p><?php else: ?>
    <table class="tbl small">
      <thead><tr><th>Name</th><th>Key</th><th>Permissions</th><th>Last used</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($keys as $k): ?>
        <tr>
          <td><?= e($k['name']) ?></td>
          <td><code>bzk_<?= e($k['key_prefix']) ?>_••••</code></td>
          <td class="small"><?= e(implode(', ', $k['scopes'])) ?></td>
          <td><?= e($k['last_used_at'] ?: 'Never') ?></td>
          <td><?= $k['revoked_at'] ? '<span class="pill">revoked</span>' : '<span class="pill pill-active">active</span>' ?></td>
          <td><?php if (!$k['revoked_at']): ?>
            <form method="post" action="/dashboard/sites/<?= $sid ?>/api/keys/<?= (int)$k['id'] ?>/revoke">
              <?= csrf_field() ?><button class="btn btn-sm" data-confirm="Revoke this key? Anything using it will stop working, and webhooks created with it will be paused.">Revoke</button>
            </form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
  <?php if ($allowed): ?>
  <form method="post" action="/dashboard/sites/<?= $sid ?>/api/keys" class="stack">
    <?= csrf_field() ?>
    <h3>Create a key</h3>
    <label>Name <input name="name" maxlength="80" placeholder="e.g. Website sync" required></label>
    <fieldset><legend>Permissions</legend>
      <?php foreach ($scopes as $code => $label): ?>
        <label class="check"><input type="checkbox" name="scopes[]" value="<?= e($code) ?>" <?= in_array($code, ['read:site', 'read:catalog'], true) ? 'checked' : '' ?>> <code><?= e($code) ?></code> — <?= e($label) ?></label>
      <?php endforeach; ?>
    </fieldset>
    <button class="btn btn-primary">Create API key</button>
    <p class="fine muted">You can have up to <?= (int)$maxKeys ?> active keys. Keys are tied to this business only.</p>
  </form>
  <?php endif; ?>
</section>

<section class="panel">
  <h2>Webhooks &amp; Zapier / Make</h2>
  <p class="muted small">We send a signed <code>POST</code> with JSON to your address when an event happens. Verify <code>BizPage-Signature</code> (HMAC-SHA256 of <code>timestamp.body</code>). Failed deliveries are retried 5 times over about 14 hours. Addresses must be public <code>https://</code>.</p>
  <?php if (!$hooks): ?><p class="muted small">No webhooks yet.</p><?php else: ?>
    <table class="tbl small">
      <thead><tr><th>Endpoint</th><th>Events</th><th>Last result</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($hooks as $h): $base = '/dashboard/sites/' . $sid . '/api/hooks/' . (int)$h['id']; ?>
        <tr>
          <td><code><?= e($h['url']) ?></code><?= $h['api_key_id'] ? '<br><span class="fine muted">created by Zapier / Make</span>' : '' ?></td>
          <td class="small"><?= e(implode(', ', $h['events'])) ?></td>
          <td class="small"><?= $h['last_delivered_at'] ? 'OK ' . e($h['last_delivered_at']) : '—' ?><?= $h['last_error'] ? '<br><span class="muted">' . e($h['last_error']) . '</span>' : '' ?></td>
          <td><?= $h['status'] === 'active' ? '<span class="pill pill-active">active</span>' : '<span class="pill">paused</span>' ?></td>
          <td class="actions">
            <form method="post" action="<?= $base ?>/test"><?= csrf_field() ?><button class="btn btn-sm">Send test</button></form>
            <form method="post" action="<?= $base ?>/status"><?= csrf_field() ?><input type="hidden" name="active" value="<?= $h['status'] === 'active' ? '0' : '1' ?>"><button class="btn btn-sm"><?= $h['status'] === 'active' ? 'Pause' : 'Resume' ?></button></form>
            <form method="post" action="<?= $base ?>/rotate"><?= csrf_field() ?><button class="btn btn-sm" data-confirm="Rotate the signing secret? The old one stops working immediately.">Rotate secret</button></form>
            <form method="post" action="<?= $base ?>/delete"><?= csrf_field() ?><button class="btn btn-sm btn-danger" data-confirm="Remove this webhook?">Remove</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
  <?php if ($allowed): ?>
  <form method="post" action="/dashboard/sites/<?= $sid ?>/api/hooks" class="stack">
    <?= csrf_field() ?>
    <h3>Add a webhook</h3>
    <label>Endpoint URL <input type="url" name="url" maxlength="500" placeholder="https://example.com/hooks/bizpage" required></label>
    <fieldset><legend>Events</legend>
      <?php foreach ($events as $code => $label): ?>
        <label class="check"><input type="checkbox" name="events[]" value="<?= e($code) ?>" checked> <code><?= e($code) ?></code> — <?= e($label) ?></label>
      <?php endforeach; ?>
    </fieldset>
    <button class="btn btn-primary">Add webhook</button>
    <p class="fine muted">Up to <?= (int)$maxHooks ?> endpoints per business. For Zapier or Make, use their BizPage app instead — it creates these for you.</p>
  </form>
  <?php endif; ?>
</section>

<section class="panel">
  <h2>Delivery log</h2>
  <?php if (!$deliveries): ?><p class="muted small">Nothing sent yet.</p><?php else: ?>
    <table class="tbl small">
      <thead><tr><th>Time (UTC)</th><th>Event</th><th>Status</th><th>Attempts</th><th>HTTP</th><th>Detail</th></tr></thead>
      <tbody>
      <?php foreach ($deliveries as $d): ?>
        <tr>
          <td><?= e($d['created_at']) ?></td>
          <td><code><?= e($d['event']) ?></code></td>
          <td><?= $statusPill($d['status']) ?></td>
          <td><?= (int)$d['attempts'] ?></td>
          <td><?= $d['response_code'] ? (int)$d['response_code'] : '—' ?></td>
          <td class="small muted"><?= $d['status'] === 'pending' ? 'retry at ' . e($d['next_attempt_at']) : e((string)$d['last_error']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
