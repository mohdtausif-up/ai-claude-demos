<?php /** @var array $data */ $s = $data['s']; $stay = $s['mode'] === 'stay'; ?>
<form class="card lead-form booking-form" data-public-form="booking">
  <div class="card-body">
    <?php if ($s['intro']): ?><p><?= nl2br(e($s['intro'])) ?></p><?php endif; ?>
    <div class="grid-2">
      <label><?= $stay ? 'Check-in' : 'Date' ?> * <input type="date" name="date" required min="<?= e($data['min']) ?>" max="<?= e($data['max']) ?>"></label>
      <?php if ($stay): ?>
        <label>Check-out * <input type="date" name="end_date" required min="<?= e($data['min']) ?>"></label>
      <?php else: ?>
        <label>Time * <input type="time" name="time" required step="900"></label>
      <?php endif; ?>
      <?php if (in_array($s['mode'], ['table', 'stay'], true)): ?>
        <label><?= $stay ? 'Guests' : 'Party size' ?> * <input type="number" name="party_size" min="1" max="<?= (int)$s['max_party'] ?>" value="2" required></label>
      <?php endif; ?>
      <?php if ($s['mode'] === 'appointment' && $s['services']): ?>
        <label>Service * <select name="service" required><option value="">Choose…</option><?php foreach ($s['services'] as $sv): ?><option><?= e($sv) ?></option><?php endforeach; ?></select></label>
      <?php elseif ($s['mode'] !== 'table' && !$stay): ?>
        <label><?= $s['mode'] === 'trial' ? 'Interested in' : 'What would you like?' ?> <input name="service" maxlength="120"></label>
      <?php endif; ?>
      <label>Name * <input name="name" maxlength="100" required autocomplete="name"></label>
      <label>Phone * <input name="phone" maxlength="40" required inputmode="tel" autocomplete="tel"></label>
    </div>
    <label>Email (for confirmation) <input type="email" name="email" maxlength="190" autocomplete="email"></label>
    <label>Notes <textarea name="message" rows="2" maxlength="1000" placeholder="<?= $stay ? 'Arrival time, special requests…' : 'Occasion, preferences…' ?>"></textarea></label>
    <div data-captcha-slot></div>
    <label class="hp" aria-hidden="true">Leave empty <input name="website" tabindex="-1" autocomplete="off"></label>
    <button class="btn btn-primary" type="submit" <?= $data['interactive'] ? '' : 'disabled' ?>><?= e($s['cta']) ?></button>
    <p class="form-msg" role="status"></p>
    <p class="fine">This is a request — you'll get a confirmation once the business accepts it.</p>
  </div>
</form>
