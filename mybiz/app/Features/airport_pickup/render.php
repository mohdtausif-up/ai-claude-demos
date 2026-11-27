<?php /** @var array $data */ ?>
<?php if ($data['full']): ?>
  <p class="fine">Pickup requests are closed for this month. Please call or message us directly.</p>
<?php else: ?>
<form class="card cat-form" data-cat-form="airport_pickup" novalidate>
  <div class="card-body">
    <div class="grid-2">
      <label>Name * <input name="name" maxlength="100" required autocomplete="name"></label>
      <label>Phone * <input name="phone" maxlength="40" required inputmode="tel" autocomplete="tel"></label>
      <label>Flight / train number <input name="flight" maxlength="30"></label>
      <label>Passengers * <input type="number" name="passengers" min="1" max="20" value="1" required></label>
      <label>Arrival date * <input type="date" name="date" min="<?= e($data['min']) ?>" required></label>
      <label>Arrival time * <input type="time" name="time" required></label>
    </div>
    <label>Email (optional) <input type="email" name="email" maxlength="190" autocomplete="email"></label>
    <label>Notes <textarea name="notes" rows="2" maxlength="1000" placeholder="Luggage, child seat, meeting point…"></textarea></label>
    <div data-captcha-slot></div>
    <label class="hp" aria-hidden="true">Leave empty <input name="website" tabindex="-1" autocomplete="off"></label>
    <button class="btn btn-primary" type="submit" <?= $data['interactive'] ? '' : 'disabled' ?>><?= e($data['cta']) ?></button>
    <p class="form-msg" role="status"></p>
    <p class="fine">This is a request. We will confirm the pickup with you.</p>
  </div>
</form>
<?php endif; ?>
