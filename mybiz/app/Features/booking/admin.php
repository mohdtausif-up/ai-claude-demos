<?php
use App\Core\DB;
use App\Services\Booking;
use App\Services\Sites;
/** @var array $site @var array $ent */
$cfg = Sites::featureConfig($site, 'booking');
$s = Booking::settings($site);
$view = in_array($_GET['view'] ?? '', ['upcoming', 'requested', 'past', 'all'], true) ? $_GET['view'] : 'upcoming';
$today = Sites::localNow($site)->format('Y-m-d');
$where = match ($view) {
    'requested' => "status = 'requested'",
    'past' => 'date < ?',
    'all' => '1=1',
    default => "date >= ? AND status IN ('requested','confirmed')",
};
$params = str_contains($where, '?') ? [$site['id'], $today] : [$site['id']];
$rows = DB::all("SELECT * FROM reservations WHERE site_id = ? AND $where ORDER BY date " . ($view === 'past' ? 'DESC' : 'ASC') . ", time LIMIT 300", $params);
$limit = (int)($ent['limits']['per_month'] ?? 0);
$used = (int)DB::value("SELECT COUNT(*) FROM reservations WHERE site_id = ? AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')", [$site['id']]);
$pill = ['requested' => 'pending', 'confirmed' => 'active', 'declined' => 'suspended', 'cancelled' => 'unpublished', 'completed' => 'unpublished'];
?>
<div class="panel">
  <div class="collection-head"><h2>Booking requests</h2><span class="muted small">This month: <?= $used ?> / <?= $limit === -1 ? '∞' : $limit ?></span></div>
  <p class="inline-checks"><?php foreach (['upcoming' => 'Upcoming', 'requested' => 'Needs reply', 'past' => 'Past', 'all' => 'All'] as $k => $l): ?><a class="btn-sm <?= $view === $k ? 'btn-primary' : '' ?>" href="?tab=booking&view=<?= $k ?>"><?= $l ?></a> <?php endforeach; ?></p>
  <?php if (!$rows): ?><p class="empty">No bookings here.</p><?php endif; ?>
  <?php foreach ($rows as $r): $wa = preg_replace('/\D+/', '', $r['phone']); ?>
    <div class="review-admin status-<?= $r['status'] === 'requested' ? 'pending' : 'approved' ?>" data-booking-id="<?= (int)$r['id'] ?>">
      <div class="ra-head"><strong><?= e(Booking::describe($r)) ?></strong><span class="pill pill-<?= e($pill[$r['status']]) ?>"><?= e($r['status']) ?></span></div>
      <p class="small"><?= e($r['name']) ?> · <a href="tel:<?= e(preg_replace('/[^\d+]/', '', $r['phone'])) ?>"><?= e($r['phone']) ?></a>
        <?php if ($wa): ?> · <a target="_blank" rel="noopener" href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode("Hi {$r['name']}, this is {$site['name']} about your booking on " . Booking::describe($r) . '.') ?>">WhatsApp</a><?php endif; ?>
        <?php if ($r['email']): ?> · <?= e($r['email']) ?><?php endif; ?></p>
      <?php if ($r['message']): ?><p><?= nl2br(e($r['message'])) ?></p><?php endif; ?>
      <form class="ra-reply" data-booking-form>
        <input name="note" maxlength="500" placeholder="Message to the customer (included in the email)" value="<?= e($r['owner_note']) ?>">
        <div class="ra-actions">
          <?php if ($r['status'] !== 'confirmed'): ?><button class="btn-sm btn-primary" name="status" value="confirmed">Confirm</button><?php endif; ?>
          <?php if ($r['status'] === 'requested'): ?><button class="btn-sm" name="status" value="declined">Decline</button><?php endif; ?>
          <?php if ($r['status'] === 'confirmed'): ?><button class="btn-sm" name="status" value="completed">Mark completed</button><button class="btn-sm btn-ghost" name="status" value="cancelled">Cancel</button><?php endif; ?>
        </div>
      </form>
    </div>
  <?php endforeach; ?>
</div>

<form class="panel" data-feature-config="booking">
  <h2>Booking settings</h2>
  <div class="grid-2">
    <label>Type
      <select name="mode"><?php foreach (['table' => 'Table reservation', 'appointment' => 'Appointment', 'stay' => 'Stay / room (date range)', 'trial' => 'Trial / class request'] as $k => $l): ?><option value="<?= $k ?>" <?= $s['mode'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
    </label>
    <label>Button text <input name="cta" maxlength="40" value="<?= e($cfg['cta'] ?? '') ?>" placeholder="<?= e($s['cta']) ?>"></label>
    <label>Minimum notice (hours) <input type="number" min="0" max="168" name="notice_hours" value="<?= (int)$s['notice_hours'] ?>"></label>
    <label>Book up to (days ahead) <input type="number" min="1" max="365" name="max_days_ahead" value="<?= (int)$s['max_days_ahead'] ?>"></label>
    <label>Max party size / guests <input type="number" min="1" max="500" name="max_party" value="<?= (int)$s['max_party'] ?>"></label>
  </div>
  <label>Intro text <textarea name="intro" rows="2" maxlength="500"><?= e($cfg['intro'] ?? '') ?></textarea></label>
  <label>Services (appointments) — one per line; leave empty to use your catalog <textarea name="services" rows="3" maxlength="2000"><?= e($cfg['services'] ?? '') ?></textarea></label>
  <div class="form-actions"><button class="btn btn-primary">Save settings</button><span class="form-msg" role="status"></span></div>
</form>
