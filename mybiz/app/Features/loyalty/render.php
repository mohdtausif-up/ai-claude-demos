<?php /** @var array $data */ $s = $data['s']; ?>
<div class="card loyalty" data-loyalty data-needed="<?= (int)$s['stamps'] ?>">
  <div class="card-body">
    <p class="loyalty-reward">Collect <strong><?= (int)$s['stamps'] ?> stamps</strong> → <strong><?= e($s['reward']) ?></strong></p>
    <div class="stamps" aria-label="Your stamps">
      <?php for ($i = 0; $i < $s['stamps']; $i++): ?><span class="stamp" data-stamp="<?= $i ?>"></span><?php endfor; ?>
    </div>
    <?php if ($s['rules']): ?><p class="fine"><?= nl2br(e($s['rules'])) ?></p><?php endif; ?>
    <form class="inline-pin" data-loyalty-form>
      <label>Today's code from the staff <input name="pin" inputmode="numeric" pattern="\d{4}" maxlength="4" required autocomplete="off"></label>
      <button class="btn btn-primary" <?= $data['interactive'] ? '' : 'disabled' ?>>Collect stamp</button>
    </form>
    <p class="form-msg" role="status" data-loyalty-msg></p>
  </div>
</div>
