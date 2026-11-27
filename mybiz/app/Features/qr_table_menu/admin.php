<?php
/** @var array $site @var array $ent */
use App\Core\DB;
use App\Services\CategoryModules;

// Keep the standard table editor, then add printable QR codes for each table.
echo partial('dashboard/tabs/collections', get_defined_vars());

$rows = DB::all('SELECT label, code FROM menu_tables WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 200', [$site['id']]);
$base = rtrim(app_url(), '/');
?>
<section class="panel" data-table-qr-panel>
  <h3>Table QR codes</h3>
  <?php if (!$rows): ?>
    <p class="fine">Add your tables above, then print each code and place it on the table.</p>
  <?php else: ?>
    <p class="fine">Print each code and place it on its table. Scanning opens the menu and shows the table number.</p>
    <div class="grid-2">
      <?php foreach ($rows as $r):
          $code = CategoryModules::tableCode((string)($r['code'] !== '' ? $r['code'] : $r['label']));
          $url = $base . CategoryModules::tableUrl((string)$site['slug'], $code);
      ?>
        <div class="card">
          <div class="card-body">
            <strong><?= e($r['label']) ?></strong>
            <div data-qr-text="<?= e($url) ?>" class="table-qr"></div>
            <p class="fine"><a href="<?= e($url) ?>" target="_blank" rel="noopener"><?= e($url) ?></a></p>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <script src="/assets/js/cat-modules.js" defer></script>
</section>
