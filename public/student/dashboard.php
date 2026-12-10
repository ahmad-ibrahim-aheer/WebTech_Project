<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('student');
$student = $user['student'];
$sid = (int)$student['id'];

$ctx = ai_student_context($user);
$courses = student_courses($sid);
$attendance = attendance_summary($sid);
$overall = overall_attendance($attendance);
$results = course_results($sid);
$gpa = gpa_for($results);
$assignments = student_assignments($sid);
$upcoming = array_values(array_filter($assignments, fn($a) => in_array(assignment_state($a), ['pending', 'overdue'], true)));
$todaySlots = slots_for_day(timetable_for_student($sid), (int)date('N'));
$risk = risk_latest([$sid])[$sid] ?? null;
[$visSql, $visParams] = announcement_visibility($user);
$announcements = db_all("SELECT a.*, u.name AS author FROM announcements a LEFT JOIN users u ON u.id = a.created_by WHERE $visSql ORDER BY a.published_at DESC LIMIT 4", $visParams);
$requests = db_all("SELECT * FROM requests WHERE student_id = ? AND status NOT IN ('resolved') ORDER BY updated_at DESC LIMIT 3", [$sid]);
$recentResults = db_all(
    'SELECT r.*, c.course_code, c.title AS course_title FROM results r JOIN courses c ON c.id = r.course_id
     WHERE r.student_id = ? AND r.academic_session_id = ? AND r.is_published = 1 ORDER BY r.published_at DESC, r.id DESC LIMIT 5',
    [$sid, current_session_id()]);
$recommendations = ai_recommendations($user, $ctx);

layout_start('Dashboard', ['subtitle' => date('l, d F Y')]);
?>
<section class="card card-accent welcome">
  <div>
    <h2>Welcome back, <?= e(first_name($user['name'])) ?></h2>
    <p><?= e($student['program_name']) ?> · Semester <?= e($student['semester']) ?> · <span class="mono"><?= e($student['registration_number']) ?></span></p>
  </div>
  <div class="welcome-meta">
    <div><small>Session</small><strong><?= e($student['session_name']) ?></strong></div>
    <div><small>Courses</small><strong><?= count($courses) ?></strong></div>
    <div><small>Department</small><strong><?= e($student['department_code']) ?></strong></div>
  </div>
</section>

<div class="grid cols-4">
  <?= stat_card('Attendance', num($overall['percent']) . '%', 'fact_check', $overall['attended'] . ' of ' . $overall['total'] . ' classes', attendance_tone($overall['percent']), 'student/attendance.php') ?>
  <?= stat_card('Projected GPA', $gpa !== null ? number_format($gpa, 2) : '—', 'grading', 'From published marks', 'primary', 'student/results.php') ?>
  <?= stat_card('Pending assignments', count($upcoming), 'assignment', count(array_filter($upcoming, fn($a) => assignment_state($a) === 'overdue')) . ' overdue', count($upcoming) ? 'warning' : 'success', 'student/assignments.php') ?>
  <?= stat_card('Support indicator', $risk ? status_label($risk['risk_level']) : 'Not assessed', 'volunteer_activism', 'Rule-based, not a judgement', $risk ? status_tone($risk['risk_level']) : 'neutral') ?>
</div>

<div class="grid cols-main">
  <div class="stack">
    <?php card_start("Today's classes", '<a class="btn btn-ghost btn-sm" href="' . e(url('timetable.php')) . '">Full timetable</a>'); ?>
      <?php if (!$todaySlots): ?>
        <?= empty_state('event_available', 'No classes today', 'Use the free time to get ahead on assignments.') ?>
      <?php else: foreach ($todaySlots as $slot): $state = slot_state($slot); ?>
        <div class="slot-row">
          <span class="slot-time"><?= e(fmt_time($slot['start_time'])) ?><br><?= e(fmt_time($slot['end_time'])) ?></span>
          <div class="grow">
            <div class="strong"><?= e($slot['course_code'] . ' · ' . $slot['title']) ?></div>
            <div class="muted small"><?= icon('location_on', 'small') ?> <?= e($slot['classroom']) ?> · <?= e($slot['teacher_name']) ?></div>
          </div>
          <?= badge($state === 'live' ? 'In progress' : ucfirst($state), status_tone($state === 'completed' ? 'completed' : ($state === 'live' ? 'live' : 'upcoming'))) ?>
        </div>
      <?php endforeach; endif; ?>
    <?php card_end(); ?>

    <?php card_start('Upcoming assignments', '<a class="btn btn-ghost btn-sm" href="' . e(url('student/assignments.php')) . '">View all</a>'); ?>
      <?php if (!$upcoming): ?>
        <?= empty_state('task_alt', 'All caught up', 'No pending assignments right now.') ?>
      <?php else: ?>
        <ul class="list">
          <?php foreach (array_slice($upcoming, 0, 5) as $a): $state = assignment_state($a); ?>
            <li>
              <span class="list-icon tone-<?= $state === 'overdue' ? 'danger' : 'primary' ?>"><?= icon('assignment') ?></span>
              <div class="list-body">
                <a class="list-title" href="<?= e(url('student/assignment.php?id=' . $a['id'])) ?>"><?= e($a['title']) ?></a>
                <span class="list-meta"><?= e($a['course_code']) ?> · Due <?= e(fmt_datetime($a['deadline'])) ?></span>
              </div>
              <div class="list-aside"><?= status_badge($state) ?><span class="small muted"><?= e(deadline_label($a['deadline'])) ?></span></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php card_end(); ?>

    <?php card_start('Academic performance'); ?>
      <?= line_chart(performance_trend($sid)) ?>
      <p class="small muted mt-sm">Average percentage per published assessment across your courses (earlier sessions shown as one point).</p>
    <?php card_end(); ?>
  </div>

  <div class="stack">
    <?php card_start('AI study recommendations', '<a class="btn btn-secondary btn-sm" href="' . e(url('student/assistant.php')) . '">' . icon('auto_awesome') . ' Ask</a>'); ?>
      <?php foreach ($recommendations as $r): ?>
        <div class="rec">
          <span class="list-icon tone-<?= e($r['tone']) ?>"><?= icon($r['icon']) ?></span>
          <div><strong><?= e($r['title']) ?></strong><p><?= e($r['text']) ?></p></div>
        </div>
      <?php endforeach; ?>
      <p class="small muted mt-sm">Generated from your attendance, marks and deadlines. Guidance only — not an official decision.</p>
    <?php card_end(); ?>

    <?php card_start('Attendance by course', '<a class="btn btn-ghost btn-sm" href="' . e(url('student/attendance.php')) . '">Details</a>'); ?>
      <?php
      $rows = [];
      foreach ($courses as $c) {
          $a = $attendance[(int)$c['id']] ?? null;
          if ($a) $rows[] = ['label' => $c['course_code'], 'value' => $a['percent'], 'tone' => attendance_tone($a['percent'])];
      }
      echo bar_list($rows, '%', 100);
      ?>
    <?php card_end(); ?>

    <?php card_start('Recent results', '<a class="btn btn-ghost btn-sm" href="' . e(url('student/results.php')) . '">All results</a>'); ?>
      <?php if (!$recentResults): ?>
        <p class="muted">No results published yet.</p>
      <?php else: ?>
        <ul class="list">
          <?php foreach ($recentResults as $r): $p = pct($r['obtained_marks'], $r['total_marks']); ?>
            <li>
              <div class="list-body"><span class="list-title"><?= e($r['course_code'] . ' · ' . $r['title']) ?></span><span class="list-meta"><?= e($r['course_title']) ?></span></div>
              <div class="list-aside"><strong><?= e(num($r['obtained_marks']) . '/' . num($r['total_marks'])) ?></strong><?= badge(grade_for($p), marks_tone($p)) ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php card_end(); ?>

    <?php card_start('Announcements', '<a class="btn btn-ghost btn-sm" href="' . e(url('announcements.php')) . '">View all</a>'); ?>
      <ul class="list">
        <?php foreach ($announcements as $a): ?>
          <li>
            <span class="list-icon tone-primary"><?= icon('campaign') ?></span>
            <div class="list-body"><span class="list-title"><?= e($a['title']) ?></span><span class="list-meta"><?= e($a['author'] ?? 'Administration') ?> · <?= e(time_ago($a['published_at'])) ?></span></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php card_end(); ?>

    <?php card_start('Open requests', '<a class="btn btn-ghost btn-sm" href="' . e(url('student/requests.php')) . '">Manage</a>'); ?>
      <?php if (!$requests): ?>
        <p class="muted">You have no open requests.</p>
      <?php else: ?>
        <ul class="list">
          <?php foreach ($requests as $r): ?>
            <li><div class="list-body"><a class="list-title" href="<?= e(url('student/requests.php?id=' . $r['id'])) ?>"><?= e($r['subject']) ?></a><span class="list-meta">Updated <?= e(time_ago($r['updated_at'])) ?></span></div><?= status_badge($r['status']) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
