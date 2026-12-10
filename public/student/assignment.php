<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('student');
$sid = (int)$user['student']['id'];

$assignment = null;
foreach (student_assignments($sid) as $a) {
    if ((int)$a['id'] === get_int('id')) $assignment = $a;
}
if (!$assignment) {
    // Not found, or not in one of this student's courses.
    http_response_code(404);
    render_error_page(404, 'Assignment not found', 'This assignment does not exist or is not part of your courses.');
}
$aid = (int)$assignment['id'];

if (is_post()) {
    try {
        ensure(can_submit($assignment), 'Submissions are closed for this assignment.');
        $comments = mb_substr(post('comments'), 0, 2000);
        $file = store_upload('file', 'submissions/' . $aid, true);
        $late = strtotime($assignment['deadline']) < time();
        $data = ['file_path' => $file['path'], 'original_name' => $file['name'], 'comments' => $comments !== '' ? $comments : null,
            'submitted_at' => now(), 'status' => $late ? 'late' : 'submitted', 'marks' => null, 'feedback' => null, 'graded_by' => null, 'graded_at' => null];
        if ($assignment['submission_id']) {
            $old = $assignment['file_path'];
            db_update('assignment_submissions', $data + ['attempts' => (int)$assignment['attempts'] + 1], 'id = ?', [$assignment['submission_id']]);
            if ($old && is_file(STORAGE_PATH . '/uploads/' . $old)) @unlink(STORAGE_PATH . '/uploads/' . $old);
        } else {
            db_insert('assignment_submissions', $data + ['assignment_id' => $aid, 'student_id' => $sid, 'attempts' => 1]);
        }
        audit('assignment.submit', 'assignment', $aid, ['late' => $late, 'file' => $file['name']]);
        flash('success', $late ? 'Submitted after the deadline — it is marked as late.' : 'Your assignment has been submitted.');
        redirect('student/assignment.php?id=' . $aid);
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect('student/assignment.php?id=' . $aid);
    }
}

$state = assignment_state($assignment);
$teacher = course_teacher((int)$assignment['course_id']);
layout_start($assignment['title'], ['subtitle' => $assignment['course_code'] . ' · ' . $assignment['course_title'],
    'actions' => '<a class="btn btn-ghost" href="' . e(url('student/assignments.php')) . '">' . icon('arrow_back') . ' All assignments</a>']);
?>
<div class="grid cols-main">
  <div class="stack">
    <?php card_start('Instructions'); ?>
      <p class="description"><?= e($assignment['description']) ?></p>
      <?php if ($assignment['attachment_path']): ?>
        <p class="mt"><a class="btn btn-secondary btn-sm" href="<?= e(url('download.php?type=assignment&id=' . $aid)) ?>"><?= icon('attach_file') ?> <?= e($assignment['attachment_name']) ?></a></p>
      <?php endif; ?>
    <?php card_end(); ?>

    <?php card_start('Your submission'); ?>
      <?php if ($assignment['submission_id']): ?>
        <dl class="kv">
          <dt>Status</dt><dd><?= status_badge($state) ?></dd>
          <dt>Submitted</dt><dd><?= e(fmt_datetime($assignment['submitted_at'])) ?> <?= (int)$assignment['attempts'] > 1 ? '<span class="muted">(attempt ' . (int)$assignment['attempts'] . ')</span>' : '' ?></dd>
          <dt>File</dt><dd><?= $assignment['file_path']
              ? '<a href="' . e(url('download.php?type=submission&id=' . $assignment['submission_id'])) . '">' . e($assignment['original_name']) . '</a>'
              : e($assignment['original_name'] ?? '—') ?></dd>
          <?php if ($assignment['marks'] !== null): ?>
            <dt>Marks</dt><dd><?= e(num($assignment['marks']) . ' / ' . num($assignment['total_marks'])) ?> <?= badge(grade_for(pct($assignment['marks'], $assignment['total_marks'])), marks_tone(pct($assignment['marks'], $assignment['total_marks']))) ?></dd>
          <?php endif; ?>
          <?php if ($assignment['feedback']): ?><dt>Feedback</dt><dd><?= e($assignment['feedback']) ?></dd><?php endif; ?>
        </dl>
      <?php else: ?>
        <p class="muted">You have not submitted this assignment yet.</p>
      <?php endif; ?>

      <?php if (can_submit($assignment)): ?>
        <hr>
        <form method="post" enctype="multipart/form-data" class="form">
          <?= csrf_field() ?>
          <?= field($assignment['submission_id'] ? 'Replace your file' : 'Upload your file',
              '<input class="input" type="file" name="file" required accept=".' . e(implode(',.', config('uploads.extensions'))) . '">',
              'Format: ' . e($assignment['submission_format'] ?? 'any') . ' · up to ' . format_bytes((int)config('uploads.max_bytes'))) ?>
          <?= field('Comments for your teacher (optional)', textarea('comments', '', ['rows' => 3, 'maxlength' => 2000])) ?>
          <?php if (strtotime($assignment['deadline']) < time()): ?>
            <div class="alert alert-warning"><?= icon('schedule') ?><span>The deadline has passed. This submission will be marked late.</span></div>
          <?php endif; ?>
          <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('upload') ?> <?= $assignment['submission_id'] ? 'Resubmit' : 'Submit assignment' ?></button></div>
        </form>
      <?php elseif ($state === 'missed'): ?>
        <div class="alert alert-danger mt"><?= icon('block') ?><span>The deadline has passed and late submissions are not accepted for this assignment.</span></div>
      <?php endif; ?>
    <?php card_end(); ?>
  </div>

  <div class="stack">
    <?php card_start('Details'); ?>
      <dl class="kv">
        <dt>Deadline</dt><dd><?= e(fmt_datetime($assignment['deadline'])) ?><br><span class="small muted"><?= e(deadline_label($assignment['deadline'])) ?></span></dd>
        <dt>Total marks</dt><dd><?= e(num($assignment['total_marks'])) ?></dd>
        <dt>Format</dt><dd><?= e($assignment['submission_format'] ?? 'Any') ?></dd>
        <dt>Late work</dt><dd><?= (int)$assignment['allow_late'] ? 'Accepted (marked late)' : 'Not accepted' ?></dd>
        <dt>Teacher</dt><dd><?= e($teacher['name'] ?? '—') ?></dd>
        <dt>Posted</dt><dd><?= e(fmt_date($assignment['created_at'])) ?></dd>
      </dl>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
