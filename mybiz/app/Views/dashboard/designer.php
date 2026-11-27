<?php
/** @var ?array $designer @var array $items @var ?array $editing @var array $hero @var array $cards @var array $tiers @var array $labels @var ?string $notice @var ?string $error @var array $errors */
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
$layout = $editing['layout_arr'] ?? ['hero' => 'center', 'cards' => 'grid'];
?>
<p><a href="/dashboard">← My sites</a></p>
<h1>Designer · template marketplace</h1>
<p class="muted">Design a page layout and submit it. Once approved and published, it appears in every owner's template picker. Revenue share is tracked for your account; payouts are arranged separately.</p>
<?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-err"><?= e($error) ?></div><?php endif; ?>

<section class="panel">
  <h2>1. Designer profile</h2>
  <form method="post" action="/dashboard/designer">
    <?= csrf_field() ?>
    <div class="grid-2">
      <label>Display name * <input name="display_name" maxlength="100" required value="<?= e($designer['display_name'] ?? '') ?>"><?= $err('display_name') ?></label>
      <label>Contact email * <input type="email" name="contact_email" maxlength="190" required value="<?= e($designer['contact_email'] ?? '') ?>"><?= $err('contact_email') ?></label>
    </div>
    <label>Website (https) <input type="url" name="website" maxlength="255" value="<?= e($designer['website'] ?? '') ?>" placeholder="https://"><?= $err('website') ?></label>
    <button class="btn btn-primary">Save profile</button>
  </form>
</section>

<?php if ($designer): ?>
<section class="panel">
  <h2><?= $editing ? 'Edit template #' . (int)$editing['id'] : '2. New template' ?></h2>
  <form method="post" action="/dashboard/designer/templates" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
    <div class="grid-2">
      <label>Title * <input name="title" minlength="3" maxlength="100" required value="<?= e($editing['title'] ?? '') ?>"><?= $err('title') ?></label>
      <label>Tier
        <select name="tier"><?php foreach ($tiers as $t): ?><option value="<?= e($t) ?>" <?= ($editing['tier'] ?? 'premium') === $t ? 'selected' : '' ?>><?= e(ucfirst($t)) ?></option><?php endforeach; ?></select>
        <?= $err('tier') ?>
      </label>
      <label>Hero style *
        <select name="hero" required><?php foreach ($hero as $h): ?><option value="<?= e($h) ?>" <?= $layout['hero'] === $h ? 'selected' : '' ?>><?= e(ucfirst($h)) ?></option><?php endforeach; ?></select>
        <?= $err('hero') ?>
      </label>
      <label>Card layout *
        <select name="cards" required><?php foreach ($cards as $c): ?><option value="<?= e($c) ?>" <?= $layout['cards'] === $c ? 'selected' : '' ?>><?= e(ucfirst($c)) ?></option><?php endforeach; ?></select>
        <?= $err('cards') ?>
      </label>
    </div>
    <label>Description <textarea name="description" rows="2" maxlength="255"><?= e($editing['description'] ?? '') ?></textarea></label>
    <label>Preview image (JPG, PNG, WebP or GIF, max 5 MB) <input type="file" name="preview" accept="image/jpeg,image/png,image/webp,image/gif"></label>
    <button class="btn btn-primary">Save draft</button>
  </form>
</section>

<section class="panel">
  <h2>Your submissions</h2>
  <?php if (!$items): ?><p class="muted small">No templates yet.</p><?php endif; ?>
  <table class="tbl small">
    <?php foreach ($items as $it): ?>
      <tr>
        <td><?= e($it['title']) ?></td>
        <td><span class="pill"><?= e($labels[$it['status']] ?? $it['status']) ?></span><?php if ($it['review_note']): ?><br><span class="muted">Note: <?= e($it['review_note']) ?></span><?php endif; ?></td>
        <td class="num"><?= e(number_format((float)$it['revenue_share_pct'], 0)) ?>% share</td>
        <td>
          <?php if (in_array($it['status'], ['draft', 'rejected'], true)): ?>
            <a href="/dashboard/designer?edit=<?= (int)$it['id'] ?>">Edit</a>
            <form method="post" action="/dashboard/designer/templates/<?= (int)$it['id'] ?>/submit" class="inline-form">
              <?= csrf_field() ?><button class="btn-sm">Submit for review</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>
