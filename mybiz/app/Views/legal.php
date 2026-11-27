<?php
/** @var string $page terms|privacy|content  @var string $title */
$allowed = ['terms', 'privacy', 'content'];
$page = in_array($page ?? '', $allowed, true) ? $page : 'terms';
?>
<section class="container mk-section narrow legal">
  <h1><?= e($title) ?></h1>
  <div class="alert alert-warn" role="note">
    <strong>Draft — requires legal review.</strong> Text in [square brackets] is a placeholder that the business must complete before this page is published.
  </div>
  <p class="small muted">Last updated: [date of publication]</p>
  <?php require __DIR__ . '/legal/' . $page . '.php'; ?>
  <aside class="legal-counsel small muted">
    <p><strong>Note for counsel (remove before publishing):</strong> this draft is written around data-protection principles similar to the GDPR and India's DPDP Act 2023 (purpose limitation, data minimisation, retention limits, user rights). It is a working draft, not a statement that BizPage complies with any specific law.</p>
  </aside>
</section>
