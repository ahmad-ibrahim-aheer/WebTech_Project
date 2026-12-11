<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');
$designations = ['Professor', 'Associate Professor', 'Assistant Professor', 'Lecturer', 'Visiting Lecturer', 'Lab Engineer'];

function teacher_form_data(?array $existing): array
{
    global $designations;
    $d = [
        'name' => trim(post('name')),
        'email' => mb_strtolower(trim(post('email'))),
        'phone' => trim(post('phone')),
        'employee_number' => strtoupper(trim(post('employee_number'))),
        'department_id' => post_int('department_id'),
        'designation' => post('designation'),
        'specialization' => trim(post('specialization')),
    ];
    ensure(mb_strlen($d['name']) >= 3 && mb_strlen($d['name']) <= 120, 'Enter the full name (3 to 120 characters).');
    ensure(filter_var($d['email'], FILTER_VALIDATE_EMAIL) !== false, 'Enter a valid email address.');
    ensure(preg_match('/^[A-Z0-9-]{3,40}$/', $d['employee_number']) === 1, 'Employee numbers use letters, digits and dashes (e.g. UOS-FAC-120).');
    ensure($d['phone'] === '' || preg_match('/^[+0-9 ()-]{7,20}$/', $d['phone']) === 1, 'Enter a valid phone number.');
    ensure((bool)db_value('SELECT 1 FROM departments WHERE id = ?', [$d['department_id']]), 'Choose a department.');
    ensure(in_array($d['designation'], $designations, true), 'Choose a designation.');
    ensure(mb_strlen($d['specialization']) <= 120, 'Specialization is too long.');
    ensure(!db_value('SELECT 1 FROM users WHERE LOWER(email) = ? AND id <> ?', [$d['email'], $existing['user_id'] ?? 0]), 'Another account already uses this email.');
    ensure(!db_value('SELECT 1 FROM teachers WHERE employee_number = ? AND id <> ?', [$d['employee_number'], $existing['id'] ?? 0]), 'This employee number is already taken.');
    return $d;
}

if (is_post()) {
    $action = post('action');
    try {
        if ($action === 'create') {
            $d = teacher_form_data(null);
            $password = (string)($_POST['password'] ?? '');
            $problem = password_problem($password, $password);
            ensure($problem === null, 'Initial password: ' . $problem);
            $tid = db_transaction(function () use ($d, $password) {
                $uid = db_insert('users', ['role_id' => db_value("SELECT id FROM roles WHERE name = 'teacher'"), 'name' => $d['name'], 'email' => $d['email'],
                    'phone' => $d['phone'] ?: null, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
                return db_insert('teachers', ['user_id' => $uid, 'employee_number' => $d['employee_number'], 'department_id' => $d['department_id'],
                    'designation' => $d['designation'], 'specialization' => $d['specialization'] ?: null]);
            });
            audit('teacher.create', 'teacher', $tid, ['employee_number' => $d['employee_number']]);
            flash('success', $d['name'] . ' was added.');
            redirect('admin/teachers.php?id=' . $tid);
        }
        $t = db_one('SELECT t.*, u.status FROM teachers t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [post_int('id')]);
        ensure($t !== null, 'Teacher not found.');
        if ($action === 'update') {
            $d = teacher_form_data($t);
            db_transaction(function () use ($d, $t) {
                db_update('users', ['name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'] ?: null, 'updated_at' => now()], 'id = ?', [$t['user_id']]);
                db_update('teachers', ['employee_number' => $d['employee_number'], 'department_id' => $d['department_id'], 'designation' => $d['designation'],
                    'specialization' => $d['specialization'] ?: null], 'id = ?', [$t['id']]);
            });
            audit('teacher.update', 'teacher', (int)$t['id']);
            flash('success', 'Teacher record updated.');
        } elseif ($action === 'toggle') {
            $status = $t['status'] === 'active' ? 'inactive' : 'active';
            db_update('users', ['status' => $status, 'updated_at' => now()], 'id = ?', [$t['user_id']]);
            audit('teacher.' . ($status === 'active' ? 'activate' : 'deactivate'), 'teacher', (int)$t['id']);
            flash('success', $status === 'active' ? 'Account re-activated.' : 'Account deactivated.');
        } elseif ($action === 'reset_password') {
            $password = (string)($_POST['password'] ?? '');
            $problem = password_problem($password, $password);
            ensure($problem === null, (string)$problem);
            db_update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'updated_at' => now()], 'id = ?', [$t['user_id']]);
            audit('teacher.password_reset', 'teacher', (int)$t['id']);
            flash('success', 'Password changed.');
        }
        redirect('admin/teachers.php?id=' . $t['id']);
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect_back('admin/teachers.php');
    }
}

$depts = department_options();
$designationOptions = array_combine($designations, $designations);
$id = get_int('id');
if ($id || get('new')) {
    $t = $id ? db_one('SELECT t.*, u.name, u.email, u.phone, u.status, u.last_login_at, d.name AS department_name FROM teachers t JOIN users u ON u.id = t.user_id
                       LEFT JOIN departments d ON d.id = t.department_id WHERE t.id = ?', [$id]) : null;
    if ($id && !$t) {
        http_response_code(404);
        render_error_page(404, 'Teacher not found', 'This teacher does not exist.');
    }
    $t ??= ['name' => '', 'email' => '', 'phone' => '', 'employee_number' => '', 'department_id' => null, 'designation' => 'Lecturer', 'specialization' => ''];
    layout_start($id ? $t['name'] : 'Add Teacher', ['subtitle' => $id ? $t['designation'] . ' · ' . $t['department_name'] : 'Create a faculty account',
        'actions' => '<a class="btn btn-ghost" href="' . e(url('admin/teachers.php')) . '">' . icon('arrow_back') . ' All teachers</a>']);
    ?>
    <div class="grid cols-main">
      <div class="stack">
        <?php card_start($id ? 'Teacher details' : 'New teacher'); ?>
          <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="action" value="<?= $id ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $id ?>">
            <div class="form-grid">
              <?= field('Full name', input('name', $t['name'], 'text', ['required' => true, 'maxlength' => 120])) ?>
              <?= field('University email', input('email', $t['email'], 'email', ['required' => true])) ?>
              <?= field('Employee number', input('employee_number', $t['employee_number'], 'text', ['required' => true, 'maxlength' => 40, 'placeholder' => 'UOS-FAC-120'])) ?>
              <?= field('Phone', input('phone', $t['phone'] ?? '', 'tel', ['maxlength' => 20])) ?>
              <?= field('Department', select('department_id', $depts, $t['department_id'], ['class' => 'input select', 'required' => true], 'Choose')) ?>
              <?= field('Designation', select('designation', $designationOptions, $t['designation'], ['class' => 'input select'])) ?>
              <?= field('Specialization', input('specialization', $t['specialization'] ?? '', 'text', ['maxlength' => 120]), '', 'full') ?>
              <?php if (!$id): ?>
                <?= field('Initial password', input('password', '', 'text', ['required' => true, 'minlength' => 8, 'autocomplete' => 'off']), 'At least 8 characters with a letter and a number.', 'full') ?>
              <?php endif; ?>
            </div>
            <div class="form-actions"><button class="btn btn-primary"><?= icon('save') ?> <?= $id ? 'Save changes' : 'Create teacher' ?></button></div>
          </form>
        <?php card_end(); ?>
        <?php if ($id): ?>
          <?php card_start('Courses this session'); ?>
            <?php $courses = teacher_courses($id); if (!$courses): ?><p class="muted">No courses assigned. Assign teachers from a course page.</p><?php endif; ?>
            <ul class="list">
              <?php foreach ($courses as $c): ?>
                <li><div class="list-body"><a class="list-title" href="<?= e(url('admin/course.php?id=' . $c['id'])) ?>"><?= e($c['course_code'] . ' · ' . $c['title']) ?></a><span class="list-meta"><?= (int)$c['student_count'] ?> students</span></div></li>
              <?php endforeach; ?>
            </ul>
          <?php card_end(); ?>
        <?php endif; ?>
      </div>
      <?php if ($id): ?>
        <div class="stack">
          <?php card_start('Account'); ?>
            <dl class="kv"><dt>Status</dt><dd><?= status_badge($t['status']) ?></dd><dt>Last sign-in</dt><dd><?= e($t['last_login_at'] ? fmt_datetime($t['last_login_at']) : 'Never') ?></dd></dl>
            <form method="post" class="mt" data-confirm="<?= $t['status'] === 'active' ? 'Deactivate this account?' : 'Re-activate this account?' ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $id ?>">
              <button class="btn <?= $t['status'] === 'active' ? 'btn-danger' : 'btn-success' ?> btn-block"><?= $t['status'] === 'active' ? 'Deactivate account' : 'Activate account' ?></button>
            </form>
          <?php card_end(); ?>
          <?php card_start('Set a new password'); ?>
            <form method="post" class="form">
              <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= $id ?>">
              <?= field('New password', input('password', '', 'text', ['required' => true, 'minlength' => 8, 'autocomplete' => 'off'])) ?>
              <div class="form-actions"><button class="btn btn-ghost">Set password</button></div>
            </form>
          <?php card_end(); ?>
        </div>
      <?php endif; ?>
    </div>
    <?php
    layout_end();
    exit;
}

$where = '1 = 1';
$params = [];
if (($q = trim(get('q'))) !== '') {
    $where .= ' AND (LOWER(u.name) LIKE ? OR LOWER(u.email) LIKE ? OR LOWER(t.employee_number) LIKE ?)';
    $like = '%' . mb_strtolower($q) . '%';
    $params = [$like, $like, $like];
}
if (get_int('department_id')) {
    $where .= ' AND t.department_id = ?';
    $params[] = get_int('department_id');
}
$rows = db_all("SELECT t.*, u.name, u.email, u.status, d.code AS department_code,
                       (SELECT COUNT(*) FROM course_teachers ct WHERE ct.teacher_id = t.id AND ct.academic_session_id = ?) AS course_count
                FROM teachers t JOIN users u ON u.id = t.user_id LEFT JOIN departments d ON d.id = t.department_id WHERE $where ORDER BY u.name",
    array_merge([current_session_id()], $params));

layout_start('Teachers', ['subtitle' => count($rows) . ' faculty members',
    'actions' => '<a class="btn btn-primary" href="' . e(url('admin/teachers.php?new=1')) . '">' . icon('person_add') . ' Add teacher</a>']);
?>
<form method="get" class="filters card">
  <?= field('Search', input('q', $q, 'search', ['placeholder' => 'Name, email or employee number']), '', 'grow') ?>
  <?= field('Department', select('department_id', $depts, get_int('department_id') ?: null, ['class' => 'input select'], 'All')) ?>
  <button class="btn btn-secondary"><?= icon('filter_list') ?> Apply</button>
</form>
<div class="table-wrap">
  <table class="table">
    <thead><tr><th>Teacher</th><th>Employee no.</th><th>Designation</th><th>Department</th><th class="num">Courses</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><div class="cell-user"><?= avatar($r['name'], 'sm', (int)$r['user_id']) ?><span><?= e($r['name']) ?><small><?= e($r['email']) ?></small></span></div></td>
        <td class="mono"><?= e($r['employee_number']) ?></td>
        <td><?= e($r['designation']) ?><br><span class="small muted"><?= e($r['specialization'] ?? '') ?></span></td>
        <td><?= e($r['department_code']) ?></td>
        <td class="num"><?= (int)$r['course_count'] ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td class="text-right"><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/teachers.php?id=' . $r['id'])) ?>">Open</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php layout_end();
