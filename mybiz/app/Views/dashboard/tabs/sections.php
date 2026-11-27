<form class="panel" data-sections-form>
  <h2>Sections & order</h2>
  <p class="muted small">Drag to reorder (or use the arrow buttons). Hidden sections keep their content. Your page always starts with the header and about section.</p>
  <?php if (!empty($scheduler)): ?><p class="small">📅 Use the calendar button on a section to schedule when it appears (times in <?= e($site['timezone']) ?>).</p>
  <?php else: ?><p class="small muted"><?= icon('lock') ?> Schedule sections for seasons and festivals with <a href="/plans">Premium</a>.</p><?php endif; ?>
  <ol class="sortable" data-sortable>
    <?php foreach ($sections as $s): $st = $s['ent']['status']; ?>
      <li class="sort-item<?= $st !== 'on' ? ' is-locked' : '' ?>" data-key="<?= e($s['key']) ?>" draggable="<?= $st === 'on' ? 'true' : 'false' ?>">
        <span class="grip" aria-hidden="true"><?= icon('grip') ?></span>
        <span class="sort-label"><?= icon($s['def']['icon'] ?? 'tag') ?> <?= e($s['label']) ?></span>
        <?php if ($st === 'on'): ?>
          <label class="switch"><input type="checkbox" name="visible" value="<?= e($s['key']) ?>" <?= $s['visible'] ? 'checked' : '' ?>><span>Show</span></label>
        <?php elseif ($st === 'locked'): ?>
          <a class="pill pill-locked" href="/plans"><?= icon('lock') ?> Premium</a>
        <?php else: ?>
          <span class="pill">Disabled</span>
        <?php endif; ?>
        <?php if (!empty($scheduler) && $st === 'on'): ?>
          <details class="schedule" data-schedule="<?= e($s['key']) ?>">
            <summary class="btn-sm btn-ghost" title="Schedule"><?= icon('calendar') ?><?= $s['schedule'] ? ' •' : '' ?></summary>
            <div class="schedule-pop">
              <label class="small">Show from <input type="datetime-local" name="from" value="<?= e(isset($s['schedule']['show_from']) ? str_replace(' ', 'T', substr($s['schedule']['show_from'], 0, 16)) : '') ?>"></label>
              <label class="small">Hide after <input type="datetime-local" name="until" value="<?= e(isset($s['schedule']['show_until']) ? str_replace(' ', 'T', substr($s['schedule']['show_until'], 0, 16)) : '') ?>"></label>
            </div>
          </details>
        <?php endif; ?>
        <span class="sort-btns">
          <button type="button" class="btn-sm btn-ghost" data-move="-1" aria-label="Move <?= e($s['label']) ?> up">↑</button>
          <button type="button" class="btn-sm btn-ghost" data-move="1" aria-label="Move <?= e($s['label']) ?> down">↓</button>
        </span>
      </li>
    <?php endforeach; ?>
  </ol>
  <h3>Floating action buttons</h3>
  <p class="muted small">Shown at the bottom of your page on every device (uses your first location's phone, WhatsApp and address).</p>
  <?php $fab = $c['settings']['fab'] ?? []; ?>
  <div class="inline-checks" data-fab>
    <?php foreach (['call' => 'Call', 'whatsapp' => 'WhatsApp', 'directions' => 'Directions'] as $k => $l): ?>
      <label class="check-inline"><input type="checkbox" name="fab_<?= $k ?>" value="1" <?= !isset($fab[$k]) || $fab[$k] ? 'checked' : '' ?>> <?= e($l) ?></label>
    <?php endforeach; ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save</button><span class="form-msg" role="status"></span></div>
</form>
