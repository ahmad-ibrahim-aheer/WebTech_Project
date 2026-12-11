<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');

if (is_post()) {
    try {
        switch (post('action')) {
            case 'department':
                $name = trim(post('name'));
                $code = strtoupper(trim(post('code')));
                ensure(mb_strlen($name) >= 3 && mb_strlen($name) <= 120, 'Enter the department name.');
                ensure(preg_match('/^[A-Z]{2,10}$/', $code) === 1, 'Department codes are 2–10 capital letters.');
                ensure(!db_value('SELECT 1 FROM departments WHERE code = ?', [$code]), 'That code is already used.');
                $id = db_insert('departments', ['name' => $name, 'code' => $code]);
                audit('department.create', 'department', $id, ['code' => $code]);
                flash('success', 'Department added.');
                break;
            case 'program':
                $name = trim(post('name'));
                $code = strtoupper(trim(post('code')));
                $dept = post_int('department_id');
                ensure(mb_strlen($name) >= 3 && mb_strlen($name) <= 120, 'Enter the program name.');
                ensure(preg_match('/^[A-Z]{2,20}$/', $code) === 1, 'Program codes are 2–20 capital letters.');
                ensure((bool)db_value('SELECT 1 FROM departments WHERE id = ?', [$dept]), 'Choose a department.');
                ensure(!db_value('SELECT 1 FROM programs WHERE code = ?', [$code]), 'That code is already used.');
                $id = db_insert('programs', ['department_id' => $dept, 'name' => $name, 'code' => $code]);
                audit('program.create', 'program', $id, ['code' => $code]);
                flash('success', 'Program added.');
                break;
            case 'session':
                $name = trim(post('name'));
                ensure(mb_strlen($name) >= 3 && mb_strlen($name) <= 60, 'Enter a session name such as "Spring 2027".');
                ensure(valid_date(post('start_date')) && valid_date(post('end_date')) && post('start_date') < post('end_date'), 'Enter a start date before the end date.');
                ensure(!db_value('SELECT 1 FROM academic_sessions WHERE name = ?', [$name]), 'A session with this name exists.');
                $id = db_insert('academic_sessions', ['name' => $name, 'start_date' => post('start_date'), 'end_date' => post('end_date'), 'is_current' => 0]);
                audit('session.create', 'academic_session', $id, ['name' => $name]);
                flash('success', 'Session added. Make it current when the new term begins.');
                break;
            case 'set_current':
                $id = post_int('session_id');
                ensure((bool)db_value('SELECT 1 FROM academic_sessions WHERE id = ?', [$id]), 'Session not found.');
                db_transaction(function () use ($id) {
                    db_query('UPDATE academic_sessions SET is_current = 0');
                    db_update('academic_sessions', ['is_current' => 1], 'id = ?', [$id]);
                });
                audit('session.set_current', 'academic_session', $id);
                flash('success', 'Current session changed. Courses, timetables and enrollments now refer to this session.');
                break;
        }
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/departments.php');
}

$departments = db_all('SELECT d.*, (SELECT COUNT(*) FROM students s WHERE s.department_id = d.id) AS students,
                              (SELECT COUNT(*) FROM teachers t WHERE t.department_id = d.id) AS teachers,
                              (SELECT COUNT(*) FROM courses c WHERE c.department_id = d.id AND c.status = \'active\') AS courses
                       FROM departments d ORDER BY d.name');
$programs = db_all('SELECT p.*, d.code AS department_code, (SELECT COUNT(*) FROM students s WHERE s.program_id = p.id) AS students FROM programs p JOIN departments d ON d.id = p.department_id ORDER BY p.name');
$sessions = db_all('SELECT * FROM academic_sessions ORDER BY start_date DESC');

layout_start('Departments & Sessions', ['subtitle' => 'Academic structure of the university']);
?>
<div class="grid cols-main">
  <div class="stack">
    <?php card_start('Departments'); ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Department</th><th>Code</th><th class="num">Students</th><th class="num">Teachers</th><th class="num">Courses</th></tr></thead>
        <tbody><?php foreach ($departments as $d): ?>
          <tr><td><?= e($d['name']) ?></td><td class="mono"><?= e($d['code']) ?></td><td class="num"><?= (int)$d['students'] ?></td><td class="num"><?= (int)$d['teachers'] ?></td><td class="num"><?= (int)$d['courses'] ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php card_end(); ?>
    <?php card_start('Programs'); ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Program</th><th>Code</th><th>Department</th><th class="num">Students</th></tr></thead>
        <tbody><?php foreach ($programs as $p): ?>
          <tr><td><?= e($p['name']) ?></td><td class="mono"><?= e($p['code']) ?></td><td><?= e($p['department_code']) ?></td><td class="num"><?= (int)$p['students'] ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php card_end(); ?>
    <?php card_start('Academic sessions'); ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Session</th><th>Starts</th><th>Ends</th><th>Status</th><th></th></tr></thead>
        <tbody><?php foreach ($sessions as $s): ?>
          <tr><td class="strong"><?= e($s['name']) ?></td><td><?= e(fmt_date($s['start_date'])) ?></td><td><?= e(fmt_date($s['end_date'])) ?></td>
            <td><?= (int)$s['is_current'] ? badge('Current', 'success') : badge(strtotime($s['end_date']) < time() ? 'Past' : 'Upcoming', 'neutral') ?></td>
            <td class="text-right"><?php if (!(int)$s['is_current']): ?>
              <form method="post" data-confirm="Make <?= e($s['name']) ?> the current session? All pages will switch to it."><?= csrf_field() ?><input type="hidden" name="action" value="set_current"><input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>"><button class="btn btn-ghost btn-sm">Make current</button></form>
            <?php endif; ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php card_end(); ?>
  </div>

  <div class="stack">
    <?php card_start('Add department', '', '', 'data-dialog="Add department" data-dialog-icon="account_tree"'); ?>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="department">
        <?= field('Name', input('name', '', 'text', ['required' => true, 'placeholder' => 'Department of Physics'])) ?>
        <?= field('Code', input('code', '', 'text', ['required' => true, 'maxlength' => 10, 'placeholder' => 'PHY'])) ?>
        <div class="form-actions"><button class="btn btn-primary">Add department</button></div>
      </form>
    <?php card_end(); ?>
    <?php card_start('Add program', '', '', 'data-dialog="Add program" data-dialog-icon="school" data-dialog-secondary'); ?>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="program">
        <?= field('Name', input('name', '', 'text', ['required' => true, 'placeholder' => 'BS Physics'])) ?>
        <div class="form-grid">
          <?= field('Code', input('code', '', 'text', ['required' => true, 'maxlength' => 20, 'placeholder' => 'BSPHY'])) ?>
          <?= field('Department', select('department_id', department_options(), null, ['class' => 'input select', 'required' => true], 'Choose')) ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary">Add program</button></div>
      </form>
    <?php card_end(); ?>
    <?php card_start('Add session', '', '', 'data-dialog="Add session" data-dialog-icon="event_note" data-dialog-secondary'); ?>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="session">
        <?= field('Name', input('name', '', 'text', ['required' => true, 'placeholder' => 'Spring 2027'])) ?>
        <div class="form-grid">
          <?= field('Starts', input('start_date', '', 'date', ['required' => true])) ?>
          <?= field('Ends', input('end_date', '', 'date', ['required' => true])) ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary">Add session</button></div>
      </form>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
