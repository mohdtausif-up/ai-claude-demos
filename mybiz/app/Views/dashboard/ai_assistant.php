<?php
/** @var array $site @var array $user @var string $status @var bool $enabled @var array $credits @var array $tasks @var array $languages @var bool $canEdit @var string $description */
$siteId = (int)$site['id'];
$base = '/api/sites/' . $siteId . '/ai';
$unlimited = $credits['limit'] === -1;
?>
<h1>AI writing assistant</h1>
<p class="muted">Draft text for your page in seconds. Drafts are only suggestions — check facts, prices and claims before you use them.</p>

<?php if ($status !== 'on'): ?>
  <section class="panel">
    <h2>Available on a higher plan</h2>
    <p><?= $status === 'locked' ? 'The AI writing assistant is included in Premium and Business plans.' : 'The AI writing assistant is turned off for your account.' ?></p>
    <?= view('contact/cta', ['plan' => '', 'feature' => 'ai_assistant', 'label' => 'Contact us about the AI assistant'], null) ?>
  </section>
<?php else: ?>
  <?php if (empty($aiStatus['configured'])): ?>
    <div class="alert alert-err" role="status">The AI assistant is unavailable right now. Please try again later.</div>
  <?php endif; ?>

  <section class="panel">
    <h2>Turn on for this page</h2>
    <p class="small muted">Nothing is sent to the AI until you switch this on and press Generate.</p>
    <form data-json-form data-endpoint="<?= e($base . '/settings') ?>" data-reload>
      <label class="check"><input type="checkbox" name="enabled" <?= $enabled ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> Let me use the AI writing assistant on this page</label>
      <?php if ($canEdit): ?><button class="btn btn-sm" type="submit">Save</button><?php endif; ?>
      <p class="small" data-msg role="status"></p>
    </form>
  </section>

  <section class="panel">
    <h2>Credits this month</h2>
    <p>
      <?php if ($unlimited): ?>
        <strong>Unlimited</strong> on your plan.
      <?php else: ?>
        <strong><?= (int)$credits['remaining'] ?></strong> of <?= (int)$credits['limit'] ?> credits left. Each draft uses 1 credit; failed drafts are not charged.
      <?php endif; ?>
    </p>
  </section>

  <section class="panel">
    <h2>Write a draft</h2>
    <?php if (!$enabled): ?>
      <p class="alert alert-ok">Turn the assistant on above to start.</p>
    <?php endif; ?>
    <form data-json-form data-endpoint="<?= e($base . '/generate') ?>" data-after="draft" <?= $enabled && $canEdit ? '' : 'data-disabled' ?>>
      <label>What do you want to write?
        <select name="task" data-task-select>
          <?php foreach ($tasks as $key => [$label, , $cost]): ?>
            <option value="<?= e($key) ?>"><?= e($label) ?> (<?= (int)$cost ?> credit<?= $cost === 1 ? '' : 's' ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Your notes or the text to start from <span class="small muted">(optional for About and FAQ)</span>
        <textarea name="input" rows="4" maxlength="1000" placeholder="e.g. family-run since 1998, vegetarian menu, open late on Fridays"></textarea>
      </label>
      <label data-language-wrap hidden>Language
        <select name="language">
          <?php foreach ($languages as $lang): ?><option value="<?= e($lang) ?>"><?= e($lang) ?></option><?php endforeach; ?>
        </select>
      </label>
      <button class="btn btn-primary" type="submit" <?= $enabled && $canEdit ? '' : 'disabled' ?>>Generate draft</button>
      <p class="small" data-msg role="status"></p>
    </form>
  </section>

  <section class="panel" data-draft-panel hidden>
    <h2>Draft</h2>
    <label>Review and edit before using
      <textarea id="ai-draft" rows="8" maxlength="1500" aria-label="AI draft"></textarea>
    </label>
    <div class="btn-row">
      <button type="button" class="btn" data-copy="#ai-draft">Copy</button>
      <?php if ($canEdit): ?>
        <button type="button" class="btn btn-primary" data-apply="<?= e($base . '/apply') ?>" data-target="description">Use as About text</button>
      <?php endif; ?>
      <button type="button" class="btn" data-discard>Discard</button>
    </div>
    <p class="small muted">“Use as About text” replaces your current About text. For catalog, offers or FAQ, copy the draft into the right field.</p>
    <p class="small" data-msg role="status"></p>
  </section>

  <section class="panel">
    <h2>Current About text</h2>
    <p class="small"><?= $description !== '' ? nl2br(e($description)) : '<span class="muted">Nothing written yet.</span>' ?></p>
  </section>
<?php endif; ?>

<script type="module" src="<?= asset('js/phase5-ai-social.js') ?>"></script>
