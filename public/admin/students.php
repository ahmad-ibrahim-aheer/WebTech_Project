<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');
$statuses = ['enrolled' => 'Enrolled', 'suspended' => 'Suspended', 'graduated' => 'Graduated', 'withdrawn' => 'Withdrawn'];

/** Validates the shared student form; returns clean data or throws ValidationError. */
function student_form_data(?array $existing): array
{
    global $statuses;
    $d = [
        'name' => trim(post('name')),
        'email' => mb_strtolower(trim(post('email'))),
        'phone' => trim(post('phone')),
        'registration_number' => strtoupper(trim(post('registration_number'))),
        'department_id' => post_int('department_id'),
        'program_id' => post_int('program_id'),
        'semester' => post_int('semester'),
        'enrollment_status' => post('enrollment_status', 'enrolled'),
    ];
    ensure(mb_strlen($d['name']) >= 3 && mb_strlen($d['name']) <= 120, 'Enter the full name (3 to 120 characters).');
    ensure(filter_var($d['email'], FILTER_VALIDATE_EMAIL) !== false, 'Enter a valid email address.');
    ensure(preg_match('/^[A-Z0-9-]{5,40}$/', $d['registration_number']) === 1, 'Registration numbers use letters, digits and dashes (e.g. UOS-2024-CS-047).');
    ensure($d['phone'] === '' || preg_match('/^[+0-9 ()-]{7,20}$/', $d['phone']) === 1, 'Enter a valid phone number.');
    ensure((bool)db_value('SELECT 1 FROM departments WHERE id = ?', [$d['department_id']]), 'Choose a department.');
    ensure((int)db_value('SELECT department_id FROM programs WHERE id = ?', [$d['program_id']]) === $d['department_id'], 'Choose a program that belongs to the selected department.');
    ensure($d['semester'] >= 1 && $d['semester'] <= 12, 'Choose a semester.');
    ensure(array_key_exists($d['enrollment_status'], $statuses), 'Choose an enrollment status.');
    $uid = $existing['user_id'] ?? 0;
    ensure(!db_value('SELECT 1 FROM users WHERE LOWER(email) = ? AND id <> ?', [$d['email'], $uid]), 'Another account already uses this email.');
    ensure(!db_value('SELECT 1 FROM students WHERE registration_number = ? AND id <> ?', [$d['registration_number'], $existing['id'] ?? 0]), 'This registration number is already taken.');
    return $d;
}

if (is_post()) {
    $action = post('action');
    $id = post_int('id');
    try {
        if ($action === 'create') {
            $d = student_form_data(null);
            $password = (string)($_POST['password'] ?? '');
            $problem = password_problem($password, $password);
            ensure($problem === null, 'Initial password: ' . $problem);
            $sid = db_transaction(function () use ($d, $password) {
                $uid = db_insert('users', ['role_id' => db_value("SELECT id FROM roles WHERE name = 'student'"), 'name' => $d['name'], 'email' => $d['email'],
                    'phone' => $d['phone'] ?: null, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
                return db_insert('students', ['user_id' => $uid, 'registration_number' => $d['registration_number'], 'department_id' => $d['department_id'],
                    'program_id' => $d['program_id'], 'semester' => $d['semester'], 'academic_session_id' => current_session_id(), 'enrollment_status' => $d['enrollment_status']]);
            });
            audit('student.create', 'student', $sid, ['registration_number' => $d['registration_number']]);
            flash('success', $d['name'] . ' was added. Share the initial password with them securely and ask them to change it.');
            redirect('admin/students.php?id=' . $sid);
        }

        $student = db_one('SELECT s.*, u.name, u.email, u.status FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$id]);
        ensure($student !== null, 'Student not found.');
        if ($action === 'update') {
            $d = student_form_data($student);
            db_transaction(function () use ($d, $student) {
                db_update('users', ['name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'] ?: null, 'updated_at' => now()], 'id = ?', [$student['user_id']]);
                db_update('students', ['registration_number' => $d['registration_number'], 'department_id' => $d['department_id'], 'program_id' => $d['program_id'],
                    'semester' => $d['semester'], 'enrollment_status' => $d['enrollment_status']], 'id = ?', [$student['id']]);
            });
            $changed = array_keys(array_diff_assoc(array_map('strval', $d), array_map('strval', array_intersect_key($student, $d))));
            audit('student.update', 'student', (int)$student['id'], ['fields' => $changed]);
            flash('success', 'Student record updated.');
        } elseif ($action === 'toggle') {
            $status = $student['status'] === 'active' ? 'inactive' : 'active';
            db_update('users', ['status' => $status, 'updated_at' => now()], 'id = ?', [$student['user_id']]);
            audit('student.' . ($status === 'active' ? 'activate' : 'deactivate'), 'student', (int)$student['id']);
            flash('success', $status === 'active' ? 'Account re-activated.' : 'Account deactivated — the student can no longer sign in.');
        } elseif ($action === 'reset_password') {
            $password = (string)($_POST['password'] ?? '');
            $problem = password_problem($password, $password);
            ensure($problem === null, (string)$problem);
            db_update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'updated_at' => now()], 'id = ?', [$student['user_id']]);
            audit('student.password_reset', 'student', (int)$student['id']);
            flash('success', 'Password changed. Share it with the student securely.');
        }
        redirect('admin/students.php?id=' . $student['id']);
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect_back('admin/students.php');
    }
}

$depts = department_options();
$programs = program_options();

/* ---------------------------------------------------------- Form view */
$id = get_int('id');
if ($id || get('new')) {
    $s = $id ? db_one('SELECT s.*, u.name, u.email, u.phone, u.status, u.last_login_at, u.created_at, p.name AS program_name, d.name AS department_name
                       FROM students s JOIN users u ON u.id = s.user_id LEFT JOIN programs p ON p.id = s.program_id LEFT JOIN departments d ON d.id = s.department_id
                       WHERE s.id = ?', [$id]) : null;
    if ($id && !$s) {
        http_response_code(404);
        render_error_page(404, 'Student not found', 'This student does not exist.');
    }
    $s ??= ['name' => '', 'email' => '', 'phone' => '', 'registration_number' => '', 'department_id' => null, 'program_id' => null, 'semester' => 1, 'enrollment_status' => 'enrolled'];
    layout_start($id ? $s['name'] : 'Add Student', ['subtitle' => $id ? $s['registration_number'] . ' · ' . $s['program_name'] : 'Create a student account',
        'actions' => '<a class="btn btn-ghost" href="' . e(url('admin/students.php')) . '">' . icon('arrow_back') . ' All students</a>']);
    ?>
    <div class="grid cols-main">
      <div class="stack">
        <?php card_start($id ? 'Student details' : 'New student'); ?>
          <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="action" value="<?= $id ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $id ?>">
            <div class="form-grid">
              <?= field('Full name', input('name', $s['name'], 'text', ['required' => true, 'maxlength' => 120])) ?>
              <?= field('University email', input('email', $s['email'], 'email', ['required' => true, 'maxlength' => 190])) ?>
              <?= field('Registration number', input('registration_number', $s['registration_number'], 'text', ['required' => true, 'maxlength' => 40, 'placeholder' => 'UOS-2025-CS-001'])) ?>
              <?= field('Phone', input('phone', $s['phone'] ?? '', 'tel', ['maxlength' => 20])) ?>
              <?= field('Department', select('department_id', $depts, $s['department_id'], ['class' => 'input select', 'required' => true], 'Choose')) ?>
              <?= field('Program', select('program_id', $programs, $s['program_id'], ['class' => 'input select', 'required' => true], 'Choose')) ?>
              <?= field('Semester', select('semester', semester_options(), $s['semester'], ['class' => 'input select'])) ?>
              <?= field('Enrollment status', select('enrollment_status', $statuses, $s['enrollment_status'], ['class' => 'input select'])) ?>
              <?php if (!$id): ?>
                <?= field('Initial password', input('password', '', 'text', ['required' => true, 'minlength' => 8, 'autocomplete' => 'off']), 'At least 8 characters with a letter and a number. The student should change it after signing in.', 'full') ?>
              <?php endif; ?>
            </div>
            <div class="form-actions"><button class="btn btn-primary"><?= icon('save') ?> <?= $id ? 'Save changes' : 'Create student' ?></button></div>
          </form>
        <?php card_end(); ?>

        <?php if ($id):
            $courses = student_courses($id);
            $att = attendance_summary($id);
            $res = course_results($id, false);
        ?>
          <?php card_start('Courses this session'); ?>
            <?php if (!$courses): ?><p class="muted">Not enrolled in any course. Enroll students from a course page.</p><?php else: ?>
            <div class="table-wrap"><table class="table">
              <thead><tr><th>Course</th><th>Teacher</th><th>Attendance</th><th>Marks (incl. drafts)</th></tr></thead>
              <tbody>
              <?php foreach ($courses as $c): $a = $att[(int)$c['id']] ?? null; $r = $res[(int)$c['id']] ?? null; ?>
                <tr><td><a href="<?= e(url('admin/course.php?id=' . $c['id'])) ?>"><?= e($c['course_code']) ?></a> <span class="small muted"><?= e($c['title']) ?></span></td>
                  <td><?= e($c['teacher_name'] ?? '—') ?></td>
                  <td><?= $a ? badge(num($a['percent']) . '%', attendance_tone($a['percent'])) : '—' ?></td>
                  <td><?= $r ? badge(num($r['percent']) . '% · ' . $r['grade'], marks_tone($r['percent'])) : '—' ?></td></tr>
              <?php endforeach; ?>
              </tbody>
            </table></div>
            <?php endif; ?>
          <?php card_end(); ?>
        <?php endif; ?>
      </div>

      <?php if ($id): $risk = risk_latest([$id])[$id] ?? null; ?>
        <div class="stack">
          <?php card_start('Account'); ?>
            <dl class="kv">
              <dt>Status</dt><dd><?= status_badge($s['status']) ?> <?= status_badge($s['enrollment_status']) ?></dd>
              <dt>Department</dt><dd><?= e($s['department_name']) ?></dd>
              <dt>Last sign-in</dt><dd><?= e($s['last_login_at'] ? fmt_datetime($s['last_login_at']) : 'Never') ?></dd>
              <dt>Created</dt><dd><?= e(fmt_date($s['created_at'])) ?></dd>
              <dt>Support</dt><dd><?= risk_badge($risk) ?> <a class="small" href="<?= e(url('support.php?level=all&student=' . $id)) ?>#detail">Details</a></dd>
            </dl>
            <form method="post" class="mt" data-confirm="<?= $s['status'] === 'active' ? 'Deactivate this account? The student will not be able to sign in.' : 'Re-activate this account?' ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $id ?>">
              <button class="btn <?= $s['status'] === 'active' ? 'btn-danger' : 'btn-success' ?> btn-block"><?= icon($s['status'] === 'active' ? 'block' : 'check_circle') ?> <?= $s['status'] === 'active' ? 'Deactivate account' : 'Activate account' ?></button>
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

/* ---------------------------------------------------------- List view */
$where = ['1 = 1'];
$params = [];
if (($q = trim(get('q'))) !== '') {
    $where[] = '(LOWER(u.name) LIKE ? OR LOWER(u.email) LIKE ? OR LOWER(s.registration_number) LIKE ?)';
    $like = '%' . mb_strtolower($q) . '%';
    array_push($params, $like, $like, $like);
}
foreach (['department_id' => 's.department_id', 'program_id' => 's.program_id', 'semester' => 's.semester'] as $key => $col) {
    if (get_int($key)) {
        $where[] = "$col = ?";
        $params[] = get_int($key);
    }
}
if (array_key_exists(get('status'), $statuses)) {
    $where[] = 's.enrollment_status = ?';
    $params[] = get('status');
}
$sqlWhere = implode(' AND ', $where);
$total = (int)db_value("SELECT COUNT(*) FROM students s JOIN users u ON u.id = s.user_id WHERE $sqlWhere", $params);
$page = paginate($total, 15);
$rows = db_all("SELECT s.*, u.name, u.email, u.status, p.code AS program_code, d.code AS department_code
                FROM students s JOIN users u ON u.id = s.user_id LEFT JOIN programs p ON p.id = s.program_id LEFT JOIN departments d ON d.id = s.department_id
                WHERE $sqlWhere ORDER BY u.name LIMIT {$page['limit']} OFFSET {$page['offset']}", $params);
$risks = risk_latest(array_map('intval', array_column($rows, 'id')));

layout_start('Students', ['subtitle' => $total . ' student records',
    'actions' => '<a class="btn btn-primary" href="' . e(url('admin/students.php?new=1')) . '">' . icon('person_add') . ' Add student</a>']);
?>
<form method="get" class="filters card">
  <?= field('Search', input('q', $q, 'search', ['placeholder' => 'Name, email or registration number']), '', 'grow') ?>
  <?= field('Department', select('department_id', $depts, get_int('department_id') ?: null, ['class' => 'input select'], 'All')) ?>
  <?= field('Program', select('program_id', $programs, get_int('program_id') ?: null, ['class' => 'input select'], 'All')) ?>
  <?= field('Semester', select('semester', semester_options(), get_int('semester') ?: null, ['class' => 'input select'], 'All')) ?>
  <?= field('Status', select('status', $statuses, get('status') ?: null, ['class' => 'input select'], 'All')) ?>
  <button class="btn btn-secondary"><?= icon('filter_list') ?> Apply</button>
</form>

<?php if (!$rows): ?>
  <div class="card"><?= empty_state('person_search', 'No students found', 'Try a different search or filter.') ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Student</th><th>Registration no.</th><th>Program</th><th class="num">Semester</th><th>Status</th><th>Support</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><div class="cell-user"><?= avatar($r['name'], 'sm', (int)$r['user_id']) ?><span><?= e($r['name']) ?><small><?= e($r['email']) ?></small></span></div></td>
          <td class="mono"><?= e($r['registration_number']) ?></td>
          <td><?= e($r['program_code']) ?> <span class="small muted"><?= e($r['department_code']) ?></span></td>
          <td class="num"><?= (int)$r['semester'] ?></td>
          <td><?= status_badge($r['enrollment_status']) ?><?= $r['status'] === 'inactive' ? ' ' . badge('Account off', 'danger') : '' ?></td>
          <td><?= risk_badge($risks[(int)$r['id']] ?? null) ?></td>
          <td class="text-right"><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/students.php?id=' . $r['id'])) ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($page) ?>
<?php endif; ?>
<?php layout_end();
