<div class="page-head">
  <h1>Notifications</h1>
  <form method="post" action="/dashboard/notifications/read"><?= csrf_field() ?><button class="btn-sm">Mark all as read</button></form>
</div>
<?php if (!$rows): ?><div class="empty-state">You're all caught up. New reviews, enquiries and billing updates will appear here.</div><?php endif; ?>
<ul class="notif-list">
  <?php foreach ($rows as $n): ?>
    <li class="notif<?= $n['read_at'] ? '' : ' is-unread' ?>">
      <form method="post" action="/dashboard/notifications/read">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
        <button class="notif-btn">
          <strong><?= e($n['title']) ?></strong>
          <?php if ($n['body']): ?><span class="d-block small muted"><?= e(mb_substr($n['body'], 0, 200)) ?></span><?php endif; ?>
          <span class="small muted"><?= e($n['created_at']) ?> UTC</span>
        </button>
      </form>
    </li>
  <?php endforeach; ?>
</ul>
