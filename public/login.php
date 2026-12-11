<?php
require __DIR__ . '/../app/bootstrap.php';

if ($user = current_user()) {
    redirect(home_path($user['role']));
}

$error = null;
$identifier = '';
if (is_post()) {
    $identifier = post('identifier');
    $password = (string)($_POST['password'] ?? '');
    if ($identifier === '' || $password === '') {
        $error = 'Enter your university email or registration number and your password.';
    } else {
        $error = attempt_login($identifier, $password, !empty($_POST['remember']));
        if ($error === null) {
            $user = current_user();
            redirect(safe_next(get('next')) ?? home_path($user['role']));
        }
    }
}

$session = db_one('SELECT name FROM academic_sessions WHERE is_current = 1 LIMIT 1');
if (config('debug')) {
    require_once ROOT_PATH . '/database/seed.php';
}
html_head('Sign In', 'auth-body');
?>
<div class="auth">
  <aside class="auth-panel">
    <div class="auth-brand">
      <img src="<?= e(url('assets/brand/campusone-horizontal-dark.svg')) ?>" alt="<?= e(config('app_name')) ?>" width="150" height="38">
      <span class="chip chip-dark"><?= e(config('institution_short')) ?> Portal</span>
    </div>
    <div class="auth-copy">
      <p class="auth-eyebrow"><?= e(config('institution')) ?></p>
      <h1>One University. <span>One Connected Campus.</span></h1>
      <p class="auth-lead">Courses, attendance, results, requests and an AI study assistant, in one place for students, faculty and administration.</p>
    </div>
    <div class="auth-preview" aria-hidden="true">
      <div class="preview-card preview-classes">
        <div class="preview-head">
          <span class="preview-icon"><?= icon('calendar_month') ?></span>
          <span><strong>Today's classes</strong><small>3 sessions · Block C</small></span>
        </div>
        <ul class="preview-slots">
          <li class="is-live"><span class="preview-time">08:30</span><span><strong>Web Technologies</strong><small>CS-3501 · Room CS-101</small></span><em>Live</em></li>
          <li><span class="preview-time">11:30</span><span><strong>Artificial Intelligence</strong><small>CS-3502 · Room CS-102</small></span></li>
          <li><span class="preview-time">14:00</span><span><strong>Database Systems</strong><small>CS-3503 · Lab 2</small></span></li>
        </ul>
      </div>
      <div class="preview-card preview-ring">
        <span class="ring" style="--p: 86"><span>86%</span></span>
        <span><strong>Attendance</strong><small>On track this term</small></span>
      </div>
      <div class="preview-card preview-chat">
        <span class="preview-icon is-ai"><?= icon('auto_awesome') ?></span>
        <p>Two assignments are due this week. Shall I plan your study time?</p>
      </div>
    </div>
    <div class="auth-panel-foot">
      <span><?= icon('event_note') ?> <?= e($session['name'] ?? '') ?> Academic Session</span>
      <span class="mono"><?= e(config('institution_domain')) ?></span>
    </div>
  </aside>

  <main class="auth-main">
    <div class="auth-form-wrap">
      <header class="auth-head">
        <span class="auth-symbol"><img src="<?= e(url('assets/brand/campusone-symbol-light.svg')) ?>" alt="" width="30" height="30"></span>
        <h2>Welcome back</h2>
        <p>Sign in with your university account to continue.</p>
      </header>
      <?= flash_html() ?>
      <?php if ($error): ?>
        <div class="alert alert-danger" role="alert"><?= icon('error') ?><span><?= e($error) ?></span></div>
      <?php endif; ?>
      <form method="post" class="form" novalidate>
        <?= csrf_field() ?>
        <label class="field">
          <span class="field-label">University email or registration number</span>
          <span class="input-icon">
            <?= icon('badge') ?>
            <input class="input" id="identifier" name="identifier" type="text" value="<?= e($identifier) ?>"
                   placeholder="name@<?= e(config('institution_domain')) ?> or UOS-2024-CS-047" autocomplete="username" required autofocus>
          </span>
        </label>
        <label class="field">
          <span class="field-label field-label-row">Password <a class="small strong" href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a></span>
          <span class="input-icon">
            <?= icon('lock') ?>
            <input class="input" id="password" name="password" type="password" autocomplete="current-password" required>
            <button type="button" class="toggle-password" data-toggle-password="password" aria-label="Show password"><?= icon('visibility') ?></button>
          </span>
        </label>
        <label class="checkbox"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
        <button type="submit" class="btn btn-primary btn-block btn-lg">Sign in to <?= e(config('app_name')) ?> <?= icon('arrow_forward') ?></button>
      </form>
      <?php if (config('debug')): ?>
        <section class="demo-accounts" aria-labelledby="demo-title">
          <p class="auth-divider"><span id="demo-title">Try a demo account</span></p>
          <div class="demo-grid">
            <?php foreach ([
                ['Student', 'UOS-2024-CS-047', 'school'],
                ['Teacher', 'ayesha.khan@uos.edu.pk', 'co_present'],
                ['Admin', 'admin@uos.edu.pk', 'admin_panel_settings'],
            ] as [$role, $login, $roleIcon]): ?>
              <button type="button" class="demo-card" data-demo-login="<?= e($login) ?>" data-demo-password="<?= e(DEMO_PASSWORD) ?>" aria-label="Fill in the <?= e(strtolower($role)) ?> demo account" title="<?= e($login) ?>">
                <span class="demo-icon"><?= icon($roleIcon) ?></span>
                <span class="demo-text"><strong><?= e($role) ?></strong><small><?= e($login) ?></small></span>
              </button>
            <?php endforeach; ?>
          </div>
          <p class="demo-note">Development mode: a click fills in the form.</p>
        </section>
      <?php endif; ?>
      <footer class="auth-footer">
        <span>Need help with your <?= e(config('institution_short')) ?> account?</span>
        <a class="strong" href="mailto:<?= e(config('helpdesk_email')) ?>">Contact IT Helpdesk</a>
        <button type="button" class="btn btn-secondary btn-sm btn-block" data-install-app hidden><?= icon('install_mobile') ?> Install the CampusOne app</button>
      </footer>
    </div>
  </main>
</div>
</body>
</html>
