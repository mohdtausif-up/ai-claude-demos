<h1>Sign in to post</h1>
<p class="small muted"><strong>Local development:</strong> Google sign-in is not configured, so you can sign in with any name and email.</p>
<form method="post" action="/auth/visitor/dev" style="text-align:left">
  <?= csrf_field() ?>
  <input type="hidden" name="slug" value="<?= e($slug) ?>">
  <label>Your name <input name="name" required maxlength="100"></label>
  <label>Email <input type="email" name="email" required></label>
  <button class="btn btn-primary btn-block">Continue</button>
</form>
