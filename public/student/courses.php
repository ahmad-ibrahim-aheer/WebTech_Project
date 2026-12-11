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
<div class="grid course-grid">
  <?php foreach ($courses as $i => $c):
      $cid = (int)$c['id'];
      $att = $attendance[$cid] ?? null;
      $res = $results[$cid] ?? null;
      $courseSlots = array_values(array_filter($slots, fn($s) => (int)$s['course_id'] === $cid));
  ?>
    <article class="card course-card" style="--accent-i: <?= $i % 4 ?>">
      <header class="course-card-head">
        <span class="course-code"><?= e($c['course_code']) ?></span>
        <span class="course-credits"><?= e($c['credit_hours']) ?> credit hours · <?= e($c['department_code']) ?></span>
      </header>
      <h2 class="course-title"><?= e($c['title']) ?></h2>
      <p class="course-teacher"><?= icon('person') ?> <?= e($c['teacher_name'] ?? 'Teacher not assigned') ?></p>
      <?php if ($c['description']): ?><p class="course-desc" title="<?= e($c['description']) ?>"><?= e($c['description']) ?></p><?php endif; ?>
      <div class="course-stats">
        <div class="course-stat">
          <span class="course-stat-label"><?= icon('fact_check') ?> Attendance</span>
          <strong><?= $att ? e(num($att['percent'])) . '%' : '—' ?></strong>
          <?= progress_bar($att['percent'] ?? 0, $att ? attendance_tone($att['percent']) : 'neutral') ?>
        </div>
        <div class="course-stat">
          <span class="course-stat-label"><?= icon('grading') ?> Marks so far</span>
          <strong><?= $res ? e(num($res['percent'])) . '%' : '—' ?><?php if ($res): ?> <span class="course-grade"><?= e($res['grade']) ?></span><?php endif; ?></strong>
          <?= progress_bar($res['percent'] ?? 0, $res ? marks_tone($res['percent']) : 'neutral') ?>
        </div>
      </div>
      <?php if ($courseSlots): ?>
        <ul class="course-slots" aria-label="Weekly classes">
          <?php foreach ($courseSlots as $s): ?>
            <li><strong><?= e(day_name((int)$s['day_of_week'], true)) ?></strong> <?= e(fmt_time($s['start_time'])) ?>–<?= e(fmt_time($s['end_time'])) ?> <span><?= e($s['classroom']) ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <footer class="course-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('student/attendance.php?course=' . $cid)) ?>"><?= icon('fact_check') ?> Attendance</a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('student/assignments.php?course=' . $cid)) ?>"><?= icon('assignment') ?> Assignments</a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('student/results.php#course-' . $cid)) ?>"><?= icon('grading') ?> Results</a>
      </footer>
    </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php layout_end();
