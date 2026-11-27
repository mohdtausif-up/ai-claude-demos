<?php
$seoOn = ($ent['seo_tools']['status'] ?? '') === 'on';
$social = $c['social'];
$seo = $c['seo'];
$host = parse_url(app_url(), PHP_URL_HOST);
?>
<form class="panel" data-api-form="settings" data-slug-form>
  <h2>Page link</h2>
  <label>Link
    <span class="slug-input"><span class="slug-prefix"><?= e($host) ?>/</span><input name="slug" value="<?= e($site['slug']) ?>" maxlength="40" pattern="[a-z0-9]+(-[a-z0-9]+)*" data-slug data-site="<?= (int)$site['id'] ?>" spellcheck="false" autocomplete="off"></span>
  </label>
  <p class="slug-status small" data-slug-status aria-live="polite"></p>
  <p class="small muted">The old link keeps redirecting for 90 days.<?= $slugDays > 0 ? " On your plan you can change it once every $slugDays days." : '' ?></p>
  <div class="form-actions"><button class="btn btn-primary">Save link</button><span class="form-msg" role="status"></span></div>
</form>

<form class="panel" data-api-form="settings">
  <h2>Social links</h2>
  <div class="grid-2">
    <?php foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X (Twitter)', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'linkedin' => 'LinkedIn', 'website' => 'Other website', 'google_review' => 'Google "Review us" link'] as $k => $l): ?>
      <label><?= e($l) ?> <input type="url" name="social[<?= $k ?>]" value="<?= e($social[$k] ?? '') ?>" placeholder="https://"></label>
    <?php endforeach; ?>
  </div>
  <input type="hidden" name="social[_]" value="">
  <div class="form-actions"><button class="btn btn-primary">Save social links</button><span class="form-msg" role="status"></span></div>
</form>

<form class="panel" data-api-form="settings">
  <h2>BizPage directory</h2>
  <p class="muted small">Published pages are listed in the public <a href="/directory" target="_blank">BizPage directory</a> so nearby customers can find you.</p>
  <?php $dirOn = ($c['settings']['directory'] ?? true) !== false; ?>
  <div class="grid-2">
    <label>City / area <input name="city" maxlength="80" value="<?= e($site['city']) ?>" placeholder="e.g. Bengaluru"></label>
    <label>Listing <select name="directory"><option value="1" <?= $dirOn ? 'selected' : '' ?>>Show my page in the directory</option><option value="0" <?= $dirOn ? '' : 'selected' ?>>Don't list my page</option></select></label>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save</button><span class="form-msg" role="status"></span></div>
</form>

<form class="panel" data-api-form="settings">
  <h2>Region</h2>
  <div class="grid-2">
    <label>Time zone (for opening hours & events)
      <select name="timezone">
        <?php foreach ($timezones as $tz): ?><option value="<?= e($tz) ?>" <?= $tz === $site['timezone'] ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Currency code <input name="currency" maxlength="3" value="<?= e($site['currency']) ?>"></label>
    <label>Currency symbol <input name="currency_symbol" maxlength="8" value="<?= e($site['currency_symbol']) ?>"></label>
    <label>Symbol position
      <select name="symbol_position"><option value="before" <?= $site['symbol_position'] === 'before' ? 'selected' : '' ?>>Before (₹100)</option><option value="after" <?= $site['symbol_position'] === 'after' ? 'selected' : '' ?>>After (100 kr)</option></select>
    </label>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save region</button><span class="form-msg" role="status"></span></div>
</form>

<?php if (($ent['whatsapp_order']['status'] ?? '') === 'on'): ?>
<form class="panel" data-api-form="settings">
  <h2>WhatsApp ordering</h2>
  <p class="muted small">Every catalog item shows an “Order on WhatsApp” button using your first location's WhatsApp number. Placeholders: <code>{item}</code> <code>{price}</code> <code>{business}</code></p>
  <label>Message template <input name="whatsapp_template" maxlength="300" value="<?= e($c['settings']['whatsapp_template'] ?? '') ?>" placeholder="Hi {business}, I would like to order: {item}"></label>
  <div class="form-actions"><button class="btn btn-primary">Save</button><span class="form-msg" role="status"></span></div>
</form>
<?php endif; ?>

<div class="panel">
  <div class="collection-head"><h2>SEO checklist</h2><span class="seo-score seo-<?= $seoAudit['score'] >= 80 ? 'good' : ($seoAudit['score'] >= 50 ? 'ok' : 'low') ?>"><?= (int)$seoAudit['score'] ?>/100</span></div>
  <div class="serp-preview" aria-label="Google result preview">
    <span class="serp-url"><?= e(preg_replace('#^https?://#', '', \App\Services\Sites::publicUrl($site))) ?></span>
    <span class="serp-title"><?= e(mb_strimwidth($seoAudit['title'], 0, 62, '…')) ?></span>
    <span class="serp-desc"><?= e(mb_strimwidth($seoAudit['description'], 0, 160, '…')) ?></span>
  </div>
  <ul class="seo-checks">
    <?php foreach ($seoAudit['checks'] as $ch): ?><li class="<?= $ch['ok'] ? 'ok' : 'todo' ?>"><?= $ch['ok'] ? '✓' : '○' ?> <strong><?= e($ch['label']) ?></strong><?= $ch['ok'] ? '' : ' <span class="muted small">— ' . e($ch['hint']) . '</span>' ?></li><?php endforeach; ?>
  </ul>
  <details><summary class="small">Structured data Google sees (JSON-LD)</summary><pre class="code-preview"><?= e($jsonLdPreview) ?></pre></details>
</div>

<form class="panel" data-api-form="settings">
  <h2>Analytics & ad tags <?= ($ent['tracking_tags']['status'] ?? '') === 'on' ? '' : icon('lock') ?></h2>
  <?php if (($ent['tracking_tags']['status'] ?? '') === 'on'): $tg = $c['settings']['tags'] ?? []; ?>
    <p class="muted small">Tags load only after a visitor accepts the cookie banner shown on your page.</p>
    <div class="grid-2">
      <label>Google Analytics 4 ID <input name="tags[ga4]" value="<?= e($tg['ga4'] ?? '') ?>" placeholder="G-XXXXXXXXXX"></label>
      <label>Google Tag Manager ID <input name="tags[gtm]" value="<?= e($tg['gtm'] ?? '') ?>" placeholder="GTM-XXXXXXX"></label>
      <label>Meta (Facebook) Pixel ID <input name="tags[pixel]" value="<?= e($tg['pixel'] ?? '') ?>" placeholder="123456789012345"></label>
    </div>
    <input type="hidden" name="tags[_]" value="">
    <div class="form-actions"><button class="btn btn-primary">Save tags</button><span class="form-msg" role="status"></span></div>
  <?php else: ?>
    <div class="locked-hint"><?= icon('lock') ?> Connect Google Analytics, Tag Manager and Meta Pixel with <a href="/plans">Premium</a>.</div>
  <?php endif; ?>
</form>

<form class="panel" data-api-form="settings" data-seo-form>
  <h2>SEO & social preview <?= $seoOn ? '' : icon('lock') ?></h2>
  <?php if ($seoOn): ?>
    <label>Page title <input name="seo[title]" maxlength="70" value="<?= e($seo['title'] ?? '') ?>" placeholder="<?= e($site['name']) ?>"></label>
    <label>Meta description <textarea name="seo[description]" maxlength="170" rows="2"><?= e($seo['description'] ?? '') ?></textarea></label>
    <div class="image-field" data-image-field="seo[og_media_id]" data-local>
      <span class="label">Share image (shown on WhatsApp / Facebook)</span>
      <div class="image-preview image-preview-wide"><?php if ($ogUrl): ?><img src="<?= e($ogUrl) ?>" alt=""><?php else: ?><span>Uses your cover image</span><?php endif; ?></div>
      <input type="hidden" name="seo[og_media_id]" value="<?= e($seo['og_media_id'] ?? '') ?>">
      <label class="btn-sm file-btn">Upload<input type="file" accept="image/*" hidden data-upload></label>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Save SEO</button><span class="form-msg" role="status"></span></div>
  <?php else: ?>
    <p class="muted small">Your page already gets an automatic title, description, social preview and Google business markup.</p>
    <div class="locked-hint"><?= icon('lock') ?> Customise your search title, description and share image with <a href="/plans">Premium</a>.</div>
  <?php endif; ?>
</form>

<div class="panel danger-zone">
  <h2>Delete this site</h2>
  <p>The page goes offline and its link becomes available to others.</p>
  <form data-delete-site class="inline-form">
    <label>Type <strong><?= e($site['slug']) ?></strong> to confirm <input name="confirm" autocomplete="off"></label>
    <button class="btn btn-danger">Delete site</button>
    <span class="form-msg" role="status"></span>
  </form>
</div>
