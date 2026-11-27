<?php
/**
 * "Contact us" button for paid plans and paid features (payments are off).
 * @var string $plan     plan key, e.g. premium
 * @var string $feature  feature key, optional
 * @var string $label    button text
 */
$url = \App\Services\ContactRequests::ctaUrl($plan ?? '', $feature ?? '');
?>
<a class="btn btn-primary contact-cta" href="<?= e($url) ?>"><?= e($label ?? 'Contact us') ?></a>
