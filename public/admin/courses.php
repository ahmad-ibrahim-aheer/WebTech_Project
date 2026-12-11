<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');

if (is_post()) {
    try {
        $id = post_int('id');
        $d = [
            'course_code' => strtoupper(trim(post('course_code'))),
            'title' => trim(post('title')),
            'credit_hours' => post_int('credit_hours'),
            'department_id' => post_int('department_id'),
            'semester' => post_int('semester'),
            'capacity' => post_int('capacity'),
            'description' => trim(post('description')) ?: null,
            'status' => post('status') === 'archived' ? 'archived' : 'active',
        ];
        ensure(preg_match('/^[A-Z]{2,6}-\d{3,5}$/', $d['course_code']) === 1, 'Course codes look like CS-3501.');
        ensure(mb_strlen($d['title']) >= 3 && mb_strlen($d['title']) <= 160, 'Enter a title (3 to 160 characters).');
        ensure($d['credit_hours'] >= 1 && $d['credit_hours'] <= 6, 'Credit hours must be between 1 and 6.');
        ensure((bool)db_value('SELECT 1 FROM departments WHERE id = ?', [$d['department_id']]), 'Choose a department.');
        ensure($d['semester'] >= 1 && $d['semester'] <= 12, 'Choose a semester.');
        ensure($d['capacity'] >= 1 && $d['capacity'] <= 500, 'Capacity must be between 1 and 500.');
        ensure(!db_value('SELECT 1 FROM courses WHERE course_code = ? AND id <> ?', [$d['course_code'], $id]), 'Another course already uses this code.');
        if ($id) {
            $enrolled = (int)db_value("SELECT COUNT(*) FROM enrollments WHERE course_id = ? AND academic_session_id = ? AND enrollment_status = 'active'", [$id, current_session_id()]);
            ensure($d['capacity'] >= $enrolled, 'Capacity cannot be lower than the ' . $enrolled . ' students already enrolled.');
            db_update('courses', $d, 'id = ?', [$id]);
            audit('course.update', 'course', $id, ['code' => $d['course_code']]);
            flash('success', 'Course updated.');
        } else {
            $id = db_insert('courses', $d);
            audit('course.create', 'course', $id, ['code' => $d['course_code']]);
            flash('success', 'Course created. Assign a teacher and enroll students below.');
        }
        redirect('admin/course.php?id=' . $id);
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect_back('admin/courses.php');
    }
}

$depts = department_options();
$edit = get_int('edit') ? db_one('SELECT * FROM courses WHERE id = ?', [get_int('edit')]) : null;
$where = ['1 = 1'];
$params = [current_session_id(), current_session_id()];
if (($q = trim(get('q'))) !== '') {
    $where[] = '(LOWER(c.course_code) LIKE ? OR LOWER(c.title) LIKE ?)';
    $params[] = '%' . mb_strtolower($q) . '%';
    $params[] = '%' . mb_strtolower($q) . '%';
}
if (get_int('department_id')) {
    $where[] = 'c.department_id = ?';
    $params[] = get_int('department_id');
}
$status = get('status') === 'archived' ? 'archived' : 'active';
$where[] = 'c.status = ?';
$params[] = $status;
$rows = db_all('SELECT c.*, d.code AS department_code, u.name AS teacher_name,
                       (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id AND e.academic_session_id = ? AND e.enrollment_status = \'active\') AS enrolled
                FROM courses c LEFT JOIN departments d ON d.id = c.department_id
                LEFT JOIN course_teachers ct ON ct.course_id = c.id AND ct.academic_session_id = ?
                LEFT JOIN teachers t ON t.id = ct.teacher_id LEFT JOIN users u ON u.id = t.user_id
                WHERE ' . implode(' AND ', $where) . ' ORDER BY c.course_code', $params);
$c = $edit ?? ['id' => 0, 'course_code' => '', 'title' => '', 'credit_hours' => 3, 'department_id' => null, 'semester' => 1, 'capacity' => 60, 'description' => '', 'status' => 'active'];

layout_start('Courses', ['subtitle' => count($rows) . ' ' . $status . ' courses']);
?>
<div class="grid cols-main">
  <div>
    <form method="get" class="filters">
      <?= field('Search', input('q', $q, 'search', ['placeholder' => 'Code or title']), '', 'grow') ?>
      <?= field('Department', select('department_id', $depts, get_int('department_id') ?: null, ['class' => 'input select'], 'All')) ?>
      <?= field('Status', select('status', ['active' => 'Active', 'archived' => 'Archived'], $status, ['class' => 'input select'])) ?>
      <button class="btn btn-secondary"><?= icon('filter_list') ?> Apply</button>
    </form>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Course</th><th>Teacher</th><th>Enrolled</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="cell-course">
              <span class="cell-course-code"><a class="strong" href="<?= e(url('admin/course.php?id=' . $r['id'])) ?>"><?= e($r['course_code']) ?></a> <span class="chip chip-sm"><?= e($r['department_code']) ?></span></span>
              <span class="cell-course-title"><?= e($r['title']) ?></span>
              <span class="small muted"><?= (int)$r['credit_hours'] ?> credit hours · semester <?= (int)$r['semester'] ?></span>
            </td>
            <td><?= $r['teacher_name'] ? e($r['teacher_name']) : badge('Unassigned', 'warning') ?></td>
            <td class="cell-progress"><div class="row"><span class="strong"><?= (int)$r['enrolled'] ?>/<?= (int)$r['capacity'] ?></span><div class="grow"><?= progress_bar(pct($r['enrolled'], $r['capacity']), $r['enrolled'] >= $r['capacity'] ? 'danger' : 'primary') ?></div></div></td>
            <td class="text-right nowrap"><a class="btn btn-ghost btn-sm btn-square" href="<?= e(query_with(['edit' => $r['id']])) ?>#course-form" aria-label="Edit <?= e($r['course_code']) ?>" title="Edit"><?= icon('edit') ?></a> <a class="btn btn-secondary btn-sm" href="<?= e(url('admin/course.php?id=' . $r['id'])) ?>">Manage</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="4" class="muted">No courses found.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div id="course-form" data-dialog="<?= $edit ? 'Edit course' : 'New course' ?>" data-dialog-icon="<?= $edit ? 'edit' : 'add' ?>"<?= $edit ? ' data-dialog-open' : '' ?>>
    <?php card_start($edit ? 'Edit ' . $edit['course_code'] : 'New course', $edit ? '<a class="btn btn-ghost btn-sm" href="' . e(url('admin/courses.php')) . '">Cancel</a>' : ''); ?>
      <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <div class="form-grid">
          <?= field('Course code', input('course_code', $c['course_code'], 'text', ['required' => true, 'maxlength' => 20, 'placeholder' => 'CS-3601'])) ?>
          <?= field('Credit hours', input('credit_hours', $c['credit_hours'], 'number', ['required' => true, 'min' => 1, 'max' => 6])) ?>
          <?= field('Title', input('title', $c['title'], 'text', ['required' => true, 'maxlength' => 160]), '', 'full') ?>
          <?= field('Department', select('department_id', $depts, $c['department_id'], ['class' => 'input select', 'required' => true], 'Choose')) ?>
          <?= field('Semester', select('semester', semester_options(), $c['semester'], ['class' => 'input select'])) ?>
          <?= field('Capacity', input('capacity', $c['capacity'], 'number', ['required' => true, 'min' => 1, 'max' => 500])) ?>
          <?= field('Status', select('status', ['active' => 'Active', 'archived' => 'Archived'], $c['status'], ['class' => 'input select'])) ?>
          <?= field('Description', textarea('description', $c['description'] ?? '', ['rows' => 3, 'maxlength' => 2000]), '', 'full') ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary"><?= icon('save') ?> <?= $edit ? 'Save course' : 'Create course' ?></button></div>
      </form>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
