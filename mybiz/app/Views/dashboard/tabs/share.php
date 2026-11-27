<?php
use App\Services\Media;
use App\Services\Sites;
$url = Sites::publicUrl($site);
$qrUrl = $url . '?src=qr';
$reviewUrl = $url . '?review=1&src=review_request#reviews';
$branded = ($ent['qr_branded']['status'] ?? '') === 'on';
$logo = Media::url($site['logo_media_id'] ? (int)$site['logo_media_id'] : null);
$googleReview = $c['social']['google_review'] ?? '';
$waMsg = "Hi! Thank you for visiting {$site['name']} 🙏 We'd love your feedback — it takes 30 seconds: $reviewUrl";
?>
<div class="panel">
  <h2>Share your page</h2>
  <?php if ($site['status'] !== 'published'): ?>
    <div class="alert alert-warn">Your page isn't published yet — visitors will see an "offline" message until you publish it.</div>
  <?php endif; ?>
  <div class="copy-row">
    <input readonly value="<?= e($url) ?>" aria-label="Your page link" data-copy-source>
    <button type="button" class="btn btn-primary" data-copy-btn>Copy link</button>
  </div>
  <div class="share-buttons">
    <a class="btn" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($site['name'] . ' ' . $url) ?>">WhatsApp</a>
    <a class="btn" target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($url) ?>">Facebook</a>
    <a class="btn" target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?url=<?= rawurlencode($url) ?>&text=<?= rawurlencode($site['name']) ?>">X</a>
  </div>
  <div class="tip"><strong>Instagram tip:</strong> Go to <em>Edit profile → Links → Add external link</em> and paste your page link so it shows in your bio.</div>
</div>

<div class="panel" data-qr-kit
     data-url="<?= e($qrUrl) ?>" data-name="<?= e($site['name']) ?>" data-tagline="<?= e($site['tagline']) ?>"
     data-host="<?= e(preg_replace('#^https?://#', '', $url)) ?>" data-logo="<?= e($branded ? $logo : '') ?>"
     data-primary="<?= e($branded ? ($c['theme']['tokens']['--primary'] ?? '#111111') : '#111111') ?>"
     data-ink="<?= e($branded ? ($c['theme']['tokens']['--primary-ink'] ?? '#ffffff') : '#ffffff') ?>" data-branded="<?= $branded ? '1' : '0' ?>">
  <h2>QR kit</h2>
  <p class="muted small">Print it for your counter, tables, windows and business cards. Scans are counted in Analytics as “qr”.</p>
  <div class="qr-box">
    <div class="qr" data-qr="<?= e($qrUrl) ?>" aria-label="QR code for your page"></div>
    <div>
      <label class="small">Template
        <select data-qr-template>
          <option value="plain">Plain QR code</option>
          <option value="poster">A4 poster — “Scan for our menu”</option>
          <option value="tent">Table tent (fold in half)</option>
          <option value="sticker">Round window sticker</option>
          <option value="card">Business card (front)</option>
        </select>
      </label>
      <label class="small">Headline <input data-qr-headline maxlength="40" value="Scan to see our menu &amp; more"></label>
      <div class="form-actions">
        <button type="button" class="btn btn-primary" data-qr-download>Download PNG</button>
        <button type="button" class="btn" data-qr-print>Print</button>
      </div>
      <?php if (!$branded): ?><div class="locked-hint"><?= icon('lock') ?> Add your logo and brand colours to every template with <a href="/plans">Premium</a>.</div><?php endif; ?>
    </div>
  </div>
  <canvas data-qr-preview class="qr-preview" aria-label="Template preview"></canvas>
</div>

<div class="panel" data-share-cards
     data-name="<?= e($site['name']) ?>" data-host="<?= e(preg_replace('#^https?://#', '', $url)) ?>" data-logo="<?= e($logo) ?>"
     data-primary="<?= e($c['theme']['tokens']['--primary'] ?? '#111111') ?>" data-ink="<?= e($c['theme']['tokens']['--primary-ink'] ?? '#ffffff') ?>"
     data-accent="<?= e($c['theme']['tokens']['--accent'] ?? '#888888') ?>" data-currency="<?= e($site['currency_symbol']) ?>" data-on="<?= ($ent['share_cards']['status'] ?? '') === 'on' ? '1' : '0' ?>">
  <h2>Share cards <?= ($ent['share_cards']['status'] ?? '') === 'on' ? '' : icon('lock') ?></h2>
  <?php if (($ent['share_cards']['status'] ?? '') === 'on'): ?>
    <p class="muted small">Turn an offer, event or menu item into an image for Instagram posts, stories and WhatsApp status.</p>
    <div class="grid-2">
      <label>Content
        <select data-sc-source>
          <option value="offers/offers">Offers</option>
          <option value="events/events">Events</option>
          <option value="catalog/catalog_items">Catalog items</option>
        </select>
      </label>
      <label>Item <select data-sc-item><option>Loading…</option></select></label>
      <label>Format <select data-sc-format><option value="square">Instagram post (1080×1080)</option><option value="story">Story / WhatsApp status (1080×1920)</option></select></label>
    </div>
    <canvas data-sc-canvas class="qr-preview" aria-label="Share card preview"></canvas>
    <div class="form-actions"><button type="button" class="btn btn-primary" data-sc-download>Download image</button></div>
  <?php else: ?>
    <div class="locked-hint"><?= icon('lock') ?> Create ready-to-post images for offers, events and menu items with <a href="/plans">Premium</a>.</div>
  <?php endif; ?>
</div>

<div class="panel" data-utm data-base="<?= e($url) ?>">
  <h2>Campaign link builder <?= ($ent['utm']['status'] ?? '') === 'on' ? '' : icon('lock') ?></h2>
  <?php if (($ent['utm']['status'] ?? '') === 'on'): ?>
    <p class="muted small">Make a separate link for each poster, ad or post; Analytics then shows which one brought visitors.</p>
    <div class="grid-2">
      <label>Source (where) <input name="utm_source" placeholder="instagram, flyer, google-ads" data-utm-in></label>
      <label>Medium <input name="utm_medium" placeholder="social, print, cpc" data-utm-in></label>
      <label>Campaign name <input name="utm_campaign" placeholder="diwali-2026" data-utm-in></label>
    </div>
    <div class="copy-row"><input readonly data-utm-out aria-label="Campaign link" value="<?= e($url) ?>"><button type="button" class="btn" data-utm-copy>Copy</button></div>
  <?php else: ?>
    <div class="locked-hint"><?= icon('lock') ?> Track which posters and posts bring customers with <a href="/plans">Premium</a>.</div>
  <?php endif; ?>
</div>

<div class="panel">
  <h2>Ask happy customers for reviews</h2>
  <p class="muted small">Send this link after a visit — it opens your page straight at the review form.</p>
  <div class="copy-row">
    <input readonly value="<?= e($reviewUrl) ?>" aria-label="Review request link" data-copy-source-2>
    <button type="button" class="btn" data-copy-btn-2>Copy</button>
  </div>
  <label class="small">WhatsApp message template <textarea rows="3" data-review-msg><?= e($waMsg) ?></textarea></label>
  <a class="btn" target="_blank" rel="noopener" data-review-wa href="https://wa.me/?text=<?= rawurlencode($waMsg) ?>">Open in WhatsApp</a>
</div>

<div class="panel">
  <h2>Google Business Profile</h2>
  <ol class="small gbp-steps">
    <li>Search your business name on Google and open your Business Profile (or claim it at <a href="https://business.google.com" target="_blank" rel="noopener">business.google.com</a>).</li>
    <li>Choose <em>Ask for reviews</em> and copy the link.</li>
    <li>Paste it under <a href="?tab=settings">Settings → Social links → Google “Review us” link</a>. A “Review us on Google” button then appears on your page.</li>
    <li>Add your BizPage link as the <em>Website</em> on your Google profile, and keep your opening hours and photos the same on both.</li>
  </ol>
  <p class="small"><?= $googleReview ? '✓ Google review link is set.' : '○ Google review link not set yet.' ?></p>
</div>
