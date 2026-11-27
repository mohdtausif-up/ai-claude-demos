<?php
use App\Core\DB;
use App\Services\Booking;
/** @var array $site */
$q = trim((string)($_GET['q'] ?? ''));
$type = in_array($_GET['type'] ?? '', ['lead', 'booking'], true) ? $_GET['type'] : '';
$open = ($_GET['open'] ?? '') === '1';
$like = '%' . $q . '%';
$items = [];
if ($type !== 'booking') {
    foreach (DB::all("SELECT * FROM leads WHERE site_id = ? AND (? = '' OR name LIKE ? OR email LIKE ? OR phone LIKE ? OR message LIKE ?)" . ($open ? " AND status IN ('new','contacted')" : '') . ' ORDER BY id DESC LIMIT 300', [$site['id'], $q, $like, $like, $like, $like]) as $l) {
        $items[] = ['type' => 'lead', 'id' => $l['id'], 'when' => $l['created_at'], 'name' => $l['name'], 'phone' => $l['phone'], 'email' => $l['email'],
            'summary' => mb_substr((string)$l['message'], 0, 160), 'status' => $l['status'], 'note' => $l['note'], 'statuses' => ['new', 'contacted', 'won', 'closed']];
    }
}
if ($type !== 'lead') {
    foreach (DB::all("SELECT * FROM reservations WHERE site_id = ? AND (? = '' OR name LIKE ? OR email LIKE ? OR phone LIKE ? OR message LIKE ?)" . ($open ? " AND status = 'requested'" : '') . ' ORDER BY id DESC LIMIT 300', [$site['id'], $q, $like, $like, $like, $like]) as $r) {
        $items[] = ['type' => 'booking', 'id' => $r['id'], 'when' => $r['created_at'], 'name' => $r['name'], 'phone' => $r['phone'], 'email' => $r['email'],
            'summary' => Booking::describe($r) . ($r['message'] ? ' — ' . mb_substr($r['message'], 0, 100) : ''), 'status' => $r['status'], 'note' => $r['owner_note'],
            'statuses' => ['requested', 'confirmed', 'declined', 'cancelled', 'completed']];
    }
}
usort($items, fn($a, $b) => strcmp($b['when'], $a['when']));
?>
<div class="panel">
  <div class="collection-head">
    <h2>Lead inbox</h2>
    <a class="btn-sm" href="/dashboard/sites/<?= (int)$site['id'] ?>/inbox.csv">Export all (CSV)</a>
  </div>
  <form class="search-bar" method="get">
    <input type="hidden" name="tab" value="crm">
    <input name="q" value="<?= e($q) ?>" placeholder="Search name, phone, email, message" aria-label="Search">
    <select name="type" aria-label="Type"><option value="">Enquiries & bookings</option><option value="lead" <?= $type === 'lead' ? 'selected' : '' ?>>Enquiries</option><option value="booking" <?= $type === 'booking' ? 'selected' : '' ?>>Bookings</option></select>
    <label class="check-inline"><input type="checkbox" name="open" value="1" <?= $open ? 'checked' : '' ?>> Open only</label>
    <button class="btn">Filter</button>
  </form>
  <?php if (!$items): ?><p class="empty">Nothing matches.</p><?php endif; ?>
  <div class="table-wrap">
    <table class="tbl small crm">
      <thead><tr><th>When (UTC)</th><th>Type</th><th>Contact</th><th>Details</th><th>Status</th><th>Reply</th></tr></thead>
      <?php foreach ($items as $it): $wa = preg_replace('/\D+/', '', $it['phone']); ?>
        <tr data-crm-type="<?= $it['type'] ?>" data-crm-id="<?= (int)$it['id'] ?>">
          <td><?= e(substr($it['when'], 0, 16)) ?></td>
          <td><span class="pill"><?= $it['type'] === 'lead' ? 'Enquiry' : 'Booking' ?></span></td>
          <td><strong><?= e($it['name']) ?></strong><span class="d-block"><?= e($it['phone']) ?></span><span class="d-block muted"><?= e($it['email']) ?></span></td>
          <td><?= e($it['summary']) ?><?php if ($it['note']): ?><span class="d-block muted">📝 <?= e($it['note']) ?></span><?php endif; ?></td>
          <td><select data-crm-status aria-label="Status"><?php foreach ($it['statuses'] as $s): ?><option <?= $it['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></td>
          <td class="nowrap">
            <?php if ($wa): ?><a class="btn-sm" target="_blank" rel="noopener" href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode("Hi {$it['name']}, this is {$site['name']}.") ?>">WhatsApp</a><?php endif; ?>
            <?php if ($it['email']): ?><a class="btn-sm" href="mailto:<?= e($it['email']) ?>?subject=<?= rawurlencode($site['name']) ?>">Email</a><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>
