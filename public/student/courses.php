<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('student');
$sid = (int)$user['student']['id'];

$courses = student_courses($sid);
$attendance = attendance_summary($sid);
$results = course_results($sid);
$slots = timetable_for_student($sid);
$credits = array_sum(array_column($courses, 'credit_hours'));

layout_start('My Courses', ['subtitle' => count($courses) . ' courses · ' . $credits . ' credit hours this session']);
?>
<?php if (!$courses): ?>
  <div class="card"><?= empty_state('menu_book', 'No courses yet', 'You are not enrolled in any course this session. Contact your department office.') ?></div>
<?php else: ?>
<div class="grid cols-2">
  <?php foreach ($courses as $c):
      $cid = (int)$c['id'];
      $att = $attendance[$cid] ?? null;
      $res = $results[$cid] ?? null;
      $courseSlots = array_values(array_filter($slots, fn($s) => (int)$s['course_id'] === $cid));
  ?>
    <article class="card">
      <div class="row between">
        <span class="chip"><?= e($c['course_code']) ?></span>
        <span class="small muted"><?= e($c['credit_hours']) ?> credit hours · <?= e($c['department_code']) ?></span>
      </div>
      <h2 class="mt-sm"><?= e($c['title']) ?></h2>
      <p class="muted small mt-sm"><?= icon('person', 'small') ?> <?= e($c['teacher_name'] ?? 'Teacher not assigned') ?></p>
      <?php if ($c['description']): ?><p class="mt-sm"><?= e($c['description']) ?></p><?php endif; ?>

      <div class="grid cols-2 mt">
        <div class="stack-sm">
          <span class="small muted">Attendance</span>
          <strong><?= $att ? e(num($att['percent'])) . '%' : '—' ?></strong>
          <?= progress_bar($att['percent'] ?? 0, $att ? attendance_tone($att['percent']) : 'neutral') ?>
        </div>
        <div class="stack-sm">
          <span class="small muted">Marks so far</span>
          <strong><?= $res ? e(num($res['percent'])) . '% · ' . e($res['grade']) : '—' ?></strong>
          <?= progress_bar($res['percent'] ?? 0, $res ? marks_tone($res['percent']) : 'neutral') ?>
        </div>
      </div>

      <div class="mt">
        <?php foreach ($courseSlots as $s): ?>
          <div class="small muted"><?= icon('schedule', 'small') ?> <?= e(day_name((int)$s['day_of_week'])) ?>, <?= e(fmt_time($s['start_time'])) ?>–<?= e(fmt_time($s['end_time'])) ?> · <?= e($s['classroom']) ?></div>
        <?php endforeach; ?>
      </div>

      <div class="row mt">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('student/attendance.php?course=' . $cid)) ?>"><?= icon('fact_check') ?> Attendance</a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('student/assignments.php?course=' . $cid)) ?>"><?= icon('assignment') ?> Assignments</a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('student/results.php#course-' . $cid)) ?>"><?= icon('grading') ?> Results</a>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php layout_end();
