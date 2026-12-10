<?php
require __DIR__ . '/../app/bootstrap.php';

$token = get('token') ?: post('token');
$reset = $token !== '' ? db_one(
    'SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?',
    [hash('sha256', $token), now()]) : null;

$error = null;
if ($reset && is_post()) {
    $password = (string)($_POST['password'] ?? '');
    $error = password_problem($password, (string)($_POST['password_confirm'] ?? ''));
    if ($error === null) {
        db_transaction(function () use ($reset, $password) {
            db_update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'updated_at' => now()], 'id = ?', [$reset['user_id']]);
            db_update('password_resets', ['used_at' => now()], 'user_id = ? AND used_at IS NULL', [$reset['user_id']]);
        });
        audit('auth.password_reset', 'user', (int)$reset['user_id'], [], (int)$reset['user_id']);
        flash('success', 'Your password has been changed. You can now sign in.');
        redirect('login.php');
    }
}

html_head('Choose a New Password', 'auth-body');
?>
<main class="auth-main auth-standalone">
  <div class="auth-form-wrap">
    <img class="auth-logo" src="<?= e(url('assets/brand/campusone-horizontal-light.svg')) ?>" alt="<?= e(config('app_name')) ?>" width="160" height="41">
    <?php if (!$reset): ?>
      <header><h2>Link expired</h2><p>This reset link is invalid, already used or older than 30 minutes.</p></header>
      <a class="btn btn-primary btn-block" href="<?= e(url('forgot-password.php')) ?>">Request a new link</a>
    <?php else: ?>
      <header><h2>Choose a new password</h2><p>At least 8 characters, with a letter and a number.</p></header>
      <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= icon('error') ?><span><?= e($error) ?></span></div><?php endif; ?>
      <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <?= field('New password', '<span class="input-icon">' . icon('lock') . '<input class="input" id="password" type="password" name="password" autocomplete="new-password" required minlength="8"><button type="button" class="toggle-password" data-toggle-password="password" aria-label="Show password">' . icon('visibility') . '</button></span>') ?>
        <?= field('Confirm new password', '<span class="input-icon">' . icon('lock') . '<input class="input" type="password" name="password_confirm" autocomplete="new-password" required></span>') ?>
        <button type="submit" class="btn btn-primary btn-block">Save password</button>
      </form>
    <?php endif; ?>
  </div>
</main>
</body>
</html>
