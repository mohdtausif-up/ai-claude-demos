<?php
/** @var array $plans @var array $matrix @var array $usage */
$fmt = fn($n, $cur) => \App\Services\Money::format((float)$n, (string)$cur, true);
?>
<section class="container mk-section plans-page">
  <header class="plans-head">
    <h1>Simple plans that grow with you</h1>
    <p class="lead">Start free. Upgrade when you need more content, insights or your own brand.</p>
    <div class="billing-toggle" role="radiogroup" aria-label="Billing period">
      <button type="button" class="is-active" data-billing="monthly" role="radio" aria-checked="true">Monthly</button>
      <button type="button" data-billing="yearly" role="radio" aria-checked="false">Yearly <span class="save">2 months free</span></button>
    </div>
  </header>

  <div class="plan-cards">
    <?php foreach ($plans as $p): ?>
      <article class="plan-card<?= $p['is_highlighted'] ? ' is-highlight' : '' ?>">
        <?php if ($p['is_highlighted']): ?><span class="plan-flag">Most popular</span><?php endif; ?>
        <h2><?= e($p['name']) ?></h2>
        <p class="muted"><?= e($p['tagline']) ?></p>
        <p class="plan-price">
          <span data-price-monthly><?= e($fmt($p['price_monthly'], $p['currency'])) ?></span>
          <span data-price-yearly hidden><?= e($fmt($p['price_yearly'], $p['currency'])) ?></span>
          <?php if ((float)$p['price_monthly'] > 0): ?>
            <small data-price-monthly>/ month</small><small data-price-yearly hidden>/ year</small>
          <?php endif; ?>
        </p>
        <?php if ($p['trial_days']): ?><p class="small"><?= (int)$p['trial_days'] ?>-day free trial on request</p><?php endif; ?>
        <?php if ((float)$p['price_monthly'] == 0): ?>
          <a class="btn btn-block" href="<?= !empty($user) ? '/dashboard' : '/login' ?>">Start free</a>
        <?php else: ?>
          <?= view('contact/cta', ['plan' => (string)$p['key'], 'feature' => '', 'label' => 'Contact us about ' . $p['name']], null) ?>
        <?php endif; ?>
        <ul class="plan-points">
          <?php foreach ($matrix as $row): if ($row['kind'] !== 'section' && !$row['cells'][$p['id']]['included']) continue; ?>
            <?php $cell = $row['cells'][$p['id']]; ?>
            <li class="<?= $cell['included'] ? 'yes' : 'no' ?>"><?= $cell['included'] ? '✓' : '✗' ?> <?= e($row['name']) ?><?= $cell['text'] ? ' <span class="muted">— ' . e($cell['text']) . '</span>' : '' ?></li>
          <?php endforeach; ?>
        </ul>
      </article>
    <?php endforeach; ?>
  </div>

  <h2 class="mt">Compare all features</h2>
  <div class="table-wrap">
    <table class="matrix">
      <thead><tr><th scope="col">Feature</th><?php foreach ($plans as $p): ?><th scope="col" class="<?= $p['is_highlighted'] ? 'is-highlight' : '' ?>"><?= e($p['name']) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($matrix as $row): ?>
          <tr>
            <th scope="row"><?= e($row['name']) ?><span class="muted small d-block"><?= e($row['description']) ?></span></th>
            <?php foreach ($plans as $p): $cell = $row['cells'][$p['id']]; ?>
              <td class="<?= $p['is_highlighted'] ? 'is-highlight' : '' ?>">
                <?php if ($cell['included']): ?><span class="yes" aria-label="Included">✓</span><?= $cell['text'] ? '<span class="small d-block">' . e($cell['text']) . '</span>' : '' ?>
                <?php else: ?><span class="no" aria-label="Not included">✗</span><?php endif; ?>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <h2 class="mt">Usage limits</h2>
  <div class="table-wrap">
    <table class="matrix">
      <thead><tr><th scope="col">Limit</th><?php foreach ($plans as $p): ?><th scope="col" class="<?= $p['is_highlighted'] ? 'is-highlight' : '' ?>"><?= e($p['name']) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($usage as [$label, $fn]): ?>
          <tr><th scope="row"><?= e($label) ?></th><?php foreach ($plans as $p): ?><td class="<?= $p['is_highlighted'] ? 'is-highlight' : '' ?>"><?= e($fn($p)) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <h2 class="mt">Questions</h2>
  <div class="faq">
    <details><summary>Is the Free plan really free?</summary><p>Yes. Your page stays online for free with the limits above. A small “Powered by BizPage” badge appears in the footer.</p></details>
    <details><summary>What happens if I downgrade?</summary><p>Nothing is deleted. Your content is kept, and your public page simply shows what your new plan includes — upgrade again and everything reappears.</p></details>
    <details><summary>How do I upgrade?</summary><p>Paid plans are activated by our team. Press <strong>Contact us</strong> on the plan you want and we'll get back to you.</p></details>
    <details><summary>Can I change my page link?</summary><p>Yes. Your old link keeps redirecting to the new one for 90 days.</p></details>
  </div>
</section>
