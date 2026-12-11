<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('teacher');
$tid = (int)$user['teacher']['id'];
$courses = teacher_courses($tid);
$courseOptions = options_from($courses, 'id', 'course_code');

if (is_post()) {
    try {
        if (post('action') === 'delete') {
            $a = db_one('SELECT * FROM assignments WHERE id = ?', [post_int('id')]);
            ensure($a && teacher_teaches($tid, (int)$a['course_id']), 'Assignment not found.');
            ensure(!db_value('SELECT 1 FROM assignment_submissions WHERE assignment_id = ?', [$a['id']]), 'Students have already submitted work for this assignment, so it cannot be deleted.');
            db_query('DELETE FROM assignments WHERE id = ?', [$a['id']]);
            audit('assignment.delete', 'assignment', (int)$a['id'], ['title' => $a['title']]);
            flash('success', 'Assignment deleted.');
            redirect('teacher/assignments.php');
        }

        $courseId = post_int('course_id');
        ensure(array_key_exists($courseId, $courseOptions), 'Choose one of your courses.');
        $title = trim(post('title'));
        $description = trim(post('description'));
        $deadline = post('deadline_date') . ' ' . post('deadline_time') . ':00';
        $total = (float)post('total_marks');
        ensure($title !== '' && mb_strlen($title) <= 200, 'Enter a title (up to 200 characters).');
        ensure(mb_strlen($description) >= 10, 'Write instructions of at least 10 characters.');
        ensure(valid_date(post('deadline_date')) && valid_time(post('deadline_time')), 'Enter a valid deadline.');
        ensure(strtotime($deadline) > time(), 'The deadline must be in the future.');
        ensure($total > 0 && $total <= 100, 'Total marks must be between 1 and 100.');

        $aid = db_transaction(function () use ($courseId, $tid, $title, $description, $deadline, $total) {
            $aid = db_insert('assignments', ['course_id' => $courseId, 'teacher_id' => $tid, 'academic_session_id' => current_session_id(),
                'title' => $title, 'description' => $description, 'submission_format' => trim(post('submission_format')) ?: null,
                'deadline' => $deadline, 'total_marks' => $total, 'allow_late' => post('allow_late') ? 1 : 0, 'created_at' => now()]);
            $file = store_upload('attachment', 'assignments/' . $aid);
            if ($file) db_update('assignments', ['attachment_path' => $file['path'], 'attachment_name' => $file['name']], 'id = ?', [$aid]);
            return $aid;
        });
        $code = $courseOptions[$courseId];
        notify(course_student_user_ids($courseId), 'New assignment in ' . $code, $title . ' — due ' . fmt_datetime($deadline) . '.', 'student/assignment.php?id=' . $aid);
        audit('assignment.create', 'assignment', $aid, ['course' => $code]);
        flash('success', 'Assignment posted and students notified.');
        redirect('teacher/assignments.php');
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect('teacher/assignments.php');
    }
}

$filter = get_int('course');
$courseIds = $filter && isset($courseOptions[$filter]) ? [$filter] : array_keys($courseOptions);
$assignments = $courseIds ? db_all(
    "SELECT a.*, c.course_code,
            (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = a.course_id AND e.academic_session_id = a.academic_session_id AND e.enrollment_status = 'active') AS enrolled,
            (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id) AS submitted,
            (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id AND s.status IN ('submitted', 'late')) AS to_grade
     FROM assignments a JOIN courses c ON c.id = a.course_id
     WHERE a.course_id IN (" . db_placeholders($courseIds) . ") AND a.academic_session_id = ? ORDER BY a.deadline DESC",
    array_merge($courseIds, [current_session_id()])) : [];

layout_start('Assignments', ['subtitle' => 'Create assignments, track submissions and grade work']);
?>
<div class="grid cols-main">
  <div>
    <form method="get" class="filters">
      <?= field('Course', select('course', $courseOptions, $filter ?: null, ['class' => 'input select', 'data-autosubmit' => ''], 'All my courses')) ?>
      <noscript><button class="btn btn-ghost">Filter</button></noscript>
    </form>
    <?php if (!$assignments): ?>
      <div class="card"><?= empty_state('assignment', 'No assignments yet', 'Create your first assignment with the form.') ?></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Assignment</th><th>Deadline</th><th>Submitted</th><th>To grade</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($assignments as $a): ?>
            <tr>
              <td><a class="strong" href="<?= e(url('teacher/submissions.php?assignment=' . $a['id'])) ?>"><?= e($a['title']) ?></a><br><span class="small muted"><?= e($a['course_code']) ?> · <?= e(num($a['total_marks'])) ?> marks<?= (int)$a['allow_late'] ? ' · late allowed' : '' ?></span></td>
              <td class="nowrap"><?= e(fmt_datetime($a['deadline'])) ?><br><span class="small muted"><?= e(deadline_label($a['deadline'])) ?></span></td>
              <td class="cell-progress"><div class="row"><span class="strong"><?= (int)$a['submitted'] ?>/<?= (int)$a['enrolled'] ?></span><div class="grow"><?= progress_bar(pct($a['submitted'], max(1, $a['enrolled'])), 'primary') ?></div></div></td>
              <td><?= (int)$a['to_grade'] ? badge($a['to_grade'] . ' waiting', 'warning') : badge('Done', 'success') ?></td>
              <td class="text-right nowrap">
                <a class="btn btn-secondary btn-sm" href="<?= e(url('teacher/submissions.php?assignment=' . $a['id'])) ?>">Submissions</a>
                <?php if (!(int)$a['submitted']): ?>
                  <form method="post" class="inline-form" data-confirm="Delete this assignment?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                    <button class="btn btn-danger btn-sm" aria-label="Delete assignment"><?= icon('delete') ?></button></form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div data-dialog="New assignment" data-dialog-icon="add_task">
    <?php card_start('New assignment'); ?>
      <form method="post" enctype="multipart/form-data" class="form">
        <?= csrf_field() ?>
        <?= field('Course', select('course_id', $courseOptions, $filter ?: null, ['class' => 'input select', 'required' => true], 'Choose a course')) ?>
        <?= field('Title', input('title', '', 'text', ['required' => true, 'maxlength' => 200])) ?>
        <?= field('Instructions', textarea('description', '', ['rows' => 5, 'required' => true])) ?>
        <div class="form-grid">
          <?= field('Due date', input('deadline_date', date('Y-m-d', strtotime('+7 days')), 'date', ['required' => true, 'min' => today()])) ?>
          <?= field('Due time', input('deadline_time', '23:59', 'time', ['required' => true])) ?>
          <?= field('Total marks', input('total_marks', '10', 'number', ['required' => true, 'min' => 1, 'max' => 100, 'step' => '0.5'])) ?>
          <?= field('Submission format', input('submission_format', 'PDF', 'text', ['maxlength' => 50])) ?>
        </div>
        <?= field('Attachment (optional)', '<input class="input" type="file" name="attachment">') ?>
        <label class="checkbox"><input type="checkbox" name="allow_late" value="1" checked> Accept late submissions (marked late)</label>
        <div class="form-actions"><button class="btn btn-primary"><?= icon('add') ?> Post assignment</button></div>
      </form>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
