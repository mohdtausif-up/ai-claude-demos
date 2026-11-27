<?php /** @var array $data */ ?>
<link rel="stylesheet" href="/assets/css/cat-modules.css">
<div class="donate">
  <?php if ($data['intro'] !== ''): ?><p class="card-text"><?= nl2br(e($data['intro'])) ?></p><?php endif; ?>
  <a class="btn btn-primary" href="<?= e($data['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($data['label']) ?></a>
  <p class="fine">You will leave this page and continue on <strong><?= e($data['host']) ?></strong>. BizPage does not process this donation.</p>
</div>
