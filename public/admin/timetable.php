<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');
$session = current_session_id();

if (is_post()) {
    try {
        if (post('action') === 'delete') {
            $slot = db_one('SELECT t.*, c.course_code FROM timetables t JOIN courses c ON c.id = t.course_id WHERE t.id = ?', [post_int('slot_id')]);
            ensure($slot !== null, 'Slot not found.');
            db_query('UPDATE class_sessions SET timetable_id = NULL WHERE timetable_id = ?', [$slot['id']]);
            db_query('DELETE FROM timetables WHERE id = ?', [$slot['id']]);
            notify(course_student_user_ids((int)$slot['course_id']), 'Timetable change: ' . $slot['course_code'],
                'The ' . day_name((int)$slot['day_of_week']) . ' ' . fmt_time($slot['start_time']) . ' class has been removed from the timetable.', 'timetable.php');
            audit('timetable.delete', 'timetable', (int)$slot['id'], ['course' => $slot['course_code'], 'day' => $slot['day_of_week'], 'start' => $slot['start_time']]);
            flash('success', 'Class removed and students notified.');
            redirect('admin/timetable.php' . (post_int('course_filter') ? '?course_id=' . post_int('course_filter') : ''));
        }

        $courseId = post_int('course_id');
        $day = post_int('day_of_week');
        $start = post('start_time');
        $end = post('end_time');
        $room = trim(post('classroom'));
        $teacherId = (int)db_value('SELECT teacher_id FROM course_teachers WHERE course_id = ? AND academic_session_id = ?', [$courseId, $session]);
        $code = db_value('SELECT course_code FROM courses WHERE id = ?', [$courseId]);
        ensure($code !== null, 'Choose a course.');
        ensure($teacherId > 0, 'Assign a teacher to ' . $code . ' before scheduling it.');
        ensure($day >= 1 && $day <= 6, 'Choose a day.');
        ensure(valid_time($start) && valid_time($end) && $start < $end, 'Enter a start time before the end time.');
        ensure($start >= '07:00' && $end <= '20:00', 'Classes must be between 07:00 and 20:00.');
        ensure($room !== '' && mb_strlen($room) <= 40, 'Enter a room.');
        $conflicts = timetable_conflicts($courseId, $teacherId, $day, $start, $end, $room);
        ensure(!$conflicts, 'Cannot schedule — ' . implode(' ', $conflicts));
        $id = db_insert('timetables', ['course_id' => $courseId, 'teacher_id' => $teacherId, 'academic_session_id' => $session, 'classroom' => $room,
            'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end]);
        notify(array_merge(course_student_user_ids($courseId), [(int)db_value('SELECT user_id FROM teachers WHERE id = ?', [$teacherId])]),
            'Timetable change: ' . $code, 'New class: ' . day_name($day) . ' ' . fmt_time($start) . '–' . fmt_time($end) . ' in ' . $room . '.', 'timetable.php');
        audit('timetable.create', 'timetable', $id, ['course' => $code, 'day' => $day, 'start' => $start, 'room' => $room]);
        flash('success', 'Class scheduled with no clashes. Students and the teacher were notified.');
        redirect('admin/timetable.php?course_id=' . $courseId);
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect_back('admin/timetable.php');
    }
}

$courseFilter = get_int('course_id');
$deptFilter = get_int('department_id');
$where = 't.academic_session_id = ?';
$params = [$session];
if ($courseFilter) { $where .= ' AND t.course_id = ?'; $params[] = $courseFilter; }
if ($deptFilter) { $where .= ' AND c.department_id = ?'; $params[] = $deptFilter; }
$slots = db_all("SELECT t.*, c.course_code, c.title, u.name AS teacher_name FROM timetables t JOIN courses c ON c.id = t.course_id
                 LEFT JOIN teachers te ON te.id = t.teacher_id LEFT JOIN users u ON u.id = te.user_id
                 WHERE $where ORDER BY t.day_of_week, t.start_time, c.course_code", $params);
$courseOptions = options_from(db_all("SELECT id, course_code || ' · ' || title AS label FROM courses WHERE status = 'active' ORDER BY course_code"), 'id', 'label');
$rooms = db_column('SELECT DISTINCT classroom FROM timetables ORDER BY classroom');

layout_start('Timetable', ['subtitle' => count($slots) . ' weekly classes · clashes are checked for rooms, teachers and students']);
?>
<form method="get" class="filters">
  <?= field('Course', select('course_id', $courseOptions, $courseFilter ?: null, ['class' => 'input select'], 'All courses')) ?>
  <?= field('Department', select('department_id', department_options(), $deptFilter ?: null, ['class' => 'input select'], 'All departments')) ?>
  <button class="btn btn-secondary"><?= icon('filter_list') ?> Apply</button>
</form>

<div class="grid cols-main">
  <div class="week-grid admin-week">
    <?php foreach (day_options() as $day => $label): ?>
      <section class="day-col">
        <h3><?= e($label) ?></h3>
        <?php $daySlots = slots_for_day($slots, $day); if (!$daySlots): ?><p class="small muted">No classes</p><?php endif; ?>
        <?php foreach ($daySlots as $s): ?>
          <div class="slot">
            <span class="mono small"><?= e($s['start_time']) ?>–<?= e($s['end_time']) ?></span>
            <strong><?= e($s['course_code']) ?></strong>
            <span class="muted"><?= e($s['classroom']) ?> · <?= e($s['teacher_name'] ?? '—') ?></span>
            <form method="post" data-confirm="Remove this class from the timetable and notify students?">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="slot_id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="course_filter" value="<?= $courseFilter ?>">
              <button class="link-btn small">Remove</button>
            </form>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endforeach; ?>
  </div>

  <div data-dialog="Schedule a class" data-dialog-icon="event_available">
    <?php card_start('Schedule a class'); ?>
      <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="action" value="create">
        <?= field('Course', select('course_id', $courseOptions, $courseFilter ?: null, ['class' => 'input select', 'required' => true], 'Choose a course'), 'The course\'s assigned teacher is used.') ?>
        <?= field('Day', select('day_of_week', day_options(), null, ['class' => 'input select', 'required' => true], 'Choose a day')) ?>
        <div class="form-grid">
          <?= field('Starts', input('start_time', '08:30', 'time', ['required' => true])) ?>
          <?= field('Ends', input('end_time', '10:00', 'time', ['required' => true])) ?>
        </div>
        <?= field('Room', input('classroom', '', 'text', ['required' => true, 'maxlength' => 40, 'list' => 'rooms', 'placeholder' => 'Type or pick a room, e.g. CS-101'])) ?>
        <datalist id="rooms"><?php foreach ($rooms as $r): ?><option value="<?= e($r) ?>"><?php endforeach; ?></datalist>
        <div class="form-actions"><button class="btn btn-primary"><?= icon('add') ?> Check and add</button></div>
      </form>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
