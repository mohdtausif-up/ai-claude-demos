<?php
/** @var array $values @var array $errors @var string $plan @var string $feature @var string|null $thanks */
$interest = \App\Services\ContactRequests::interestLabel($plan ?? '', $feature ?? '');
?>
<section class="container mk-section contact-page">
  <?php if (!empty($thanks)): ?>
    <h1>Thank you — we've got your request</h1>
    <p class="lead">Our team usually replies within one business day. Please keep this reference: <strong><?= e($thanks) ?></strong></p>
    <p><a class="btn" href="/">Back to BizPage</a></p>
  <?php else: ?>
    <h1>Contact us</h1>
    <p class="lead">Paid plans and premium features are activated by our team for now. Tell us what you need and we'll get back to you.</p>
    <?php if ($interest !== ''): ?><p class="alert" role="status">You're asking about: <strong><?= e($interest) ?></strong></p><?php endif; ?>

    <?php if (isset($errors['_'])): ?><div class="alert alert-err" role="alert"><?= e($errors['_']) ?></div><?php endif; ?>

    <form method="post" action="/contact" class="panel contact-form" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="plan" value="<?= e($plan ?? '') ?>">
      <input type="hidden" name="feature" value="<?= e($feature ?? '') ?>">
      <div class="contact-hp" aria-hidden="true">
        <label>Leave this field empty <input name="website" tabindex="-1" autocomplete="off"></label>
      </div>

      <label>Your name <span aria-hidden="true">*</span>
        <input name="name" required maxlength="120" autocomplete="name" value="<?= e($values['name'] ?? '') ?>" aria-invalid="<?= isset($errors['name']) ? 'true' : 'false' ?>">
        <?php if (isset($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
      </label>

      <label>Email <span aria-hidden="true">*</span>
        <input type="email" name="email" required maxlength="190" autocomplete="email" value="<?= e($values['email'] ?? '') ?>" aria-invalid="<?= isset($errors['email']) ? 'true' : 'false' ?>">
        <?php if (isset($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
      </label>

      <label>Business name
        <input name="business_name" maxlength="160" autocomplete="organization" value="<?= e($values['business_name'] ?? '') ?>">
      </label>

      <label>Phone <span class="muted small">(optional)</span>
        <input type="tel" name="phone" maxlength="30" autocomplete="tel" value="<?= e($values['phone'] ?? '') ?>" aria-invalid="<?= isset($errors['phone']) ? 'true' : 'false' ?>">
        <?php if (isset($errors['phone'])): ?><span class="field-error"><?= e($errors['phone']) ?></span><?php endif; ?>
      </label>

      <label>How can we help? <span aria-hidden="true">*</span>
        <textarea name="message" required rows="5" maxlength="2000" aria-invalid="<?= isset($errors['message']) ? 'true' : 'false' ?>"><?= e($values['message'] ?? '') ?></textarea>
        <?php if (isset($errors['message'])): ?><span class="field-error"><?= e($errors['message']) ?></span><?php endif; ?>
      </label>

      <p class="small muted">We use your details only to reply to this request. See our <a href="/legal/privacy">privacy policy</a>.</p>
      <button class="btn btn-primary" type="submit">Send message</button>
    </form>
  <?php endif; ?>
</section>
