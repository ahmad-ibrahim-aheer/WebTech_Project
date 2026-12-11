<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('teacher');
$tid = (int)$user['teacher']['id'];
$courses = teacher_courses($tid);
$session = db_one('SELECT * FROM academic_sessions WHERE id = ?', [current_session_id()]);

$courseId = get_int('course') ?: post_int('course_id');
$course = null;
foreach ($courses as $c) {
    if ((int)$c['id'] === $courseId) $course = $c;
}
$slots = $course ? db_all('SELECT * FROM timetables WHERE course_id = ? AND academic_session_id = ? ORDER BY day_of_week, start_time', [$courseId, current_session_id()]) : [];

$date = get('date') ?: post('date') ?: today();
if (!valid_date($date)) $date = today();
// Pick the class time: requested, else the slot on that weekday, else the course's first slot.
$time = get('time') ?: post('time');
if (!valid_time($time)) {
    $time = '';
    foreach ($slots as $s) if ((int)$s['day_of_week'] === (int)date('N', strtotime($date))) $time = $s['start_time'];
    if ($time === '' && $slots) $time = $slots[0]['start_time'];
}

if (is_post() && $course) {
    try {
        ensure(valid_time($time), 'Choose the class time.');
        ensure($date <= today(), 'You cannot mark attendance for a future date.');
        ensure($date >= $session['start_date'], 'That date is before the start of the session.');
        $slotId = null;
        foreach ($slots as $s) {
            if ($s['start_time'] === $time && (int)$s['day_of_week'] === (int)date('N', strtotime($date))) $slotId = (int)$s['id'];
        }
        $cancelled = post('action') === 'cancel';
        $marks = $_POST['status'] ?? [];
        $students = course_students($courseId);
        $absentees = [];

        db_transaction(function () use ($courseId, $slotId, $date, $time, $cancelled, $marks, $students, $user, &$absentees) {
            $cs = db_one('SELECT * FROM class_sessions WHERE course_id = ? AND session_date = ? AND start_time = ?', [$courseId, $date, $time]);
            if ($cs) {
                db_update('class_sessions', ['status' => $cancelled ? 'cancelled' : 'held'], 'id = ?', [$cs['id']]);
                $csId = (int)$cs['id'];
            } else {
                $csId = db_insert('class_sessions', ['course_id' => $courseId, 'timetable_id' => $slotId, 'academic_session_id' => current_session_id(),
                    'session_date' => $date, 'start_time' => $time, 'status' => $cancelled ? 'cancelled' : 'held', 'created_by' => $user['id']]);
            }
            if ($cancelled) {
                db_query('DELETE FROM attendance WHERE class_session_id = ?', [$csId]);
                return;
            }
            $existing = array_column(db_all('SELECT id, student_id, status FROM attendance WHERE class_session_id = ?', [$csId]), null, 'student_id');
            foreach ($students as $s) {
                $sid = (int)$s['id'];
                $status = $marks[$sid] ?? '';
                ensure(in_array($status, ['present', 'late', 'absent'], true), 'Mark every student before saving (' . $s['name'] . ' is missing).');
                if (isset($existing[$sid])) {
                    if ($existing[$sid]['status'] !== $status) {
                        db_update('attendance', ['status' => $status, 'marked_by' => $user['id'], 'marked_at' => now()], 'id = ?', [$existing[$sid]['id']]);
                        if ($status === 'absent') $absentees[] = (int)$s['user_id'];
                    }
                } else {
                    db_insert('attendance', ['class_session_id' => $csId, 'student_id' => $sid, 'status' => $status, 'marked_by' => $user['id'], 'marked_at' => now()]);
                    if ($status === 'absent') $absentees[] = (int)$s['user_id'];
                }
            }
        });

        if ($cancelled) {
            notify(course_student_user_ids($courseId), $course['course_code'] . ' class cancelled', 'The class on ' . fmt_date($date, 'D, d M') . ' at ' . fmt_time($time) . ' is cancelled.', 'timetable.php');
            audit('attendance.cancel_class', 'course', $courseId, ['date' => $date, 'time' => $time]);
            flash('success', 'Class marked as cancelled and students notified.');
        } else {
            notify($absentees, 'Marked absent in ' . $course['course_code'], 'You were marked absent on ' . fmt_date($date, 'D, d M') . '. If this is wrong, submit an attendance correction request.', 'student/attendance.php?course=' . $courseId);
            risk_refresh(array_map('intval', array_column($students, 'id')));
            audit('attendance.mark', 'course', $courseId, ['date' => $date, 'time' => $time, 'absent' => count($absentees)]);
            flash('success', 'Attendance saved for ' . count($students) . ' students.');
        }
        redirect('teacher/attendance.php?course=' . $courseId . '&date=' . $date . '&time=' . $time);
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect('teacher/attendance.php?course=' . $courseId . '&date=' . $date . '&time=' . $time);
    }
}

$students = $course ? course_students($courseId) : [];
$current = [];
$classSession = null;
if ($course && $time) {
    $classSession = db_one('SELECT * FROM class_sessions WHERE course_id = ? AND session_date = ? AND start_time = ?', [$courseId, $date, $time]);
    if ($classSession) {
        $current = array_column(db_all('SELECT student_id, status FROM attendance WHERE class_session_id = ?', [$classSession['id']]), 'status', 'student_id');
    }
}
$summary = $course ? course_attendance($courseId) : [];
$recent = $course ? db_all("SELECT cs.*, SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent, COUNT(a.id) AS marked
                            FROM class_sessions cs LEFT JOIN attendance a ON a.class_session_id = cs.id
                            WHERE cs.course_id = ? AND cs.academic_session_id = ? GROUP BY cs.id ORDER BY cs.session_date DESC, cs.start_time DESC LIMIT 8",
    [$courseId, current_session_id()]) : [];

layout_start('Mark Attendance', ['subtitle' => $course ? $course['course_code'] . ' · ' . $course['title'] : 'Choose a course, date and class time']);
?>
<form method="get" class="filters card">
  <?= field('Course', select('course', options_from($courses, 'id', 'course_code'), $courseId ?: null, ['class' => 'input select', 'required' => true, 'data-autosubmit' => ''], 'Choose a course')) ?>
  <?= field('Date', input('date', $date, 'date', ['max' => today(), 'min' => $session['start_date'], 'required' => true])) ?>
  <?php if ($slots): ?>
    <?php $times = []; foreach ($slots as $s) $times[$s['start_time']] = fmt_time($s['start_time']) . ' (usually ' . day_name((int)$s['day_of_week'], true) . ')'; ?>
    <?= field('Class time', select('time', $times, $time, ['class' => 'input select'])) ?>
  <?php endif; ?>
  <button class="btn btn-secondary" type="submit"><?= icon('search') ?> Load class</button>
</form>

<?php if ($course): ?>
<div class="grid cols-main">
  <div>
    <form method="post" class="card">
      <?= csrf_field() ?>
      <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">
      <input type="hidden" name="date" value="<?= e($date) ?>">
      <input type="hidden" name="time" value="<?= e($time) ?>">
      <div class="card-header">
        <div>
          <h2><?= e(fmt_date($date, 'l, d F Y')) ?> · <?= e(fmt_time($time)) ?></h2>
          <p class="small muted"><?= $classSession ? ($classSession['status'] === 'cancelled' ? 'This class was marked cancelled.' : 'Already marked — saving updates the record.') : 'Not marked yet.' ?>
            <span data-attendance-count></span></p>
        </div>
        <div class="card-actions">
          <button type="button" class="btn btn-ghost btn-sm" data-mark-all="present">All present</button>
          <button type="button" class="btn btn-ghost btn-sm" data-mark-all="absent">All absent</button>
        </div>
      </div>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Student</th><th>So far</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($students as $s): $sid = (int)$s['id']; $value = $current[$sid] ?? ($classSession ? '' : 'present'); $a = $summary[$sid] ?? null; ?>
            <tr>
              <td><div class="cell-user"><?= avatar($s['name'], 'sm', (int)$s['user_id']) ?><span><?= e($s['name']) ?><small class="mono"><?= e($s['registration_number']) ?></small></span></div></td>
              <td><?= $a ? badge(num($a['percent']) . '%', attendance_tone($a['percent'])) : '<span class="muted">—</span>' ?></td>
              <td>
                <div class="segmented" role="radiogroup" aria-label="Attendance for <?= e($s['name']) ?>">
                  <?php foreach (['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent'] as $k => $label): ?>
                    <label><input type="radio" data-attendance name="status[<?= $sid ?>]" value="<?= $k ?>" <?= $value === $k ? 'checked' : '' ?> required><span><?= $label ?></span></label>
                  <?php endforeach; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="form-actions mt">
        <button class="btn btn-danger" name="action" value="cancel" formnovalidate data-confirm="Mark this class as cancelled and notify students?"><?= icon('event_busy') ?> Class cancelled</button>
        <button class="btn btn-primary" name="action" value="save"><?= icon('save') ?> Save attendance</button>
      </div>
    </form>
  </div>
  <?php card_start('Recent classes'); ?>
    <?php if (!$recent): ?><p class="muted">No classes recorded yet.</p><?php endif; ?>
    <ul class="list">
      <?php foreach ($recent as $r): ?>
        <li>
          <div class="list-body">
            <a class="list-title" href="<?= e(url('teacher/attendance.php?course=' . $courseId . '&date=' . $r['session_date'] . '&time=' . $r['start_time'])) ?>"><?= e(fmt_date($r['session_date'], 'D, d M')) ?> · <?= e(fmt_time($r['start_time'])) ?></a>
            <span class="list-meta"><?= $r['status'] === 'cancelled' ? 'Cancelled' : (int)$r['marked'] . ' marked · ' . (int)$r['absent'] . ' absent' ?></span>
          </div>
          <?= status_badge($r['status']) ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php card_end(); ?>
</div>
<?php endif; ?>
<?php layout_end();
