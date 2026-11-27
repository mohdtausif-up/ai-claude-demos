<?php /** @var array $data */ ?>
<div class="faq-list">
  <?php foreach ($data['faqs'] as $f): ?>
    <details class="card faq-item">
      <summary><?= e($f['question']) ?></summary>
      <div class="card-body"><?= nl2br(e($f['answer'])) ?></div>
    </details>
  <?php endforeach; ?>
</div>
