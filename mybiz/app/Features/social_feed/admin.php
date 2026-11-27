<?php
use App\Services\Sites;
/** @var array $site @var array $ent */
$cfg = Sites::featureConfig($site, 'social_feed');
$limit = (int)($ent['limits']['posts'] ?? 0);
?>
<form class="panel" data-feature-config="social_feed">
  <h2>Social feed</h2>
  <p class="muted small">Embeds load only when a visitor taps them, so your page stays fast and cookie-free by default.</p>
  <label>Facebook Page link <input type="url" name="facebook" value="<?= e($cfg['facebook'] ?? '') ?>" placeholder="https://www.facebook.com/yourpage"></label>
  <label>Instagram post or reel links — one per line (up to <?= $limit === -1 ? 'unlimited' : $limit ?>)
    <textarea name="instagram_text" rows="5" placeholder="https://www.instagram.com/p/ABC123/"><?= e(implode("\n", (array)($cfg['instagram'] ?? []))) ?></textarea>
  </label>
  <div class="form-actions"><button class="btn btn-primary">Save</button><span class="form-msg" role="status"></span></div>
</form>
