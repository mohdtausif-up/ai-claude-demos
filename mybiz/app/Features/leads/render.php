<?php /** @var array $data */ ?>
<form class="card lead-form" data-public-form="lead">
  <div class="card-body">
    <?php if ($data['title']): ?><p><?= nl2br(e($data['title'])) ?></p><?php endif; ?>
    <div class="grid-2">
      <label>Name * <input name="name" maxlength="100" required autocomplete="name"></label>
      <label>Phone <input name="phone" maxlength="40" inputmode="tel" autocomplete="tel"></label>
    </div>
    <label>Email <input type="email" name="email" maxlength="190" autocomplete="email"></label>
    <?php foreach ($data['fields'] as $i => $f): $n = 'f' . $i; $req = !empty($f['required']) ? 'required' : ''; ?>
      <label><?= e($f['label']) ?><?= $req ? ' *' : '' ?>
        <?php if (($f['type'] ?? 'text') === 'select'): ?>
          <select name="<?= $n ?>" <?= $req ?>><option value="">Choose…</option><?php foreach ((array)($f['options'] ?? []) as $o): ?><option><?= e($o) ?></option><?php endforeach; ?></select>
        <?php elseif (($f['type'] ?? 'text') === 'date'): ?>
          <input type="date" name="<?= $n ?>" <?= $req ?>>
        <?php else: ?>
          <input name="<?= $n ?>" maxlength="300" <?= $req ?>>
        <?php endif; ?>
      </label>
    <?php endforeach; ?>
    <label>Message <textarea name="message" rows="4" maxlength="3000"></textarea></label>
    <div data-captcha-slot></div>
    <label class="hp" aria-hidden="true">Leave empty <input name="website" tabindex="-1" autocomplete="off"></label>
    <button class="btn btn-primary" type="submit" <?= $data['interactive'] ? '' : 'disabled' ?>><?= e($data['button']) ?></button>
    <p class="form-msg" role="status"></p>
    <p class="fine">Please include a phone number or email so we can reply.</p>
  </div>
</form>
