<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('teacher');
$tid = (int)$user['teacher']['id'];
$courses = teacher_courses($tid);

$id = get_int('id');
if ($id) {
    require_course_staff($user, $id);
    $course = db_one('SELECT * FROM courses WHERE id = ?', [$id]);
    $students = course_students($id);
    $att = course_attendance($id);
    $marks = course_marks($id);
    $risks = risk_latest(array_map('intval', array_column($students, 'id')));
    $missed = [];
    foreach (db_all("SELECT e.student_id, COUNT(*) AS missed FROM assignments a
                     JOIN enrollments e ON e.course_id = a.course_id AND e.academic_session_id = a.academic_session_id AND e.enrollment_status = 'active'
                     LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.student_id = e.student_id
                     WHERE a.course_id = ? AND a.academic_session_id = ? AND a.deadline < ? AND s.id IS NULL GROUP BY e.student_id",
                 [$id, current_session_id(), now()]) as $row) {
        $missed[(int)$row['student_id']] = (int)$row['missed'];
    }
    if (get('export') === 'csv') {
        send_csv($course['course_code'] . '-roster.csv', ['Registration number', 'Name', 'Email', 'Attendance %', 'Marks %', 'Missed assignments'],
            array_map(fn($s) => [$s['registration_number'], $s['name'], $s['email'], $att[(int)$s['id']]['percent'] ?? '', $marks[(int)$s['id']]['percent'] ?? '', $missed[(int)$s['id']] ?? 0], $students));
    }

    layout_start($course['course_code'] . ' · ' . $course['title'], ['subtitle' => count($students) . ' students enrolled',
        'actions' => '<a class="btn btn-ghost" href="' . e(url('teacher/courses.php')) . '">' . icon('arrow_back') . ' Courses</a>'
            . '<a class="btn btn-ghost" href="' . e(url('teacher/courses.php?id=' . $id . '&export=csv')) . '">' . icon('download') . ' Export CSV</a>'
            . '<a class="btn btn-primary" href="' . e(url('teacher/attendance.php?course=' . $id)) . '">' . icon('fact_check') . ' Mark attendance</a>']);
    ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Student</th><th>Registration no.</th><th>Attendance</th><th>Marks</th><th class="num">Missed work</th><th>Support</th></tr></thead>
        <tbody>
        <?php foreach ($students as $s): $sid = (int)$s['id']; $a = $att[$sid] ?? null; $m = $marks[$sid] ?? null; ?>
          <tr>
            <td><div class="cell-user"><?= avatar($s['name'], 'sm', (int)$s['user_id']) ?><span><?= e($s['name']) ?><small><?= e($s['email']) ?></small></span></div></td>
            <td class="mono"><?= e($s['registration_number']) ?></td>
            <td><?= $a ? badge(num($a['percent']) . '%', attendance_tone($a['percent'])) . ' <span class="small muted">' . $a['attended'] . '/' . $a['total'] . '</span>' : '—' ?></td>
            <td><?= $m ? badge(num($m['percent']) . '% · ' . grade_for($m['percent']), marks_tone($m['percent'])) : '—' ?></td>
            <td class="num"><?= ($missed[$sid] ?? 0) ? badge((string)$missed[$sid], 'warning') : '0' ?></td>
            <td><?= risk_badge($risks[$sid] ?? null) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="small muted mt-sm">Marks include unpublished entries. Support levels are rule-based indicators; see Academic Support for details.</p>
    <?php
    layout_end();
    exit;
}

layout_start('My Courses', ['subtitle' => count($courses) . ' courses this session']);
?>
<div class="grid cols-2">
  <?php foreach ($courses as $c):
      $slots = db_all('SELECT * FROM timetables WHERE course_id = ? AND academic_session_id = ? ORDER BY day_of_week, start_time', [$c['id'], current_session_id()]);
      $assignmentCount = (int)db_value('SELECT COUNT(*) FROM assignments WHERE course_id = ? AND academic_session_id = ?', [$c['id'], current_session_id()]);
  ?>
    <article class="card">
      <div class="row between"><span class="chip"><?= e($c['course_code']) ?></span><span class="small muted"><?= (int)$c['credit_hours'] ?> credit hours · Semester <?= (int)$c['semester'] ?></span></div>
      <h2 class="mt-sm"><?= e($c['title']) ?></h2>
      <p class="mt-sm muted"><?= e($c['description'] ?? '') ?></p>
      <div class="row mt small">
        <?= badge($c['student_count'] . ' students', 'info') ?><?= badge($assignmentCount . ' assignments', 'neutral') ?>
      </div>
      <div class="mt">
        <?php foreach ($slots as $s): ?>
          <div class="small muted"><?= icon('schedule', 'small') ?> <?= e(day_name((int)$s['day_of_week'])) ?>, <?= e(fmt_time($s['start_time'])) ?>–<?= e(fmt_time($s['end_time'])) ?> · <?= e($s['classroom']) ?></div>
        <?php endforeach; ?>
      </div>
      <div class="row mt">
        <a class="btn btn-secondary btn-sm" href="<?= e(url('teacher/courses.php?id=' . $c['id'])) ?>"><?= icon('groups') ?> Roster</a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/attendance.php?course=' . $c['id'])) ?>"><?= icon('fact_check') ?> Attendance</a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/results.php?course=' . $c['id'])) ?>"><?= icon('grading') ?> Marks</a>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php layout_end();
