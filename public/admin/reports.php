<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');
$session = current_session_id();
$sessionName = db_value('SELECT name FROM academic_sessions WHERE id = ?', [$session]);
$threshold = (float)setting('risk_attendance_threshold', 75);
$pass = (float)setting('risk_marks_threshold', 50);

// Per-course attendance and results
$courses = db_all("SELECT c.id, c.course_code, c.title, u.name AS teacher_name,
                          (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id AND e.academic_session_id = ? AND e.enrollment_status = 'active') AS enrolled
                   FROM courses c LEFT JOIN course_teachers ct ON ct.course_id = c.id AND ct.academic_session_id = ?
                   LEFT JOIN teachers t ON t.id = ct.teacher_id LEFT JOIN users u ON u.id = t.user_id
                   WHERE c.status = 'active' AND EXISTS (SELECT 1 FROM enrollments e WHERE e.course_id = c.id AND e.academic_session_id = ?)
                   ORDER BY c.course_code", [$session, $session, $session]);
$report = [];
foreach ($courses as $c) {
    $att = course_attendance((int)$c['id']);
    $marks = course_marks((int)$c['id'], true);
    $attValues = array_column($att, 'percent');
    $markValues = array_column($marks, 'percent');
    $report[] = $c + [
        'attendance' => $attValues ? array_sum($attValues) / count($attValues) : null,
        'below_attendance' => count(array_filter($attValues, fn($v) => $v < $threshold)),
        'marks' => $markValues ? array_sum($markValues) / count($markValues) : null,
        'pass_rate' => $markValues ? pct(count(array_filter($markValues, fn($v) => $v >= $pass)), count($markValues)) : null,
        'submission_rate' => pct(
            (int)db_value('SELECT COUNT(*) FROM assignment_submissions s JOIN assignments a ON a.id = s.assignment_id WHERE a.course_id = ? AND a.academic_session_id = ? AND a.deadline < ?', [$c['id'], $session, now()]),
            (int)db_value('SELECT COUNT(*) FROM assignments WHERE course_id = ? AND academic_session_id = ? AND deadline < ?', [$c['id'], $session, now()]) * max(1, (int)$c['enrolled'])),
    ];
}

$export = get('export');
if ($export === 'courses') {
    send_csv('course-report-' . $sessionName . '.csv', ['Course', 'Title', 'Teacher', 'Enrolled', 'Avg attendance %', "Students below $threshold%", 'Avg marks %', 'Pass rate %', 'Submission rate %'],
        array_map(fn($r) => [$r['course_code'], $r['title'], $r['teacher_name'] ?? '', $r['enrolled'], $r['attendance'] !== null ? round($r['attendance'], 1) : '',
            $r['below_attendance'], $r['marks'] !== null ? round($r['marks'], 1) : '', $r['pass_rate'] ?? '', $r['submission_rate']], $report));
}
if ($export === 'students') {
    $ids = array_map('intval', db_column("SELECT id FROM students WHERE enrollment_status = 'enrolled'"));
    $risks = risk_latest($ids);
    $rows = [];
    foreach (db_all("SELECT s.id, s.registration_number, u.name, p.code AS program, s.semester FROM students s JOIN users u ON u.id = s.user_id
                     LEFT JOIN programs p ON p.id = s.program_id WHERE s.enrollment_status = 'enrolled' ORDER BY s.registration_number") as $s) {
        $res = course_results((int)$s['id']);
        $att = overall_attendance(attendance_summary((int)$s['id']));
        $r = $risks[(int)$s['id']] ?? null;
        $rows[] = [$s['registration_number'], $s['name'], $s['program'], $s['semester'], $att['percent'], $res ? pct(array_sum(array_column($res, 'obtained')), array_sum(array_column($res, 'total'))) : '',
            gpa_for($res) ?? '', $r['risk_level'] ?? '', $r['risk_score'] ?? '', $r['review_status'] ?? ''];
    }
    send_csv('student-report-' . $sessionName . '.csv', ['Registration number', 'Name', 'Program', 'Semester', 'Attendance %', 'Marks %', 'Projected GPA', 'Support level', 'Support score', 'Review'], $rows);
}
if ($export === 'requests') {
    send_csv('requests-' . date('Y-m-d') . '.csv', ['ID', 'Type', 'Category', 'Subject', 'Student', 'Registration number', 'Status', 'Created', 'Updated'],
        db_all('SELECT r.id, r.kind, r.category, r.subject, u.name, s.registration_number, r.status, r.created_at, r.updated_at
                FROM requests r JOIN students s ON s.id = r.student_id JOIN users u ON u.id = s.user_id ORDER BY r.id'));
}

$gradeDist = [];
foreach (db_all('SELECT student_id, course_id, SUM(obtained_marks) AS o, SUM(total_marks) AS t FROM results WHERE academic_session_id = ? AND is_published = 1 GROUP BY student_id, course_id', [$session]) as $r) {
    $g = grade_for(pct($r['o'], $r['t']));
    $gradeDist[$g] = ($gradeDist[$g] ?? 0) + 1;
}
$gradeRows = [];
foreach (['A', 'B+', 'B', 'C+', 'C', 'D', 'F'] as $g) {
    $gradeRows[] = ['label' => $g, 'value' => $gradeDist[$g] ?? 0, 'tone' => in_array($g, ['A', 'B+', 'B'], true) ? 'success' : ($g === 'F' ? 'danger' : 'warning')];
}
$weekly = db_all("SELECT cs.session_date, COUNT(*) AS total, SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) AS attended
                  FROM attendance a JOIN class_sessions cs ON cs.id = a.class_session_id WHERE cs.academic_session_id = ? AND cs.status = 'held'
                  GROUP BY cs.session_date ORDER BY cs.session_date", [$session]);
$weeks = [];
foreach ($weekly as $w) {
    $key = date('o-\WW', strtotime($w['session_date']));
    $weeks[$key]['total'] = ($weeks[$key]['total'] ?? 0) + $w['total'];
    $weeks[$key]['attended'] = ($weeks[$key]['attended'] ?? 0) + $w['attended'];
    $weeks[$key]['label'] ??= fmt_date($w['session_date'], 'd M');
}
$trend = array_map(fn($w) => ['label' => $w['label'], 'value' => pct($w['attended'], $w['total'])], array_values($weeks));
$requestCats = db_all('SELECT category, COUNT(*) AS n FROM requests GROUP BY category ORDER BY n DESC');
// Days from opening to resolution, computed in PHP so it works on SQLite and MySQL alike.
$durations = array_map(fn($r) => (strtotime($r['resolved_at']) - strtotime($r['created_at'])) / 86400,
    db_all("SELECT r.created_at, h.changed_at AS resolved_at FROM requests r JOIN request_history h ON h.request_id = r.id AND h.to_status = 'resolved'"));
$avgResolution = $durations ? array_sum($durations) / count($durations) : null;

$actions = '<a class="btn btn-ghost" href="?export=courses">' . icon('download') . ' Courses CSV</a>'
    . '<a class="btn btn-ghost" href="?export=students">' . icon('download') . ' Students CSV</a>'
    . '<a class="btn btn-ghost" href="?export=requests">' . icon('download') . ' Requests CSV</a>';
layout_start('Reports', ['subtitle' => $sessionName . ' · attendance, results, submissions and services', 'actions' => $actions]);
?>
<div class="grid cols-2">
  <?php card_start('Weekly attendance trend'); ?>
    <?= line_chart($trend, "%", 100, "Weekly attendance trend") ?>
  <?php card_end(); ?>
  <?php card_start('Course grade distribution (published marks)'); ?>
    <?= column_chart($gradeRows, '', null, 'Students per grade') ?>
  <?php card_end(); ?>
</div>

<?php card_start('Course performance'); ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Course</th><th>Teacher</th><th class="num">Enrolled</th><th>Avg. attendance</th><th class="num">Below <?= e(num($threshold)) ?>%</th><th>Avg. marks</th><th class="num">Pass rate</th><th class="num">Submission rate</th></tr></thead>
      <tbody>
      <?php foreach ($report as $r): ?>
        <tr>
          <td><a class="strong" href="<?= e(url('admin/course.php?id=' . $r['id'])) ?>"><?= e($r['course_code']) ?></a><br><span class="small muted"><?= e($r['title']) ?></span></td>
          <td><?= e($r['teacher_name'] ?? '—') ?></td>
          <td class="num"><?= (int)$r['enrolled'] ?></td>
          <td><?= $r['attendance'] !== null ? badge(num($r['attendance']) . '%', attendance_tone($r['attendance'])) : '—' ?></td>
          <td class="num"><?= $r['below_attendance'] ? badge((string)$r['below_attendance'], 'warning') : '0' ?></td>
          <td><?= $r['marks'] !== null ? badge(num($r['marks']) . '%', marks_tone($r['marks'])) : '—' ?></td>
          <td class="num"><?= $r['pass_rate'] !== null ? e(num($r['pass_rate'])) . '%' : '—' ?></td>
          <td class="num"><?= e(num($r['submission_rate'])) ?>%</td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="small muted mt-sm">Marks use published results only. Submission rate counts on-time and late submissions for assignments whose deadline has passed.</p>
<?php card_end(); ?>

<div class="grid cols-2">
  <?php card_start('Requests by category'); ?>
    <?= bar_list(array_map(fn($r) => ['label' => request_categories()[$r['category']] ?? $r['category'], 'value' => (int)$r['n']], $requestCats), '') ?>
    <p class="small muted mt">Average time to resolve: <strong><?= $avgResolution !== null ? e(num((float)$avgResolution)) . ' days' : '—' ?></strong></p>
  <?php card_end(); ?>
  <?php card_start('AI assistant usage'); ?>
    <?php
    $ai = db_one("SELECT COUNT(*) AS total, COUNT(DISTINCT user_id) AS users, SUM(CASE WHEN source = 'llm' THEN 1 ELSE 0 END) AS llm FROM ai_interactions");
    ?>
    <dl class="kv">
      <dt>Questions asked</dt><dd><?= (int)$ai['total'] ?></dd>
      <dt>Students using it</dt><dd><?= (int)$ai['users'] ?></dd>
      <dt>Answered by the AI model</dt><dd><?= (int)$ai['llm'] ?></dd>
      <dt>Answered from records only</dt><dd><?= (int)$ai['total'] - (int)$ai['llm'] ?></dd>
    </dl>
  <?php card_end(); ?>
</div>
<?php layout_end();
