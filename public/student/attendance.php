<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('student');
$sid = (int)$user['student']['id'];

$courses = student_courses($sid);
$summary = attendance_summary($sid);
$overall = overall_attendance($summary);
$threshold = (float)setting('risk_attendance_threshold', 75);

$courseId = get_int('course');
$selected = null;
foreach ($courses as $c) {
    if ((int)$c['id'] === $courseId) $selected = $c;
}
$records = [];
if ($selected) {
    $records = db_all(
        "SELECT cs.session_date, cs.start_time, cs.status AS session_status, a.status, a.marked_at, t.classroom
         FROM class_sessions cs
         LEFT JOIN attendance a ON a.class_session_id = cs.id AND a.student_id = ?
         LEFT JOIN timetables t ON t.id = cs.timetable_id
         WHERE cs.course_id = ? AND cs.academic_session_id = ?
         ORDER BY cs.session_date DESC, cs.start_time DESC",
        [$sid, $courseId, current_session_id()]);
}

layout_start('Attendance', ['subtitle' => 'Minimum required attendance is ' . num($threshold) . '% per course']);
?>
<div class="grid cols-4">
  <?= stat_card('Overall attendance', num($overall['percent']) . '%', 'fact_check', 'Late counts as attended', attendance_tone($overall['percent'])) ?>
  <?= stat_card('Classes held', $overall['total'], 'event_note', 'Across ' . count($summary) . ' courses', 'primary') ?>
  <?= stat_card('Attended', $overall['attended'], 'check_circle', 'Present or late', 'success') ?>
  <?= stat_card('Missed', $overall['absent'], 'cancel', 'Absences recorded', $overall['absent'] > 0 ? 'warning' : 'success') ?>
</div>

<?php card_start('Course-wise attendance'); ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Course</th><th class="num">Held</th><th class="num">Present</th><th class="num">Late</th><th class="num">Absent</th><th>Attendance</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($courses as $c): $a = $summary[(int)$c['id']] ?? null; ?>
        <tr>
          <td><strong><?= e($c['course_code']) ?></strong><br><span class="small muted"><?= e($c['title']) ?></span></td>
          <?php if ($a): $need = classes_needed($a['attended'], $a['total'], $threshold); ?>
            <td class="num"><?= $a['total'] ?></td><td class="num"><?= $a['present'] ?></td><td class="num"><?= $a['late'] ?></td><td class="num"><?= $a['absent'] ?></td>
            <td class="cell-progress"><div class="row"><span class="strong"><?= e(num($a['percent'])) ?>%</span><div class="grow"><?= progress_bar($a['percent'], attendance_tone($a['percent'])) ?></div></div></td>
            <td><?= $a['percent'] >= $threshold ? badge('On track', 'success') : badge('Attend next ' . $need, attendance_tone($a['percent'])) ?></td>
          <?php else: ?>
            <td class="num" colspan="5"><span class="muted">No classes recorded yet</span></td><td></td>
          <?php endif; ?>
          <td class="text-right"><a class="btn btn-ghost btn-sm" href="<?= e(url('student/attendance.php?course=' . $c['id'])) ?>#history">History</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="small muted mt-sm">"Attend next N" is the number of consecutive classes you need to attend to reach <?= e(num($threshold)) ?>%. Think a record is wrong? Submit an <a href="<?= e(url('student/requests.php?new=attendance_correction')) ?>">attendance correction request</a>.</p>
<?php card_end(); ?>

<?php if ($selected): ?>
  <?php card_start('History · ' . $selected['course_code'] . ' ' . $selected['title'], '', 'mt'); ?>
    <div id="history"></div>
    <?php if (!$records): ?>
      <p class="muted">No classes recorded yet.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Date</th><th>Time</th><th>Room</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($records as $r): ?>
            <tr>
              <td><?= e(fmt_date($r['session_date'], 'D, d M Y')) ?></td>
              <td class="mono"><?= e(fmt_time($r['start_time'])) ?></td>
              <td><?= e($r['classroom'] ?? '—') ?></td>
              <td><?= $r['session_status'] === 'cancelled' ? badge('Class cancelled', 'neutral') : ($r['status'] ? status_badge($r['status']) : badge('Not marked', 'neutral')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php card_end(); ?>
<?php endif; ?>
<?php layout_end();
