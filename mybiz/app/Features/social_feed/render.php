<?php /** @var array $data */ ?>
<p class="fine">Social posts are loaded from Instagram / Facebook when you tap them, which may set their cookies.</p>
<div class="social-feed">
  <?php if ($data['facebook']): ?>
    <div class="embed-facade card embed-fb" data-embed="<?= e($data['facebook']) ?>" data-embed-h="600">
      <button type="button" class="btn"><?= icon('facebook') ?> Load our Facebook posts</button>
    </div>
  <?php endif; ?>
  <?php foreach ($data['instagram'] as $u): ?>
    <div class="embed-facade card embed-ig" data-embed="<?= e($u) ?>" data-embed-h="560">
      <button type="button" class="btn"><?= icon('instagram') ?> Show Instagram post</button>
    </div>
  <?php endforeach; ?>
</div>
