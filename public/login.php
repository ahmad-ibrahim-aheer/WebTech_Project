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
    <div class="auth-panel-top">
      <div class="auth-brand">
        <img src="<?= e(url('assets/brand/campusone-horizontal-dark.svg')) ?>" alt="<?= e(config('app_name')) ?>" width="140" height="36">
        <span class="chip chip-dark"><?= e(config('institution_short')) ?> Portal</span>
      </div>
      <div>
        <p class="auth-eyebrow"><?= e(config('institution')) ?></p>
        <h1>One University. One Connected Campus.</h1>
        <p class="auth-lead">A unified digital workspace for students, faculty, and administration to manage courses, attendance, assessments, results, and AI-guided academic support.</p>
      </div>
    </div>

    <div class="auth-visual">
      <svg viewBox="0 0 400 180" role="img" aria-label="Abstract illustration of connected campus modules">
        <rect x="16" y="20" width="110" height="64" rx="8" fill="#141414" stroke="#2D2A3D" stroke-width="1.5"/>
        <circle cx="38" cy="44" r="10" fill="#6247D4"/>
        <rect x="56" y="38" width="54" height="6" rx="3" fill="#A8A3BD"/>
        <rect x="56" y="50" width="38" height="5" rx="2.5" fill="#475569"/>
        <rect x="146" y="20" width="110" height="64" rx="8" fill="#141414" stroke="#2D2A3D" stroke-width="1.5"/>
        <circle cx="168" cy="44" r="10" fill="#836EEC"/>
        <rect x="186" y="38" width="54" height="6" rx="3" fill="#A8A3BD"/>
        <rect x="186" y="50" width="42" height="5" rx="2.5" fill="#475569"/>
        <rect x="276" y="20" width="108" height="64" rx="8" fill="#141414" stroke="#2D2A3D" stroke-width="1.5"/>
        <circle cx="298" cy="44" r="10" fill="#0EA5E9"/>
        <rect x="316" y="38" width="52" height="6" rx="3" fill="#A8A3BD"/>
        <rect x="316" y="50" width="34" height="5" rx="2.5" fill="#475569"/>
        <path d="M71 84 V108 H201 M201 84 V108 M330 84 V108 H201" stroke="#475569" stroke-width="1.5" fill="none"/>
        <rect x="116" y="108" width="170" height="52" rx="8" fill="#6247D4"/>
        <rect x="136" y="124" width="84" height="7" rx="3.5" fill="#FFFFFF"/>
        <rect x="136" y="138" width="130" height="5" rx="2.5" fill="#F4F1FF"/>
      </svg>
    </div>

    <div class="auth-panel-foot">
      <span><?= e($session['name'] ?? '') ?> Academic Session</span>
      <span class="mono"><?= e(config('institution_domain')) ?></span>
    </div>
  </aside>

  <main class="auth-main">
    <div class="auth-form-wrap">
      <header>
        <h2>Welcome Back</h2>
        <p>Your university, connected.</p>
      </header>

      <?= flash_html() ?>
      <?php if ($error): ?>
        <div class="alert alert-danger" role="alert"><?= icon('error') ?><span><?= e($error) ?></span></div>
      <?php endif; ?>

      <form method="post" class="form" novalidate>
        <?= csrf_field() ?>
        <label class="field">
          <span class="field-label">University Email or Registration Number</span>
          <span class="input-icon">
            <?= icon('badge') ?>
            <input class="input" id="identifier" name="identifier" type="text" value="<?= e($identifier) ?>"
                   placeholder="name@<?= e(config('institution_domain')) ?> or UOS-2024-CS-047" autocomplete="username" required autofocus>
          </span>
        </label>
        <label class="field">
          <span class="field-label">Password</span>
          <span class="input-icon">
            <?= icon('lock') ?>
            <input class="input" id="password" name="password" type="password" autocomplete="current-password" required>
            <button type="button" class="toggle-password" data-toggle-password="password" aria-label="Show password"><?= icon('visibility') ?></button>
          </span>
        </label>
        <div class="row between">
          <label class="checkbox"><input type="checkbox" name="remember" value="1"> Remember me</label>
          <a class="small strong" href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Sign In to <?= e(config('app_name')) ?></button>
      </form>

      <?php if (config('debug')): ?>
        <div class="demo-box">
          <strong>Demo accounts</strong> <span class="muted">(development mode — click to fill)</span>
          <table>
            <?php foreach ([
                ['Student', 'UOS-2024-CS-047'],
                ['Teacher', 'ayesha.khan@uos.edu.pk'],
                ['Admin', 'admin@uos.edu.pk'],
            ] as [$role, $login]): ?>
              <tr>
                <td><?= e($role) ?></td>
                <td class="text-right"><button type="button" class="link-btn" data-demo-login="<?= e($login) ?>" data-demo-password="<?= e(DEMO_PASSWORD) ?>"><?= e($login) ?></button></td>
              </tr>
            <?php endforeach; ?>
          </table>
        </div>
      <?php endif; ?>

      <footer class="auth-footer">
        <span>Need help accessing your <?= e(config('institution_short')) ?> account?</span>
        <a class="strong" href="mailto:<?= e(config('helpdesk_email')) ?>">Contact IT Helpdesk</a>
        <button type="button" class="btn btn-secondary btn-sm btn-block" data-install-app hidden><?= icon('install_mobile') ?> Install the CampusOne app</button>
      </footer>
    </div>
  </main>
</div>
</body>
</html>
