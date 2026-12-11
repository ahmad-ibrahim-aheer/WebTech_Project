<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');
$session = current_session_id();

$students = (int)db_value("SELECT COUNT(*) FROM students WHERE enrollment_status = 'enrolled'");
$teachers = (int)db_value("SELECT COUNT(*) FROM teachers t JOIN users u ON u.id = t.user_id WHERE u.status = 'active'");
$courses = (int)db_value("SELECT COUNT(*) FROM courses WHERE status = 'active'");
$openRequests = (int)db_value("SELECT COUNT(*) FROM requests WHERE status IN ('submitted', 'under_review', 'more_info')");
$newRequests = (int)db_value("SELECT COUNT(*) FROM requests WHERE status = 'submitted'");
$attendance = db_one("SELECT COUNT(*) AS total, SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) AS attended
                      FROM attendance a JOIN class_sessions cs ON cs.id = a.class_session_id WHERE cs.academic_session_id = ? AND cs.status = 'held'", [$session]);
$avgAttendance = pct($attendance['attended'] ?? 0, $attendance['total'] ?? 0);
$risks = risk_latest(array_map('intval', db_column("SELECT id FROM students WHERE enrollment_status = 'enrolled'")));
$riskCounts = array_count_values(array_column($risks, 'risk_level'));

// Attendance by course
$byCourse = db_all("SELECT c.course_code, COUNT(*) AS total, SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) AS attended
                    FROM attendance a JOIN class_sessions cs ON cs.id = a.class_session_id JOIN courses c ON c.id = cs.course_id
                    WHERE cs.academic_session_id = ? AND cs.status = 'held' GROUP BY c.course_code ORDER BY c.course_code", [$session]);
$attendanceColumns = array_map(fn($r) => ['label' => $r['course_code'], 'value' => pct($r['attended'], $r['total']), 'tone' => attendance_tone(pct($r['attended'], $r['total']))], $byCourse);

// Enrollment by department
$byDept = db_all("SELECT d.code, COUNT(*) AS n FROM students s JOIN departments d ON d.id = s.department_id WHERE s.enrollment_status = 'enrolled' GROUP BY d.code ORDER BY n DESC");
$requestStatus = db_all('SELECT status, COUNT(*) AS n FROM requests GROUP BY status ORDER BY n DESC');
$recentRequests = db_all("SELECT r.*, u.name AS student_name FROM requests r JOIN students s ON s.id = r.student_id JOIN users u ON u.id = s.user_id
                          WHERE r.status IN ('submitted', 'under_review', 'more_info') ORDER BY r.created_at DESC LIMIT 5");
$activity = db_all('SELECT l.*, u.name AS actor FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.created_at DESC, l.id DESC LIMIT 8');
$upcomingEvents = db_all('SELECT * FROM events WHERE starts_at >= ? ORDER BY starts_at LIMIT 3', [now()]);
$sessionName = db_value('SELECT name FROM academic_sessions WHERE id = ?', [$session]);

layout_start('Dashboard', ['subtitle' => $sessionName . ' · ' . date('l, d F Y')]);
?>
<div class="grid cols-4">
  <?= stat_card('Students', $students, 'groups', 'Currently enrolled', 'primary', 'admin/students.php') ?>
  <?= stat_card('Faculty', $teachers, 'badge', $courses . ' active courses', 'info', 'admin/teachers.php') ?>
  <?= stat_card('Attendance', num($avgAttendance) . '%', 'fact_check', 'All courses this session', attendance_tone($avgAttendance), 'admin/reports.php') ?>
  <?= stat_card('Open requests', $openRequests, 'support_agent', $newRequests . ' new', $newRequests ? 'warning' : 'success', 'admin/requests.php') ?>
</div>

<div class="grid cols-main">
  <div class="stack">
    <?php card_start('Attendance by course', '<a class="btn btn-ghost btn-sm" href="' . e(url('admin/reports.php')) . '">Reports</a>'); ?>
      <?= column_chart($attendanceColumns, '%', 100, 'Attendance by course') ?>
    <?php card_end(); ?>
    <div class="grid cols-2">
      <?php card_start('Academic support indicators', '<a class="btn btn-ghost btn-sm" href="' . e(url('support.php')) . '">Review</a>'); ?>
        <?= donut_chart([
            ['label' => 'Low concern', 'value' => $riskCounts['low'] ?? 0, 'color' => tone_color('success')],
            ['label' => 'Moderate concern', 'value' => $riskCounts['moderate'] ?? 0, 'color' => tone_color('warning')],
            ['label' => 'High concern', 'value' => $riskCounts['high'] ?? 0, 'color' => tone_color('danger')],
        ]) ?>
      <?php card_end(); ?>
      <?php card_start('Students by department'); ?>
        <?= bar_list(array_map(fn($r) => ['label' => $r['code'], 'value' => (int)$r['n'], 'tone' => 'primary'], $byDept), '', max(1, $students)) ?>
      <?php card_end(); ?>
    </div>
    <?php card_start('Recent activity', '<a class="btn btn-ghost btn-sm" href="' . e(url('admin/audit.php')) . '">Audit log</a>'); ?>
      <ul class="list">
        <?php foreach ($activity as $a): ?>
          <li><span class="list-icon tone-neutral"><?= icon('history') ?></span>
            <div class="list-body"><span><strong><?= e($a['actor'] ?? 'System') ?></strong> · <span class="mono small"><?= e($a['action']) ?></span><?= $a['entity_type'] ? ' <span class="muted small">' . e($a['entity_type'] . ($a['entity_id'] ? ' #' . $a['entity_id'] : '')) . '</span>' : '' ?></span>
              <span class="list-meta"><?= e(time_ago($a['created_at'])) ?> · <?= e($a['ip_address'] ?? '') ?></span></div></li>
        <?php endforeach; ?>
      </ul>
    <?php card_end(); ?>
  </div>

  <div class="stack">
    <?php card_start('New and open requests', '<a class="btn btn-ghost btn-sm" href="' . e(url('admin/requests.php')) . '">All</a>'); ?>
      <?php if (!$recentRequests): ?><p class="muted">No open requests.</p><?php endif; ?>
      <ul class="list">
        <?php foreach ($recentRequests as $r): ?>
          <li><div class="list-body"><a class="list-title" href="<?= e(url('admin/requests.php?id=' . $r['id'])) ?>"><?= e($r['subject']) ?></a><span class="list-meta"><?= e($r['student_name']) ?> · <?= e(time_ago($r['created_at'])) ?></span></div><?= status_badge($r['status']) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php card_end(); ?>
    <?php card_start('Requests by status'); ?>
      <?php $statusColors = ['submitted' => '#3E63DD', 'under_review' => '#E59A0B', 'more_info' => '#B6A9F6', 'approved' => '#16A34A', 'rejected' => '#E5484D', 'resolved' => '#6247D4']; ?>
      <?= donut_chart(array_map(fn($r) => ['label' => status_label($r['status']), 'value' => (int)$r['n'], 'color' => $statusColors[$r['status']] ?? null], $requestStatus)) ?>
    <?php card_end(); ?>
    <?php card_start('Upcoming events', '<a class="btn btn-ghost btn-sm" href="' . e(url('events.php')) . '">Manage</a>'); ?>
      <ul class="list">
        <?php foreach ($upcomingEvents as $ev): ?>
          <li><span class="list-icon tone-primary"><?= icon('event') ?></span><div class="list-body"><span class="list-title"><?= e($ev['title']) ?></span><span class="list-meta"><?= e(fmt_date($ev['starts_at'], 'D, d M')) ?> · <?= e($ev['venue']) ?></span></div></li>
        <?php endforeach; ?>
      </ul>
    <?php card_end(); ?>
    <?php card_start('Quick actions'); ?>
      <div class="stack-sm">
        <a class="btn btn-ghost" href="<?= e(url('admin/students.php?new=1')) ?>"><?= icon('person_add') ?> Add a student</a>
        <a class="btn btn-ghost" href="<?= e(url('admin/courses.php')) ?>"><?= icon('library_add') ?> Create a course</a>
        <a class="btn btn-ghost" href="<?= e(url('announcements.php')) ?>"><?= icon('campaign') ?> Post an announcement</a>
        <a class="btn btn-ghost" href="<?= e(url('admin/timetable.php')) ?>"><?= icon('calendar_add_on') ?> Schedule a class</a>
      </div>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
