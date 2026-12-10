<?php
require __DIR__ . '/../app/bootstrap.php';

$sent = false;
$devLink = null;
if (is_post()) {
    $email = mb_strtolower(post('email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Enter a valid email address.');
        redirect('forgot-password.php');
    }
    $user = db_one("SELECT id FROM users WHERE LOWER(email) = ? AND status = 'active'", [$email]);
    if ($user) {
        $token = bin2hex(random_bytes(32));
        db_update('password_resets', ['used_at' => now()], 'user_id = ? AND used_at IS NULL', [$user['id']]);
        db_insert('password_resets', [
            'user_id' => $user['id'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() + 1800),
            'created_at' => now(),
        ]);
        audit('auth.password_reset_requested', 'user', (int)$user['id'], [], (int)$user['id']);
        // There is no mail server in this project. In development mode the link is shown on screen instead.
        if (config('debug')) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $devLink = $scheme . '://' . $_SERVER['HTTP_HOST'] . url('reset-password.php?token=' . $token);
        }
    }
    $sent = true; // Same message whether or not the account exists.
}

html_head('Reset Password', 'auth-body');
?>
<main class="auth-main auth-standalone">
  <div class="auth-form-wrap">
    <img src="<?= e(url('assets/brand/campusone-horizontal-light.svg')) ?>" alt="<?= e(config('app_name')) ?>"  class="auth-logo" width="160" height="41">
    <header>
      <h2>Reset Password</h2>
      <p>Enter your official university email address to receive a password reset link.</p>
    </header>
    <?= flash_html() ?>
    <?php if ($sent): ?>
      <div class="alert alert-success" role="status"><?= icon('mark_email_read') ?>
        <span>If an account exists for that address, reset instructions have been sent. Check your @<?= e(config('institution_domain')) ?> inbox within 5 minutes.</span>
      </div>
      <?php if ($devLink): ?>
        <div class="demo-box"><strong>Development mode:</strong> no mail server is configured, so here is the link that would be emailed (valid for 30 minutes):<br>
          <a href="<?= e($devLink) ?>" style="word-break:break-all"><?= e($devLink) ?></a></div>
      <?php endif; ?>
    <?php endif; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label class="field">
        <span class="field-label">University Email</span>
        <span class="input-icon"><?= icon('mail') ?><input class="input" type="email" name="email" placeholder="name@<?= e(config('institution_domain')) ?>" required autocomplete="email"></span>
      </label>
      <button type="submit" class="btn btn-primary btn-block">Send Reset Request</button>
      <a class="btn btn-ghost btn-block" href="<?= e(url('login.php')) ?>"><?= icon('arrow_back') ?> Return to Sign In</a>
    </form>
  </div>
</main>
</body>
</html>
