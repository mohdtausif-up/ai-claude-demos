<?php
use App\Core\DB;
use App\Services\Translator;
/** @var array $site @var array $ent @var array $c @var array $sections */
$limit = (int)($ent['limits']['languages'] ?? 0);
$enabled = Translator::siteLanguages($site);
$default = Translator::defaultLang($site);
$target = in_array($_GET['lang'] ?? '', $enabled, true) ? $_GET['lang'] : ($enabled[0] ?? null);
$existing = [];
if ($target) {
    foreach (DB::all('SELECT entity, entity_id, field, value FROM translations WHERE site_id = ? AND lang = ?', [$site['id'], $target]) as $r) {
        $existing[$r['entity'] . ':' . $r['entity_id'] . ':' . $r['field']] = $r['value'];
    }
}
// Build the list of translatable strings, grouped.
$groups = [];
$groups['Page'] = [];
foreach (['name' => 'Business name', 'tagline' => 'Tagline', 'description' => 'About text'] as $f => $label) {
    if ((string)$site[$f] !== '') {
        $groups['Page'][] = ['site', 0, $f, $label, $site[$f]];
    }
}
foreach ($sections as $s) {
    $groups['Section titles'][] = ['label', 0, $s['key'], $s['def']['name'], $s['label']];
}
foreach (Translator::FIELDS as $entity => [$table, $fields, $titleField]) {
    if (!$table) {
        continue;
    }
    foreach (DB::all("SELECT * FROM `$table` WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id LIMIT 200", [$site['id']]) as $row) {
        foreach ($fields as $f) {
            if ((string)($row[$f] ?? '') !== '') {
                $groups[ucfirst(str_replace('_', ' ', $entity))][] = [$entity, (int)$row['id'], $f, ($titleField && $f !== $titleField ? $row[$titleField] . ' — ' : '') . $f, $row[$f]];
            }
        }
    }
}
?>
<form class="panel" data-api-form="settings">
  <h2>Languages</h2>
  <p class="muted small">Your page language plus up to <?= $limit === -1 ? 'unlimited' : $limit ?> extra language(s). Visitors get a language switcher; search engines get hreflang links.</p>
  <label>Main language <select name="default_lang"><?php foreach (Translator::LANGUAGES as $k => $n): ?><option value="<?= $k ?>" <?= $k === $default ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
  <fieldset class="tag-field"><legend>Extra languages</legend>
    <?php foreach (Translator::LANGUAGES as $k => $n): if ($k === $default) continue; ?>
      <label class="check-inline"><input type="checkbox" name="languages[]" value="<?= $k ?>" <?= in_array($k, $enabled, true) ? 'checked' : '' ?>> <?= e($n) ?></label>
    <?php endforeach; ?>
  </fieldset>
  <input type="hidden" name="languages[]" value="">
  <div class="form-actions"><button class="btn btn-primary">Save languages</button><span class="form-msg" role="status"></span></div>
</form>

<?php if ($target): ?>
  <form class="panel" data-translations data-lang="<?= e($target) ?>">
    <div class="collection-head">
      <h2>Translate into <?= e(Translator::LANGUAGES[$target]) ?></h2>
      <?php foreach ($enabled as $l): ?><a class="btn-sm <?= $l === $target ? 'btn-primary' : '' ?>" href="?tab=multilang&lang=<?= e($l) ?>"><?= e(Translator::LANGUAGES[$l]) ?></a><?php endforeach; ?>
    </div>
    <p class="muted small">Leave a box empty to show the original text. Preview: <a href="/<?= e($site['slug']) ?>?lang=<?= e($target) ?>" target="_blank" rel="noopener">your page in <?= e(Translator::LANGUAGES[$target]) ?></a> (published pages).</p>
    <?php foreach ($groups as $g => $items): if (!$items) continue; ?>
      <h3><?= e($g) ?></h3>
      <?php foreach ($items as [$entity, $id, $field, $label, $orig]): $k = "$entity:$id:$field"; $long = mb_strlen((string)$orig) > 80; ?>
        <div class="tr-row">
          <div class="tr-orig small"><span class="muted"><?= e($label) ?></span><span class="d-block"><?= e(mb_strimwidth((string)$orig, 0, 300, '…')) ?></span></div>
          <?php if ($long): ?>
            <textarea rows="3" data-tr="<?= e($k) ?>" aria-label="Translation of <?= e($label) ?>"><?= e($existing[$k] ?? '') ?></textarea>
          <?php else: ?>
            <input data-tr="<?= e($k) ?>" value="<?= e($existing[$k] ?? '') ?>" aria-label="Translation of <?= e($label) ?>">
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <div class="form-actions"><button class="btn btn-primary">Save translations</button><span class="form-msg" role="status"></span></div>
  </form>
<?php endif; ?>
