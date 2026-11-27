<?php
use App\Services\Sites;
/** @var array $site */
$cfg = Sites::featureConfig($site, 'payments');
?>
<form class="panel" data-feature-config="payments">
  <h2>Payment links & gift cards</h2>
  <p class="muted small">Customers pay you directly — BizPage never handles the money or card details.</p>
  <div class="grid-2">
    <label>UPI ID (VPA) <input name="upi_id" value="<?= e($cfg['upi_id'] ?? '') ?>" placeholder="bluedoor@okhdfcbank"></label>
    <label>Payee name <input name="payee" maxlength="50" value="<?= e($cfg['payee'] ?? $site['name']) ?>"></label>
    <label>PayPal.me username <input name="paypal" maxlength="20" value="<?= e($cfg['paypal'] ?? '') ?>" placeholder="bluedoorcafe"></label>
    <label>Stripe Payment Link <input type="url" name="stripe_link" value="<?= e($cfg['stripe_link'] ?? '') ?>" placeholder="https://buy.stripe.com/…"></label>
  </div>
  <label>Gift card amounts (comma separated) <input name="gift_amounts" value="<?= e(implode(', ', (array)($cfg['gift_amounts'] ?? []))) ?>" placeholder="500, 1000, 2000"></label>
  <label>Note for customers <textarea name="note" rows="2" maxlength="300"><?= e($cfg['note'] ?? '') ?></textarea></label>
  <div class="form-actions"><button class="btn btn-primary">Save</button><span class="form-msg" role="status"></span></div>
</form>
