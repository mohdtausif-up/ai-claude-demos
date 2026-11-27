<?php
/** @var array $site @var string $status @var array $settings @var array $columns @var array $labels @var array $transitions @var ?string $notice @var ?string $error @var bool $can_edit @var bool $can_moderate */
use App\Services\Orders;
?>
<p><a href="/dashboard/sites/<?= (int)$site['id'] ?>">← <?= e($site['name']) ?></a></p>
<h1>Order requests</h1>
<?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-err"><?= e($error) ?></div><?php endif; ?>

<?php if ($status !== 'on'): ?>
  <section class="panel">
    <p>Order requests are part of the Premium plan. <a href="/dashboard/billing">See plans</a>.</p>
  </section>
<?php else: ?>
  <?php if ($can_edit): ?>
  <details class="panel">
    <summary><strong>Order form settings</strong></summary>
    <form method="post" action="/dashboard/sites/<?= (int)$site['id'] ?>/orders/settings">
      <?= csrf_field() ?>
      <label>Intro text <textarea name="intro" rows="2" maxlength="500"><?= e($settings['intro']) ?></textarea></label>
      <div class="grid-2">
        <label>Button text <input name="cta" maxlength="40" value="<?= e($settings['cta']) ?>"></label>
        <label>Minimum notice (hours) <input type="number" name="notice_hours" min="0" max="168" value="<?= (int)$settings['notice_hours'] ?>"></label>
      </div>
      <label><input type="checkbox" name="use_catalog" value="1" <?= $settings['use_catalog'] ? 'checked' : '' ?>> Let customers pick items from my catalog</label>
      <label><input type="checkbox" name="pickup" value="1" <?= $settings['pickup'] ? 'checked' : '' ?>> Ask for a pickup time</label>
      <button class="btn btn-primary">Save settings</button>
    </form>
  </details>
  <?php endif; ?>

  <div class="order-board" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:start">
    <?php foreach (Orders::STATUSES as $st): ?>
      <section class="panel">
        <h2 style="font-size:1rem"><?= e($labels[$st]) ?> <span class="muted">(<?= count($columns[$st]) ?>)</span></h2>
        <?php if (!$columns[$st]): ?><p class="muted small">None.</p><?php endif; ?>
        <?php foreach ($columns[$st] as $o): $items = jdecode($o['items'], []); $next = $transitions[$st] ?? []; ?>
          <article class="card" style="margin-bottom:10px">
            <div class="card-body">
              <strong><?= e($o['ref']) ?></strong> · <?= e($o['customer_name']) ?>
              <p class="small"><?= e(Orders::describeItems($items)) ?></p>
              <p class="small muted"><?= e($o['phone']) ?><?= $o['email'] ? ' · ' . e($o['email']) : '' ?></p>
              <?php if ($o['pickup_at']): ?><p class="small">Pickup: <?= e($o['pickup_at']) ?> UTC</p><?php endif; ?>
              <?php if ($o['notes']): ?><p class="small"><?= nl2br(e($o['notes'])) ?></p><?php endif; ?>
              <?php if ($can_moderate): ?>
                <form method="post" action="/dashboard/sites/<?= (int)$site['id'] ?>/orders/<?= (int)$o['id'] ?>" class="small">
                  <?= csrf_field() ?>
                  <?php if ($next): ?>
                    <label>Move to
                      <select name="status">
                        <option value="<?= e($st) ?>" selected><?= e($labels[$st]) ?> (current)</option>
                        <?php foreach ($next as $n): ?><option value="<?= e($n) ?>"><?= e($labels[$n]) ?></option><?php endforeach; ?>
                      </select>
                    </label>
                  <?php endif; ?>
                  <label>Note to customer <input name="note" maxlength="500" value="<?= e($o['owner_note']) ?>"></label>
                  <button class="btn-sm">Save</button>
                </form>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </section>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
