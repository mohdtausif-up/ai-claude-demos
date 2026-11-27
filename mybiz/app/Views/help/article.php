<?php
// Articles are written by admins in a tiny safe markup: blank line = paragraph, "- " = bullet, "## " = heading, **bold**.
$html = '';
foreach (preg_split('/\R{2,}/', trim($a['body'])) as $block) {
    $esc = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', e($block));
    if (str_starts_with($block, '## ')) {
        $html .= '<h2>' . substr($esc, 3) . '</h2>';
    } elseif (preg_match('/^- /m', $block)) {
        $items = array_map(fn($l) => '<li>' . preg_replace('/^- /', '', $l) . '</li>', preg_split('/\R/', $esc));
        $html .= '<ul>' . implode('', $items) . '</ul>';
    } else {
        $html .= '<p>' . nl2br($esc) . '</p>';
    }
}
?>
<article class="container mk-section narrow help-article">
  <p class="small"><a href="/help">← Help centre</a> · <?= e($a['category']) ?></p>
  <h1><?= e($a['title']) ?></h1>
  <?= $html ?>
  <div class="panel help-feedback" data-help-feedback="<?= e($a['slug']) ?>">
    Was this helpful? <button type="button" class="btn-sm" data-helpful="1">👍 Yes</button> <button type="button" class="btn-sm" data-helpful="0">👎 No</button>
    <span class="small muted" data-help-thanks hidden>Thanks for the feedback!</span>
  </div>
  <?php if ($related): ?>
    <h2>Related</h2>
    <ul><?php foreach ($related as $r): ?><li><a href="/help/<?= e($r['slug']) ?>"><?= e($r['title']) ?></a></li><?php endforeach; ?></ul>
  <?php endif; ?>
</article>
