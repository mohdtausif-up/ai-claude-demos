<h1>New feature</h1>
<p class="muted">Creates a capability feature: a folder <code>app/Features/{key}</code> with its definition, registered as an active feature. Its tier, limits and plan access are then managed under <a href="/admin/features">Feature registry</a> and <a href="/admin/plans">Plans</a>. Keys are permanent and cannot be reused.</p>
<form method="post" action="/admin/features/new" class="panel">
  <?= csrf_field() ?>
  <div class="grid-2">
    <label>Key (lowercase, e.g. <code>loyalty_cards</code>)
      <input name="key" required maxlength="40" pattern="[a-z][a-z0-9_]{2,39}" autocomplete="off"></label>
    <label>Name <input name="name" required minlength="2" maxlength="100"></label>
    <label>Default tier
      <select name="default_tier"><?php foreach ($tiers as $t): ?><option value="<?= e($t) ?>" <?= $t === 'premium' ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
    </label>
    <label>Icon (word, e.g. <code>star</code>) <input name="icon" maxlength="40" value="menu" pattern="[a-z-]{1,40}"></label>
  </div>
  <label>Description <input name="description" maxlength="255"></label>
  <label>Default limits (JSON object, optional) <input name="default_limits" class="json-input" placeholder='{"items": 5}'></label>
  <p class="fine">Limits use whole numbers (<code>-1</code> = unlimited) or <code>true</code>/<code>false</code>.</p>
  <div class="form-actions"><button class="btn btn-primary">Create feature</button> <a class="btn btn-ghost" href="/admin/features">Cancel</a></div>
</form>
