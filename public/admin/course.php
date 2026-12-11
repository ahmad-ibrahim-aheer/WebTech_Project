<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');
$session = current_session_id();

$course = db_one('SELECT c.*, d.name AS department_name FROM courses c LEFT JOIN departments d ON d.id = c.department_id WHERE c.id = ?', [get_int('id') ?: post_int('id')]);
if (!$course) {
    http_response_code(404);
    render_error_page(404, 'Course not found', 'This course does not exist.');
}
$cid = (int)$course['id'];

if (is_post()) {
    try {
        switch (post('action')) {
            case 'assign_teacher':
                $tid = post_int('teacher_id');
                ensure((bool)db_value("SELECT 1 FROM teachers t JOIN users u ON u.id = t.user_id WHERE t.id = ? AND u.status = 'active'", [$tid]), 'Choose an active teacher.');
                $clashes = [];
                foreach (db_all('SELECT * FROM timetables WHERE course_id = ? AND academic_session_id = ?', [$cid, $session]) as $slot) {
                    foreach (timetable_conflicts($cid, $tid, (int)$slot['day_of_week'], $slot['start_time'], $slot['end_time'], '__none__', (int)$slot['id']) as $msg) {
                        if (str_starts_with($msg, 'The teacher')) $clashes[] = $msg;
                    }
                }
                ensure(!$clashes, 'This teacher has a timetable clash: ' . implode(' ', $clashes));
                db_transaction(function () use ($cid, $tid, $session) {
                    db_query('DELETE FROM course_teachers WHERE course_id = ? AND academic_session_id = ?', [$cid, $session]);
                    db_insert('course_teachers', ['course_id' => $cid, 'teacher_id' => $tid, 'academic_session_id' => $session]);
                    db_update('timetables', ['teacher_id' => $tid], 'course_id = ? AND academic_session_id = ?', [$cid, $session]);
                });
                notify((int)db_value('SELECT user_id FROM teachers WHERE id = ?', [$tid]), 'Course assigned: ' . $course['course_code'], 'You are now the teacher for ' . $course['title'] . '.', 'teacher/courses.php?id=' . $cid);
                audit('course.assign_teacher', 'course', $cid, ['teacher_id' => $tid]);
                flash('success', 'Teacher assigned.');
                break;

            case 'enroll':
                $ids = array_values(array_unique(array_map('intval', (array)($_POST['student_ids'] ?? []))));
                ensure($ids !== [], 'Choose at least one student.');
                $added = db_transaction(function () use ($ids, $cid, $session, $course) {
                    $enrolled = (int)db_value("SELECT COUNT(*) FROM enrollments WHERE course_id = ? AND academic_session_id = ? AND enrollment_status = 'active'", [$cid, $session]);
                    ensure($enrolled + count($ids) <= (int)$course['capacity'], 'Only ' . max(0, $course['capacity'] - $enrolled) . ' seats are left in this course.');
                    $added = [];
                    foreach ($ids as $sid) {
                        ensure((bool)db_value("SELECT 1 FROM students WHERE id = ? AND enrollment_status = 'enrolled'", [$sid]), 'Only currently enrolled students can be added.');
                        $existing = db_one('SELECT * FROM enrollments WHERE student_id = ? AND course_id = ? AND academic_session_id = ?', [$sid, $cid, $session]);
                        if ($existing && $existing['enrollment_status'] === 'active') continue;
                        if ($existing) db_update('enrollments', ['enrollment_status' => 'active', 'enrolled_at' => now()], 'id = ?', [$existing['id']]);
                        else db_insert('enrollments', ['student_id' => $sid, 'course_id' => $cid, 'academic_session_id' => $session, 'enrollment_status' => 'active', 'enrolled_at' => now()]);
                        $added[] = $sid;
                    }
                    return $added;
                });
                notify(user_ids_for_students($added), 'Enrolled in ' . $course['course_code'], 'You have been enrolled in ' . $course['title'] . '.', 'student/courses.php');
                audit('course.enroll', 'course', $cid, ['students' => $added]);
                flash('success', count($added) . ' student(s) enrolled.');
                break;

            case 'unenroll':
                $sid = post_int('student_id');
                db_update('enrollments', ['enrollment_status' => 'dropped'], 'student_id = ? AND course_id = ? AND academic_session_id = ?', [$sid, $cid, $session]);
                notify(user_ids_for_students([$sid]), 'Removed from ' . $course['course_code'], 'You are no longer enrolled in ' . $course['title'] . '.', 'student/courses.php');
                audit('course.unenroll', 'course', $cid, ['student_id' => $sid]);
                flash('success', 'Student removed from the course (marked dropped; their records are kept).');
                break;
        }
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/course.php?id=' . $cid);
}

$teacher = course_teacher($cid);
$students = course_students($cid);
$att = course_attendance($cid);
$marks = course_marks($cid);
$slots = db_all('SELECT * FROM timetables WHERE course_id = ? AND academic_session_id = ? ORDER BY day_of_week, start_time', [$cid, $session]);
$assignments = db_all('SELECT a.*, (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id) AS submitted FROM assignments a WHERE a.course_id = ? AND a.academic_session_id = ? ORDER BY a.deadline', [$cid, $session]);
$teacherOptions = [];
foreach (db_all("SELECT t.id, u.name, d.code FROM teachers t JOIN users u ON u.id = t.user_id LEFT JOIN departments d ON d.id = t.department_id WHERE u.status = 'active' ORDER BY u.name") as $t) {
    $teacherOptions[$t['id']] = $t['name'] . ' (' . $t['code'] . ')';
}
$available = db_all("SELECT s.id, u.name, s.registration_number, s.semester, p.code AS program FROM students s JOIN users u ON u.id = s.user_id LEFT JOIN programs p ON p.id = s.program_id
                     WHERE s.enrollment_status = 'enrolled' AND u.status = 'active'
                       AND s.id NOT IN (SELECT student_id FROM enrollments WHERE course_id = ? AND academic_session_id = ? AND enrollment_status = 'active')
                     ORDER BY CASE WHEN s.department_id = ? THEN 0 ELSE 1 END, s.semester DESC, u.name", [$cid, $session, $course['department_id']]);
$seatsLeft = (int)$course['capacity'] - count($students);

layout_start($course['course_code'] . ' · ' . $course['title'], ['subtitle' => $course['department_name'] . ' · ' . $course['credit_hours'] . ' credit hours · semester ' . $course['semester'],
    'actions' => '<a class="btn btn-ghost" href="' . e(url('admin/courses.php')) . '">' . icon('arrow_back') . ' Courses</a><a class="btn btn-ghost" href="' . e(url('admin/courses.php?edit=' . $cid)) . '#course-form">' . icon('edit') . ' Edit details</a>']);
?>
<div class="grid cols-4">
  <?= stat_card('Enrolled', count($students) . ' / ' . $course['capacity'], 'groups', $seatsLeft . ' seats left', $seatsLeft > 0 ? 'primary' : 'danger') ?>
  <?= stat_card('Teacher', $teacher['name'] ?? 'Unassigned', 'person', $teacher['designation'] ?? 'Assign below', $teacher ? 'info' : 'warning') ?>
  <?= stat_card('Avg. attendance', $att ? num(array_sum(array_column($att, 'percent')) / count($att)) . '%' : '—', 'fact_check', 'Held classes', 'success') ?>
  <?= stat_card('Avg. marks', $marks ? num(array_sum(array_column($marks, 'percent')) / count($marks)) . '%' : '—', 'grading', 'All entered marks', 'primary') ?>
</div>

<div class="grid cols-main">
  <div class="stack">
    <?php card_start('Enrolled students (' . count($students) . ')'); ?>
      <?php if (!$students): ?><p class="muted">No students enrolled yet.</p><?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Student</th><th>Attendance</th><th>Marks</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($students as $s): $a = $att[(int)$s['id']] ?? null; $m = $marks[(int)$s['id']] ?? null; ?>
          <tr>
            <td><div class="cell-user"><?= avatar($s['name'], 'sm', (int)$s['user_id']) ?><span><a href="<?= e(url('admin/students.php?id=' . $s['id'])) ?>"><?= e($s['name']) ?></a><small class="mono"><?= e($s['registration_number']) ?></small></span></div></td>
            <td><?= $a ? badge(num($a['percent']) . '%', attendance_tone($a['percent'])) : '—' ?></td>
            <td><?= $m ? badge(num($m['percent']) . '%', marks_tone($m['percent'])) : '—' ?></td>
            <td class="text-right"><form method="post" data-confirm="Remove <?= e($s['name']) ?> from this course?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="unenroll"><input type="hidden" name="student_id" value="<?= (int)$s['id'] ?>">
              <button class="btn btn-danger btn-sm">Remove</button></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    <?php card_end(); ?>

    <?php card_start('Assignments'); ?>
      <?php if (!$assignments): ?><p class="muted">No assignments yet.</p><?php endif; ?>
      <ul class="list">
        <?php foreach ($assignments as $a): ?>
          <li><div class="list-body"><a class="list-title" href="<?= e(url('teacher/submissions.php?assignment=' . $a['id'])) ?>"><?= e($a['title']) ?></a><span class="list-meta">Due <?= e(fmt_datetime($a['deadline'])) ?> · <?= (int)$a['submitted'] ?> submissions</span></div></li>
        <?php endforeach; ?>
      </ul>
    <?php card_end(); ?>
  </div>

  <div class="stack">
    <?php card_start('Teacher'); ?>
      <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="assign_teacher">
        <?= field('Teacher for this session', select('teacher_id', $teacherOptions, $teacher['id'] ?? null, ['class' => 'input select', 'required' => true], 'Choose a teacher'), 'Checked against the course timetable for clashes.') ?>
        <div class="form-actions"><button class="btn btn-primary"><?= $teacher ? 'Change teacher' : 'Assign teacher' ?></button></div>
      </form>
    <?php card_end(); ?>

    <?php card_start('Enroll students'); ?>
      <?php if (!$available): ?><p class="muted">Every eligible student is already enrolled.</p><?php elseif ($seatsLeft <= 0): ?>
        <div class="alert alert-warning"><?= icon('event_seat') ?><span>The course is full. Increase capacity to enroll more students.</span></div>
      <?php else: ?>
        <form method="post" class="form">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="enroll">
          <select class="input enroll-select" name="student_ids[]" multiple size="10" aria-label="Students to enroll" required>
            <?php foreach ($available as $s): ?>
              <option value="<?= (int)$s['id'] ?>"><?= e($s['name'] . ' · ' . $s['registration_number'] . ' · ' . $s['program'] . ' sem ' . $s['semester']) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="small muted">Hold Ctrl (or Cmd) to select several. <?= $seatsLeft ?> seats left.</p>
          <div class="form-actions"><button class="btn btn-primary"><?= icon('person_add') ?> Enroll selected</button></div>
        </form>
      <?php endif; ?>
    <?php card_end(); ?>

    <?php card_start('Timetable', '<a class="btn btn-ghost btn-sm" href="' . e(url('admin/timetable.php?course_id=' . $cid)) . '">Manage</a>'); ?>
      <?php if (!$slots): ?><p class="muted">No classes scheduled.</p><?php endif; ?>
      <?php foreach ($slots as $s): ?>
        <div class="small"><?= icon('schedule', 'small') ?> <?= e(day_name((int)$s['day_of_week'])) ?>, <?= e(fmt_time($s['start_time'])) ?>–<?= e(fmt_time($s['end_time'])) ?> · <?= e($s['classroom']) ?></div>
      <?php endforeach; ?>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
