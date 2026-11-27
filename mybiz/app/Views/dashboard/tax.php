<?php
/** @var array $p @var array $errors @var ?string $notice @var ?string $error */
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
?>
<p><a href="/dashboard/billing">← Plan & billing</a></p>
<h1>Tax invoice settings</h1>
<p class="muted">These details appear on the invoices and receipts BizPage issues to you. Plan prices are shown tax-inclusive; the tax portion is printed as a breakdown. Set the rate and registration number that apply to your business — BizPage does not decide your tax obligations.</p>
<?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-err"><?= e($error) ?></div><?php endif; ?>

<form method="post" action="/dashboard/billing/tax" class="panel">
  <?= csrf_field() ?>
  <div class="grid-2">
    <label>Legal business name <input name="legal_name" maxlength="190" value="<?= e($p['legal_name']) ?>"><?= $err('legal_name') ?></label>
    <label>Registration number (e.g. GSTIN, VAT ID) <input name="registration_number" maxlength="40" value="<?= e($p['registration_number']) ?>" autocomplete="off"><?= $err('registration_number') ?></label>
    <label>Tax label <input name="tax_label" maxlength="20" value="<?= e($p['tax_label']) ?>" placeholder="GST, VAT, Tax…"></label>
    <label>Tax rate (%) <input type="number" name="tax_rate" min="0" max="100" step="0.01" value="<?= e($p['tax_rate']) ?>"><?= $err('tax_rate') ?></label>
    <label>HSN / SAC code (optional) <input name="sac_code" maxlength="20" value="<?= e($p['sac_code']) ?>"><?= $err('sac_code') ?></label>
    <label>Place of supply <input name="place_of_supply" maxlength="80" value="<?= e($p['place_of_supply']) ?>"></label>
  </div>
  <label>Billing address <textarea name="billing_address" rows="3" maxlength="500"><?= e($p['billing_address']) ?></textarea></label>
  <button class="btn btn-primary">Save tax details</button>
</form>
