<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

if (is_post()) {
    try {
        if (post('action') === 'password') {
            ensure(password_verify((string)($_POST['current_password'] ?? ''), $user['password_hash']), 'Your current password is incorrect.');
            $new = (string)($_POST['password'] ?? '');
            $problem = password_problem($new, (string)($_POST['password_confirm'] ?? ''));
            ensure($problem === null, (string)$problem);
            db_update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT), 'updated_at' => now()], 'id = ?', [$user['id']]);
            session_regenerate_id(true);
            audit('auth.password_change', 'user', (int)$user['id']);
            flash('success', 'Your password has been changed.');
        } else {
            $phone = trim(post('phone'));
            ensure($phone === '' || preg_match('/^[+0-9 ()-]{7,20}$/', $phone) === 1, 'Enter a valid phone number.');
            db_update('users', ['phone' => $phone !== '' ? $phone : null, 'updated_at' => now()], 'id = ?', [$user['id']]);
            audit('profile.update', 'user', (int)$user['id']);
            flash('success', 'Profile updated.');
        }
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
    }
    redirect('profile.php');
}

$details = ['Email' => $user['email'], 'Role' => ucfirst($user['role'])];
if ($user['role'] === 'student') {
    $s = $user['student'];
    $details += ['Registration no.' => $s['registration_number'], 'Program' => $s['program_name'], 'Department' => $s['department_name'],
        'Semester' => $s['semester'], 'Session' => $s['session_name'], 'Status' => ucfirst($s['enrollment_status'])];
} elseif ($user['role'] === 'teacher') {
    $t = $user['teacher'];
    $details += ['Employee no.' => $t['employee_number'], 'Designation' => $t['designation'], 'Department' => $t['department_name'], 'Specialization' => $t['specialization']];
}
$details['Last sign-in'] = $user['last_login_at'] ? fmt_datetime($user['last_login_at']) : '—';

layout_start('My Profile');
?>
<div class="grid cols-side">
  <div class="card">
    <div class="row">
      <?= avatar($user['name'], 'lg') ?>
      <div><h2><?= e($user['name']) ?></h2><p class="muted"><?= e(ucfirst($user['role'])) ?> · <?= e(config('institution')) ?></p></div>
    </div>
    <dl class="kv mt">
      <?php foreach ($details as $label => $value): ?><dt><?= e($label) ?></dt><dd><?= e($value ?? '—') ?></dd><?php endforeach; ?>
    </dl>
    <p class="small muted mt">Name, email and academic details are managed by the administration. Contact <a href="mailto:<?= e(config('helpdesk_email')) ?>"><?= e(config('helpdesk_email')) ?></a> to correct them.</p>
  </div>

  <div class="stack">
    <?php card_start('Contact details'); ?>
      <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="action" value="contact">
        <?= field('Phone', input('phone', $user['phone'] ?? '', 'tel', ['maxlength' => 20, 'autocomplete' => 'tel'])) ?>
        <div class="form-actions"><button class="btn btn-primary">Save</button></div>
      </form>
    <?php card_end(); ?>
    <?php card_start('Change password'); ?>
      <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="action" value="password">
        <?= field('Current password', '<input class="input" type="password" name="current_password" required autocomplete="current-password">') ?>
        <div class="form-grid">
          <?= field('New password', '<input class="input" type="password" name="password" required minlength="8" autocomplete="new-password">', 'At least 8 characters with a letter and a number.') ?>
          <?= field('Confirm new password', '<input class="input" type="password" name="password_confirm" required autocomplete="new-password">') ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary">Change password</button></div>
      </form>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
