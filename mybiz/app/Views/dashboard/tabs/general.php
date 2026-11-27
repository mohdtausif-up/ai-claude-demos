<form class="panel" data-api-form="general">
  <h2>General</h2>
  <label>Business name <input name="name" required maxlength="120" value="<?= e($site['name']) ?>"></label>
  <label>Tagline <input name="tagline" maxlength="160" value="<?= e($site['tagline']) ?>" placeholder="One line about what you do"></label>
  <label>About your business
    <textarea name="description" rows="7" maxlength="5000" data-counter><?= e($site['description']) ?></textarea>
    <span class="small muted"><?= e($c['category']['starter']['description'] ?? 'Tell visitors your story and what makes you special.') ?></span>
  </label>
  <label>Established (year) <input name="established_year" type="number" min="1800" max="<?= date('Y') ?>" value="<?= e($site['established_year']) ?>"></label>
  <input type="hidden" name="updated_at" value="<?= e($site['updated_at']) ?>" data-updated-at-field>
  <div class="form-actions"><button class="btn btn-primary">Save</button><span class="form-msg" role="status"></span></div>
</form>
