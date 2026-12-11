<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('teacher');
$tid = (int)$user['teacher']['id'];

$courses = teacher_courses($tid);
$courseIds = array_map('intval', array_column($courses, 'id'));
$studentIds = $courseIds ? array_map('intval', db_column(
    "SELECT DISTINCT student_id FROM enrollments WHERE course_id IN (" . db_placeholders($courseIds) . ") AND academic_session_id = ? AND enrollment_status = 'active'",
    array_merge($courseIds, [current_session_id()]))) : [];
$risks = risk_latest($studentIds);
$concerns = array_filter($risks, fn($r) => $r['risk_level'] !== 'low');
$pendingReview = array_filter($concerns, fn($r) => $r['review_status'] === 'pending');

$toGrade = $courseIds ? db_all(
    "SELECT s.*, a.title AS assignment_title, a.id AS assignment_id, c.course_code, u.name AS student_name
     FROM assignment_submissions s JOIN assignments a ON a.id = s.assignment_id JOIN courses c ON c.id = a.course_id
     JOIN students st ON st.id = s.student_id JOIN users u ON u.id = st.user_id
     WHERE a.course_id IN (" . db_placeholders($courseIds) . ") AND a.academic_session_id = ? AND s.status IN ('submitted', 'late')
     ORDER BY s.submitted_at DESC", array_merge($courseIds, [current_session_id()])) : [];

$todaySlots = slots_for_day(timetable_for_teacher($tid), (int)date('N'));
$marked = [];
foreach ($todaySlots as $s) {
    $marked[$s['id']] = (bool)db_value("SELECT 1 FROM class_sessions cs JOIN attendance a ON a.class_session_id = cs.id
        WHERE cs.course_id = ? AND cs.session_date = ? AND cs.start_time = ? LIMIT 1", [$s['course_id'], today(), $s['start_time']]);
}

layout_start('Dashboard', ['subtitle' => date('l, d F Y')]);
?>
<section class="card card-accent welcome">
  <div>
    <h2>Welcome back, <?= e($user['name']) ?></h2>
    <p><?= e($user['teacher']['designation']) ?> · <?= e($user['teacher']['department_name']) ?></p>
  </div>
  <div class="welcome-meta">
    <div><small>Courses</small><strong><?= count($courses) ?></strong></div>
    <div><small>Students</small><strong><?= count($studentIds) ?></strong></div>
    <div><small>Employee no.</small><strong class="mono"><?= e($user['teacher']['employee_number']) ?></strong></div>
  </div>
</section>

<div class="grid cols-4">
  <?= stat_card('Classes today', count($todaySlots), 'today', count(array_filter($marked)) . ' marked', 'primary', 'timetable.php') ?>
  <?= stat_card('To grade', count($toGrade), 'rate_review', 'Submissions waiting', count($toGrade) ? 'warning' : 'success', 'teacher/assignments.php') ?>
  <?= stat_card('Students needing support', count($concerns), 'volunteer_activism', count($pendingReview) . ' not yet reviewed', count($concerns) ? 'danger' : 'success', 'support.php') ?>
  <?= stat_card('Students taught', count($studentIds), 'groups', 'Across ' . count($courses) . ' courses', 'info', 'teacher/courses.php') ?>
</div>

<div class="grid cols-main">
  <div class="stack">
    <?php card_start("Today's classes", '<a class="btn btn-ghost btn-sm" href="' . e(url('timetable.php')) . '">Week view</a>'); ?>
      <?php if (!$todaySlots): ?>
        <?= empty_state('event_available', 'No classes today') ?>
      <?php else: foreach ($todaySlots as $s): ?>
        <div class="slot-row">
          <span class="slot-time"><?= e(fmt_time($s['start_time'])) ?><br><?= e(fmt_time($s['end_time'])) ?></span>
          <div class="grow">
            <div class="strong"><?= e($s['course_code'] . ' · ' . $s['title']) ?></div>
            <div class="small muted"><?= e($s['classroom']) ?> · <?= (int)$s['student_count'] ?> students</div>
          </div>
          <?php if ($marked[$s['id']]): ?>
            <?= badge('Attendance marked', 'success') ?>
          <?php else: ?>
            <a class="btn btn-primary btn-sm" href="<?= e(url('teacher/attendance.php?course=' . $s['course_id'] . '&date=' . today() . '&time=' . $s['start_time'])) ?>"><?= icon('fact_check') ?> Mark attendance</a>
          <?php endif; ?>
        </div>
      <?php endforeach; endif; ?>
    <?php card_end(); ?>

    <?php card_start('My courses'); ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Course</th><th class="num">Students</th><th>Avg. attendance</th><th>Avg. marks</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($courses as $c):
              $att = course_attendance((int)$c['id']);
              $marks = course_marks((int)$c['id']);
              $avgAtt = $att ? array_sum(array_column($att, 'percent')) / count($att) : null;
              $avgMarks = $marks ? array_sum(array_column($marks, 'percent')) / count($marks) : null;
          ?>
            <tr>
              <td><strong><?= e($c['course_code']) ?></strong><br><span class="small muted"><?= e($c['title']) ?></span></td>
              <td class="num"><?= (int)$c['student_count'] ?></td>
              <td class="cell-progress"><?= $avgAtt !== null ? '<div class="row"><span class="strong">' . e(num($avgAtt)) . '%</span><div class="grow">' . progress_bar($avgAtt, attendance_tone($avgAtt)) . '</div></div>' : '—' ?></td>
              <td class="cell-progress"><?= $avgMarks !== null ? '<div class="row"><span class="strong">' . e(num($avgMarks)) . '%</span><div class="grow">' . progress_bar($avgMarks, marks_tone($avgMarks)) . '</div></div>' : '—' ?></td>
              <td class="text-right"><a class="btn btn-ghost btn-sm" href="<?= e(url('teacher/courses.php?id=' . $c['id'])) ?>">Roster</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php card_end(); ?>
  </div>

  <div class="stack">
    <?php card_start('Waiting to be graded', '<a class="btn btn-ghost btn-sm" href="' . e(url('teacher/assignments.php')) . '">All</a>'); ?>
      <?php if (!$toGrade): ?>
        <p class="muted">You are all caught up.</p>
      <?php else: ?>
        <ul class="list">
          <?php foreach (array_slice($toGrade, 0, 6) as $s): ?>
            <li>
              <?= avatar($s['student_name'], 'sm', student_user_id((int)$s['student_id'])) ?>
              <div class="list-body"><span class="list-title"><?= e($s['student_name']) ?></span>
                <a class="list-meta" href="<?= e(url('teacher/submissions.php?assignment=' . $s['assignment_id'])) ?>"><?= e($s['course_code'] . ' · ' . $s['assignment_title']) ?></a></div>
              <?= status_badge($s['status']) ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php card_end(); ?>

    <?php card_start('Students who may need support', '<a class="btn btn-ghost btn-sm" href="' . e(url('support.php')) . '">Review</a>'); ?>
      <?php if (!$concerns): ?>
        <p class="muted">No students currently meet the support criteria.</p>
      <?php else:
          uasort($concerns, fn($a, $b) => $b['risk_score'] <=> $a['risk_score']);
          $names = db_all('SELECT s.id, u.name FROM students s JOIN users u ON u.id = s.user_id WHERE s.id IN (' . db_placeholders(array_keys($concerns)) . ')', array_keys($concerns));
          $names = array_column($names, 'name', 'id');
      ?>
        <ul class="list">
          <?php foreach (array_slice($concerns, 0, 6, true) as $sid => $r): ?>
            <li>
              <?= avatar($names[$sid] ?? '?', 'sm', student_user_id((int)$sid)) ?>
              <div class="list-body"><span class="list-title"><?= e($names[$sid] ?? '') ?></span><span class="list-meta"><?= e($r['indicators'][0]['label'] ?? '') ?></span></div>
              <?= risk_badge($r) ?>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="small muted mt-sm">Indicators come from fixed rules (attendance, marks, missed work). They prompt a conversation — they are not a judgement.</p>
      <?php endif; ?>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
