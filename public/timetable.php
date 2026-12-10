<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_role('student', 'teacher');

$slots = $user['role'] === 'student'
    ? timetable_for_student((int)$user['student']['id'])
    : timetable_for_teacher((int)$user['teacher']['id']);
$todayNum = (int)date('N');
$hours = 0;
foreach ($slots as $s) {
    $hours += (strtotime($s['end_time']) - strtotime($s['start_time'])) / 3600;
}

layout_start('Timetable', ['subtitle' => count($slots) . ' classes · ' . num($hours) . ' contact hours per week']);
?>
<div class="week-grid">
  <?php foreach (day_options() as $day => $label): $daySlots = slots_for_day($slots, $day); ?>
    <section class="day-col <?= $day === $todayNum ? 'is-today' : '' ?>" aria-label="<?= e($label) ?>">
      <h3><?= e($label) ?> <?= $day === $todayNum ? badge('Today', 'primary') : '' ?></h3>
      <?php if (!$daySlots): ?>
        <p class="small muted">No classes</p>
      <?php endif; ?>
      <?php foreach ($daySlots as $s): $state = $day === $todayNum ? slot_state($s) : 'scheduled'; ?>
        <div class="slot <?= $state === 'live' ? 'is-live' : ($state === 'completed' ? 'is-completed' : '') ?>">
          <span class="mono small"><?= e(fmt_time($s['start_time'])) ?> – <?= e(fmt_time($s['end_time'])) ?></span>
          <strong><?= e($s['course_code']) ?></strong>
          <span><?= e($s['title']) ?></span>
          <span class="muted"><?= icon('location_on', 'small') ?> <?= e($s['classroom']) ?></span>
          <span class="muted"><?= $user['role'] === 'student' ? e($s['teacher_name'] ?? '') : e($s['student_count'] . ' students') ?></span>
          <?php if ($state === 'live'): ?><?= badge('In progress', 'success') ?><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
</div>
<p class="small muted mt">Timetable changes are announced under Announcements. Report clashes to your department office.</p>
<?php layout_end();
