<?php
/** @var array $data @var array $ctx @var array $site */
$titles = ['live' => 'Happening now', 'upcoming' => 'Upcoming', 'past' => 'Past'];
$fmt = function (string $dt): string {
    $d = new DateTimeImmutable($dt);
    return $d->format('D, j M Y · g:i A');
};
?>
<?php foreach ($data as $bucket => $events): if (!$events) continue; ?>
  <h3 class="cat-title"><?= e($titles[$bucket]) ?></h3>
  <div class="cards">
    <?php foreach ($events as $ev): ?>
      <article class="card event ev-<?= e($ev['status']) ?>">
        <?php if ($ev['banner']): ?><img class="card-img" src="<?= e($ev['banner']) ?>" alt="<?= e($ev['title']) ?>" loading="lazy" decoding="async"><?php endif; ?>
        <div class="card-body">
          <span class="badge badge-<?= e($ev['status']) ?>"><?= e(ucfirst($ev['status'] === 'live' ? 'Live now' : $ev['status'])) ?></span>
          <?php $a = (array)jdecode($ev['attrs'] ?? null); ?>
          <?php if (!empty($a['competition'])): ?><p class="meta"><?= e($a['competition']) ?></p><?php endif; ?>
          <?php if (!empty($a['home_team']) && !empty($a['away_team'])): ?>
            <div class="fixture">
              <span class="fixture-team"><?= e($a['home_team']) ?></span>
              <span class="fixture-score"><?= isset($a['home_score'], $a['away_score']) ? (int)$a['home_score'] . ' – ' . (int)$a['away_score'] : 'vs' ?></span>
              <span class="fixture-team"><?= e($a['away_team']) ?></span>
            </div>
          <?php endif; ?>
          <h4 class="card-title"><?= e($ev['title']) ?></h4>
          <p class="meta"><?= icon('clock') ?> <?= e($fmt($ev['starts_at'])) ?><?php if ($ev['ends_at']): ?> – <?= e((new DateTimeImmutable($ev['ends_at']))->format('g:i A')) ?><?php endif; ?></p>
          <?php if ($ev['venue']): ?><p class="meta"><?= icon('pin') ?> <?= e($ev['venue']) ?></p><?php endif; ?>
          <?php if ($ev['description']): ?><p class="card-text"><?= nl2br(e($ev['description'])) ?></p><?php endif; ?>
          <div class="card-actions">
            <?php if ($ctx['likes']): ?><?= like_btn('event', (int)$ev['id'], $ev['likes']) ?><?php endif; ?>
            <?php if ($ev['link'] && $ev['status'] !== 'past'): ?><a class="btn-sm" href="<?= e($ev['link']) ?>" target="_blank" rel="noopener nofollow" data-track="link">Details</a><?php endif; ?>
            <?php if (in_array($ev['status'], ['upcoming', 'live'], true)): ?>
              <details class="cal-menu">
                <summary class="btn-sm"><?= icon('calendar') ?> Add to calendar</summary>
                <div class="cal-links">
                  <a href="<?= e(\App\Services\Ics::googleUrl($ev, $site, app_url($site['slug']) . '#events')) ?>" target="_blank" rel="noopener">Google Calendar</a>
                  <a href="/<?= e($site['slug']) ?>/events/<?= (int)$ev['id'] ?>/ics">Apple / Outlook (.ics)</a>
                </div>
              </details>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
