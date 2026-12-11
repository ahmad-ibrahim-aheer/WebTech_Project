<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

if (is_post()) {
    try {
        $action = post('action');
        if ($action === 'photo') {
            $path = store_avatar('photo');
            $old = $user['avatar_path'] ?? null;
            db_update('users', ['avatar_path' => $path, 'updated_at' => now()], 'id = ?', [$user['id']]);
            delete_avatar_file($old);
            audit('profile.photo_update', 'user', (int)$user['id']);
            flash('success', 'Your profile photo has been updated.');
        } elseif ($action === 'photo_remove') {
            db_update('users', ['avatar_path' => null, 'updated_at' => now()], 'id = ?', [$user['id']]);
            delete_avatar_file($user['avatar_path'] ?? null);
            audit('profile.photo_remove', 'user', (int)$user['id']);
            flash('success', 'Your profile photo has been removed.');
        } elseif ($action === 'password') {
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

$tag = null;
$details = ['Email' => $user['email']];
if ($user['role'] === 'student') {
    $s = $user['student'];
    $tag = $s['registration_number'];
    $details += ['Program' => $s['program_name'], 'Department' => $s['department_name'],
        'Semester' => 'Semester ' . $s['semester'], 'Session' => $s['session_name'], 'Status' => ucfirst($s['enrollment_status'])];
} elseif ($user['role'] === 'teacher') {
    $t = $user['teacher'];
    $tag = $t['employee_number'];
    $details += ['Designation' => $t['designation'], 'Department' => $t['department_name'], 'Specialization' => $t['specialization']];
}
$details['Last sign-in'] = $user['last_login_at'] ? fmt_datetime($user['last_login_at']) : '—';
$hasPhoto = !empty($user['avatar_path']);

layout_start('My Profile', ['subtitle' => 'Your photo, contact details and password']);
?>
<div class="grid cols-side">
  <section class="card profile-card">
    <div class="profile-hero">
      <form method="post" enctype="multipart/form-data" class="profile-photo">
        <?= csrf_field() ?><input type="hidden" name="action" value="photo">
        <?= avatar($user['name'], 'xl', (int)$user['id']) ?>
        <input class="sr-only photo-input" type="file" id="photo-input" name="photo" accept="image/jpeg,image/png,image/webp" required data-autosubmit>
        <label class="photo-btn" for="photo-input" title="<?= $hasPhoto ? 'Change photo' : 'Add a photo' ?>"><?= icon('photo_camera') ?><span class="sr-only"><?= $hasPhoto ? 'Change profile photo' : 'Add a profile photo' ?></span></label>
        <noscript><button class="btn btn-secondary btn-sm mt-sm">Upload photo</button></noscript>
      </form>
      <h2><?= e($user['name']) ?></h2>
      <p class="muted"><?= e(ucfirst($user['role'])) ?> · <?= e(config('institution')) ?></p>
      <?php if ($tag): ?><span class="chip mono"><?= e($tag) ?></span><?php endif; ?>
      <div class="photo-actions">
        <label class="btn btn-ghost btn-sm" for="photo-input"><?= icon('add_a_photo') ?> <?= $hasPhoto ? 'Change photo' : 'Add photo' ?></label>
        <?php if ($hasPhoto): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="photo_remove">
            <button class="btn btn-ghost btn-sm" data-confirm="Remove your profile photo?"><?= icon('delete') ?> Remove</button>
          </form>
        <?php endif; ?>
      </div>
      <p class="small muted">JPG, PNG or WebP, up to <?= e(format_bytes((int)config('uploads.avatar_max_bytes'))) ?>. Square photos look best.</p>
    </div>
    <dl class="kv kv-stacked">
      <?php foreach ($details as $label => $value): ?><dt><?= e($label) ?></dt><dd><?= e($value ?? '—') ?></dd><?php endforeach; ?>
    </dl>
    <p class="small muted mt">Name, email and academic details are managed by the administration. Contact <a href="mailto:<?= e(config('helpdesk_email')) ?>"><?= e(config('helpdesk_email')) ?></a> to correct them.</p>
  </section>

  <div class="stack">
    <?php card_start('Contact details'); ?>
      <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="action" value="contact">
        <?= field('Phone', input('phone', $user['phone'] ?? '', 'tel', ['maxlength' => 20, 'autocomplete' => 'tel', 'placeholder' => '+92 300 1234567'])) ?>
        <div class="form-actions"><button class="btn btn-primary"><?= icon('save') ?> Save</button></div>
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
        <div class="form-actions"><button class="btn btn-primary"><?= icon('lock_reset') ?> Change password</button></div>
      </form>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
