<h1>Help-centre articles</h1>
<p class="muted">Markup: blank line = paragraph · <code>## Heading</code> · <code>- bullet</code> · <code>**bold**</code>. Published at <a href="/help" target="_blank">/help</a>.</p>
<?php $rows = $articles; $rows[] = ['id' => 'new', 'slug' => '', 'title' => '', 'category' => 'Getting started', 'body' => '', 'is_published' => 1, 'sort' => 0, 'views' => 0, 'helpful' => 0, 'not_helpful' => 0]; ?>
<?php foreach ($rows as $a): $new = $a['id'] === 'new'; ?>
  <details class="panel" <?= $new ? 'open' : '' ?>>
    <summary><strong><?= $new ? '+ New article' : e($a['title']) ?></strong> <?php if (!$new): ?><span class="muted small"><?= e($a['category']) ?> · <?= (int)$a['views'] ?> views · 👍 <?= (int)$a['helpful'] ?> 👎 <?= (int)$a['not_helpful'] ?><?= $a['is_published'] ? '' : ' · draft' ?></span><?php endif; ?></summary>
    <form method="post" action="/admin/help/<?= e($a['id']) ?>">
      <?= csrf_field() ?>
      <div class="grid-2">
        <label>Title <input name="title" value="<?= e($a['title']) ?>" required></label>
        <label>Category <input name="category" value="<?= e($a['category']) ?>"></label>
        <?php if ($new): ?><label>Slug (optional) <input name="slug"></label><?php endif; ?>
        <label>Sort <input type="number" name="sort" value="<?= (int)$a['sort'] ?>"></label>
      </div>
      <label>Body <textarea name="body" rows="8" required><?= e($a['body']) ?></textarea></label>
      <div class="form-actions"><label class="check-inline"><input type="checkbox" name="is_published" value="1" <?= $a['is_published'] ? 'checked' : '' ?>> Published</label><button class="btn btn-primary">Save</button></div>
    </form>
  </details>
<?php endforeach; ?>
