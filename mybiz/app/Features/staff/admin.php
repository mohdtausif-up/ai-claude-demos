<?php
use App\Core\DB;
use App\Services\Members;
/** @var array $site @var array $ent */
$members = DB::all("SELECT m.*, u.name FROM site_members m LEFT JOIN users u ON u.id = m.user_id WHERE m.site_id = ? AND m.status <> 'revoked' ORDER BY m.id", [$site['id']]);
$seats = (int)($ent['limits']['seats'] ?? 0);
$isOwner = ($site['_role'] ?? 'owner') === 'owner';
?>
<div class="panel">
  <div class="collection-head"><h2>Team</h2><span class="muted small"><?= count($members) ?> / <?= $seats === -1 ? '∞' : $seats ?> seats</span></div>
  <p class="muted small"><?php foreach (Members::ROLES as $d): ?><span class="d-block">• <?= e($d) ?></span><?php endforeach; ?> Only the owner can change billing, the page link, delete or duplicate the site.</p>
  <table class="tbl small">
    <thead><tr><th>Person</th><th>Role</th><th>Status</th><th></th></tr></thead>
    <tr><td><strong>Owner</strong></td><td>owner</td><td>active</td><td></td></tr>
    <?php foreach ($members as $m): ?>
      <tr data-member-id="<?= (int)$m['id'] ?>">
        <td><?= e($m['name'] ?: $m['email']) ?><span class="d-block muted"><?= e($m['email']) ?></span></td>
        <td><?= e($m['role']) ?></td>
        <td><span class="pill pill-<?= $m['status'] === 'active' ? 'active' : 'pending' ?>"><?= e($m['status']) ?></span></td>
        <td><?php if ($isOwner): ?><button type="button" class="btn-sm btn-ghost danger" data-member-revoke>Remove</button><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php if ($isOwner): ?>
<form class="panel inline-form" data-member-invite>
  <h2 style="width:100%">Invite someone</h2>
  <label>Email <input type="email" name="email" required></label>
  <label>Role <select name="role"><?php foreach (Members::ROLES as $k => $d): ?><option value="<?= $k ?>"><?= e(ucfirst($k)) ?></option><?php endforeach; ?></select></label>
  <button class="btn btn-primary">Send invite</button>
  <span class="form-msg" role="status"></span>
</form>
<?php endif; ?>
