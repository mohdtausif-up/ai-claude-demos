<h1>Request <?= e($r['ref']) ?></h1>
<p><a href="/admin/contact-requests">← All contact requests</a></p>
<section class="panel">
  <dl class="kv">
    <dt>Name</dt><dd><?= e($r['name']) ?></dd>
    <dt>Email</dt><dd><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a></dd>
    <dt>Business</dt><dd><?= e($r['business_name'] ?: '—') ?></dd>
    <dt>Phone</dt><dd><?= e($r['phone'] ?: '—') ?></dd>
    <dt>Interest</dt><dd><?= e($interest ?: '—') ?></dd>
    <dt>Received</dt><dd><?= e($r['created_at']) ?></dd>
    <dt>Status</dt><dd><?= e($r['status']) ?></dd>
  </dl>
  <h2>Message</h2>
  <p style="white-space:pre-wrap"><?= e($r['message']) ?></p>
</section>
<section class="panel">
  <h2>Follow-up</h2>
  <form method="post" action="/admin/contact-requests/<?= (int)$r['id'] ?>">
    <?= csrf_field() ?>
    <label>Status
      <select name="status">
        <?php foreach (['new', 'contacted', 'closed'] as $s): ?>
          <option value="<?= e($s) ?>" <?= $r['status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Internal notes
      <textarea name="admin_notes" rows="4" maxlength="2000"><?= e($r['admin_notes'] ?? '') ?></textarea>
    </label>
    <button class="btn btn-primary" type="submit">Save</button>
  </form>
</section>
