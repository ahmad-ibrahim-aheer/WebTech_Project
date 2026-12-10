<?php
define('SKIP_DB_CHECK', true);
require __DIR__ . '/../app/bootstrap.php';
require_once ROOT_PATH . '/database/install.php';

if (db_ready()) {
    redirect('login.php');
}

$error = null;
if (is_post()) {
    try {
        install_database();
        flash('success', 'Database installed with demo data. Sign in with one of the demo accounts.');
        redirect('login.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

html_head('Set up CampusOne', 'auth-body');
?>
<main class="setup-card card">
  <img class="auth-logo" src="<?= e(url('assets/brand/campusone-horizontal-light.svg')) ?>" alt="<?= e(config('app_name')) ?>" width="160" height="41">
  <h1 class="mt">Install the database</h1>
  <p class="muted mt-sm">CampusOne could not find its tables. Installing creates the schema and loads demo data
    (a semester of courses, attendance, assignments, results and requests).</p>
  <dl class="kv mt">
    <dt>Driver</dt><dd><?= e(db_driver()) ?></dd>
    <?php if (db_driver() === 'sqlite'): ?>
      <dt>File</dt><dd class="mono"><?= e(config('db.sqlite_path')) ?></dd>
    <?php else: ?>
      <dt>Server</dt><dd class="mono"><?= e(config('db.mysql.host') . ':' . config('db.mysql.port') . ' / ' . config('db.mysql.database')) ?></dd>
    <?php endif; ?>
  </dl>
  <?php if ($error): ?><div class="alert alert-danger mt" role="alert"><?= icon('error') ?><span><?= e($error) ?></span></div><?php endif; ?>
  <form method="post" class="mt">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-primary"><?= icon('database') ?> Install with demo data</button>
  </form>
  <p class="small muted mt">From a terminal you can run <code>php database/install.php</code> instead.</p>
</main>
</body>
</html>
