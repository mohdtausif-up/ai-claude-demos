<?php /** @var array $data */ ?>
<?php if ($data['full']): ?>
  <p class="fine">Custom bouquet requests are closed for this month. Please call or message us directly.</p>
<?php else: ?>
<form class="card cat-form" data-cat-form="bouquet_request" novalidate>
  <div class="card-body">
    <div class="grid-2">
      <label>Name * <input name="name" maxlength="100" required autocomplete="name"></label>
      <label>Phone * <input name="phone" maxlength="40" required inputmode="tel" autocomplete="tel"></label>
      <label>Occasion *
        <select name="occasion" required>
          <option value="">Choose…</option>
          <?php foreach ($data['occasions'] as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Date needed <input type="date" name="date" min="<?= e($data['min']) ?>"></label>
      <label>Budget (e.g. ₹1,000–1,500) <input name="budget" maxlength="60"></label>
    </div>
    <label>Email (optional) <input type="email" name="email" maxlength="190" autocomplete="email"></label>
    <label>Describe the bouquet <textarea name="notes" rows="3" maxlength="1000" placeholder="Colours, flowers you like, card message…"></textarea></label>
    <div data-captcha-slot></div>
    <label class="hp" aria-hidden="true">Leave empty <input name="website" tabindex="-1" autocomplete="off"></label>
    <button class="btn btn-primary" type="submit" <?= $data['interactive'] ? '' : 'disabled' ?>>Request a custom bouquet</button>
    <p class="form-msg" role="status"></p>
    <p class="fine">This is a request. We will reply with a quote.</p>
  </div>
</form>
<?php endif; ?>
