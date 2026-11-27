<section class="container mk-section narrow">
  <h1>Help centre</h1>
  <form class="dir-search" method="get" action="/help" role="search">
    <input name="q" value="<?= e($q) ?>" placeholder="How do I…" aria-label="Search help">
    <button class="btn btn-primary">Search</button>
  </form>
  <?php if (!$groups): ?><p class="muted">No articles found. <a href="/dashboard/support">Contact support</a>.</p><?php endif; ?>
  <?php foreach ($groups as $cat => $list): ?>
    <h2 class="help-cat"><?= e($cat) ?></h2>
    <ul class="help-list">
      <?php foreach ($list as $a): ?>
        <li><a href="/help/<?= e($a['slug']) ?>"><strong><?= e($a['title']) ?></strong></a><span class="d-block small muted"><?= e(mb_strimwidth(strip_tags($a['excerpt']), 0, 150, '…')) ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endforeach; ?>
  <div class="panel"><strong>Still stuck?</strong> <a href="/dashboard/support">Open a support ticket</a> — Premium & Business plans get priority replies.</div>
</section>
