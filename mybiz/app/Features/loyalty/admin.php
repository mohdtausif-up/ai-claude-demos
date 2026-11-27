<?php
use App\Core\DB;
use App\Services\Loyalty;
/** @var array $site */
$s = Loyalty::settings($site);
$stats = DB::one('SELECT COUNT(*) cards, COALESCE(SUM(rewards_earned), 0) rewards, SUM(last_stamp_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY) today FROM loyalty_cards WHERE site_id = ?', [$site['id']]);
?>
<div class="panel">
  <h2>Stamp card</h2>
  <div class="stat-tiles">
    <div class="stat"><span class="stat-num pin-display"><?= e(Loyalty::todayPin($site)) ?></span><span class="stat-label">Today's code — tell customers at the counter</span></div>
    <div class="stat"><span class="stat-num"><?= (int)$stats['cards'] ?></span><span class="stat-label">Cards</span></div>
    <div class="stat"><span class="stat-num"><?= (int)$stats['today'] ?></span><span class="stat-label">Stamps in the last 24 h</span></div>
    <div class="stat"><span class="stat-num"><?= (int)$stats['rewards'] ?></span><span class="stat-label">Rewards earned</span></div>
  </div>
  <p class="small muted">The code changes every day automatically. If it leaks, generate a new one. Each card gets at most one stamp every 4 hours.</p>
  <button type="button" class="btn-sm" data-loyalty-rotate>Generate a new code now</button>
</div>
<form class="panel" data-feature-config="loyalty">
  <h2>Card settings</h2>
  <div class="grid-2">
    <label>Stamps needed <input type="number" name="stamps" min="2" max="20" value="<?= (int)$s['stamps'] ?>"></label>
    <label>Reward <input name="reward" maxlength="100" value="<?= e($s['reward']) ?>"></label>
  </div>
  <label>Rules (optional) <textarea name="rules" rows="2" maxlength="500" placeholder="One stamp per visit over ₹200. Valid for 6 months."><?= e($s['rules']) ?></textarea></label>
  <input type="hidden" name="seed" value="<?= e($s['seed']) ?>">
  <div class="form-actions"><button class="btn btn-primary">Save</button><span class="form-msg" role="status"></span></div>
</form>
