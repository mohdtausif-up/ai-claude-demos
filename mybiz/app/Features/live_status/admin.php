<?php
use App\Services\Sites;
/** @var array $site @var array $ent @var array $c */
$cfg = Sites::featureConfig($site, 'live_status');
$pack = \App\Services\CategoryPack::for($c['category']['key'] ?? '');
$presets = $pack['live_presets'] ?? ['We are open — come on in!', 'Sold out for today', 'Back in 15 minutes'];
$active = !empty($cfg['on']) && (empty($cfg['until']) || $cfg['until'] > now_sql());
?>
<form class="panel" data-live-status>
  <h2>Live status</h2>
  <p class="muted small">Shown as a badge at the top of your page. Turn it on from here or with one tap on your My Sites dashboard.</p>
  <p>Currently: <?= $active ? '<span class="pill pill-active">ON</span> “' . e($cfg['text']) . '”' . (!empty($cfg['until']) ? ' until ' . e(substr($cfg['until'], 0, 16)) . ' UTC' : '') : '<span class="pill">Off</span>' ?></p>
  <div class="inline-checks">
    <?php foreach ($presets as $p): ?><button type="button" class="btn-sm" data-live-preset="<?= e($p) ?>"><?= e($p) ?></button><?php endforeach; ?>
  </div>
  <label>Status text <input name="text" maxlength="80" value="<?= e($cfg['text'] ?? '') ?>" required></label>
  <div class="grid-2">
    <label>Style <select name="style"><?php foreach (['live' => 'Live (red, pulsing)', 'good' => 'Good news (green)', 'info' => 'Info'] as $k => $l): ?><option value="<?= $k ?>" <?= ($cfg['style'] ?? 'live') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>Turn off automatically after <select name="hours"><?php foreach ([1, 2, 3, 6, 12, 24, 0] as $h): ?><option value="<?= $h ?>" <?= (int)($cfg['hours'] ?? 3) === $h ? 'selected' : '' ?>><?= $h ? "$h hour" . ($h > 1 ? 's' : '') : 'Never' ?></option><?php endforeach; ?></select></label>
  </div>
  <div class="form-actions">
    <button class="btn btn-primary" name="on" value="1">Turn on</button>
    <button class="btn" name="on" value="0" type="submit" formnovalidate>Turn off</button>
    <span class="form-msg" role="status"></span>
  </div>
</form>
