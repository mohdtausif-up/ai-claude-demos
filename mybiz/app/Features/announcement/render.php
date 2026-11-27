<?php /** @var array $data */ $a = $data['a']; ?>
<?php if ($a['display'] === 'popup'): ?>
  <dialog class="dlg announce-popup announce-<?= e($a['style']) ?>" data-announce-popup="<?= (int)$a['id'] ?>-<?= e(substr(sha1($a['message'] . $a['updated_at']), 0, 8)) ?>">
    <form method="dialog" class="dlg-body">
      <p class="announce-text"><?= e($a['message']) ?></p>
      <div class="dlg-actions">
        <?php if ($a['link_url']): ?><a class="btn btn-primary" href="<?= e($a['link_url']) ?>" target="_blank" rel="noopener" data-track="link"><?= e($a['link_label'] ?: 'Learn more') ?></a><?php endif; ?>
        <button class="btn" value="close">Close</button>
      </div>
    </form>
  </dialog>
<?php else: ?>
  <div class="announce announce-<?= e($a['style']) ?>" role="status">
    <div class="wrap announce-inner">
      <span><?= e($a['message']) ?></span>
      <?php if ($a['link_url']): ?><a href="<?= e($a['link_url']) ?>" target="_blank" rel="noopener" data-track="link"><?= e($a['link_label'] ?: 'Learn more') ?> →</a><?php endif; ?>
    </div>
  </div>
<?php endif; ?>
