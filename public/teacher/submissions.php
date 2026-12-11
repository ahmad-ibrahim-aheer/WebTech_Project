<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('teacher', 'admin');

$assignment = db_one('SELECT a.*, c.course_code, c.title AS course_title FROM assignments a JOIN courses c ON c.id = a.course_id WHERE a.id = ?',
    [get_int('assignment') ?: post_int('assignment_id')]);
if (!$assignment) {
    http_response_code(404);
    render_error_page(404, 'Assignment not found', 'This assignment does not exist.');
}
require_course_staff($user, (int)$assignment['course_id']);
$aid = (int)$assignment['id'];

if (is_post()) {
    try {
        $sub = db_one('SELECT s.*, st.user_id FROM assignment_submissions s JOIN students st ON st.id = s.student_id WHERE s.id = ? AND s.assignment_id = ?',
            [post_int('submission_id'), $aid]);
        ensure($sub !== null, 'Submission not found.');
        $feedback = mb_substr(trim(post('feedback')), 0, 2000);
        if (post('action') === 'return') {
            ensure($feedback !== '', 'Explain what the student should change before resubmitting.');
            db_update('assignment_submissions', ['status' => 'returned', 'feedback' => $feedback, 'marks' => null, 'graded_by' => $user['id'], 'graded_at' => now()], 'id = ?', [$sub['id']]);
            notify((int)$sub['user_id'], 'Resubmission requested: ' . $assignment['course_code'], $assignment['title'] . ' was returned with feedback.', 'student/assignment.php?id=' . $aid);
            audit('submission.return', 'submission', (int)$sub['id']);
            flash('success', 'Returned to the student for resubmission.');
        } else {
            $raw = post('marks');
            ensure($raw !== '' && is_numeric($raw), 'Enter marks as a number.');
            $marks = round((float)$raw, 2);
            ensure($marks >= 0 && $marks <= (float)$assignment['total_marks'], 'Marks must be between 0 and ' . num($assignment['total_marks']) . '.');
            db_update('assignment_submissions', ['status' => 'graded', 'marks' => $marks, 'feedback' => $feedback !== '' ? $feedback : null,
                'graded_by' => $user['id'], 'graded_at' => now()], 'id = ?', [$sub['id']]);
            notify((int)$sub['user_id'], 'Assignment graded: ' . $assignment['course_code'], $assignment['title'] . ' — ' . num($marks) . '/' . num($assignment['total_marks']) . '.', 'student/assignment.php?id=' . $aid);
            audit('submission.grade', 'submission', (int)$sub['id'], ['old' => $sub['marks'], 'new' => $marks]);
            risk_refresh([(int)$sub['student_id']]);
            flash('success', 'Grade saved.');
        }
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
    }
    redirect('teacher/submissions.php?assignment=' . $aid);
}

$rows = db_all(
    "SELECT st.id AS student_id, st.registration_number, u.name, s.id AS submission_id, s.status, s.submitted_at, s.marks, s.feedback,
            s.original_name, s.file_path, s.comments, s.attempts
     FROM enrollments e JOIN students st ON st.id = e.student_id JOIN users u ON u.id = st.user_id
     LEFT JOIN assignment_submissions s ON s.assignment_id = ? AND s.student_id = st.id
     WHERE e.course_id = ? AND e.academic_session_id = ? AND e.enrollment_status = 'active'
     ORDER BY CASE WHEN s.status IN ('submitted', 'late') THEN 0 WHEN s.id IS NULL THEN 2 ELSE 1 END, u.name",
    [$aid, $assignment['course_id'], $assignment['academic_session_id']]);
$counts = ['submitted' => 0, 'graded' => 0, 'missing' => 0];
foreach ($rows as $r) {
    if (!$r['submission_id']) $counts['missing']++;
    elseif ($r['status'] === 'graded') $counts['graded']++;
    else $counts['submitted']++;
}
$graded = array_filter(array_column($rows, 'marks'), fn($m) => $m !== null);
$past = strtotime($assignment['deadline']) < time();

layout_start($assignment['title'], ['subtitle' => $assignment['course_code'] . ' · due ' . fmt_datetime($assignment['deadline']) . ' · ' . num($assignment['total_marks']) . ' marks',
    'actions' => '<a class="btn btn-ghost" href="' . e(url($user['role'] === 'admin' ? 'admin/course.php?id=' . $assignment['course_id'] : 'teacher/assignments.php')) . '">' . icon('arrow_back') . ' Back</a>']);
?>
<div class="grid cols-4">
  <?= stat_card('To grade', $counts['submitted'], 'rate_review', 'Submitted or late', $counts['submitted'] ? 'warning' : 'success') ?>
  <?= stat_card('Graded', $counts['graded'], 'task_alt', '', 'success') ?>
  <?= stat_card($past ? 'Not submitted' : 'Not yet submitted', $counts['missing'], 'pending_actions', $past ? 'After the deadline' : deadline_label($assignment['deadline']), $past && $counts['missing'] ? 'danger' : 'neutral') ?>
  <?= stat_card('Average', $graded ? num(array_sum($graded) / count($graded)) . ' / ' . num($assignment['total_marks']) : '—', 'functions', count($graded) . ' graded', 'primary') ?>
</div>

<div class="stack mt">
  <?php foreach ($rows as $r): ?>
    <div class="card">
      <div class="row between">
        <div class="cell-user"><?= avatar($r['name'], 'sm', student_user_id((int)$r['student_id'])) ?><span><strong><?= e($r['name']) ?></strong><small class="mono"><?= e($r['registration_number']) ?></small></span></div>
        <div class="row">
          <?php if ($r['submission_id']): ?>
            <span class="small muted"><?= e(fmt_datetime($r['submitted_at'])) ?><?= (int)$r['attempts'] > 1 ? ' · attempt ' . (int)$r['attempts'] : '' ?></span>
            <?= status_badge($r['status']) ?>
          <?php else: ?>
            <?= badge($past ? 'Missing' : 'Not submitted', $past ? 'danger' : 'neutral') ?>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($r['submission_id']): ?>
        <div class="row mt-sm small">
          <?= icon('description', 'small') ?>
          <?php if ($r['file_path']): ?><a href="<?= e(url('download.php?type=submission&id=' . $r['submission_id'])) ?>"><?= e($r['original_name']) ?></a>
          <?php else: ?><span class="muted"><?= e($r['original_name'] ?? 'No file') ?> (demo record)</span><?php endif; ?>
        </div>
        <?php if ($r['comments']): ?><p class="small mt-sm"><span class="muted">Student comment:</span> <?= e($r['comments']) ?></p><?php endif; ?>
        <form method="post" class="form-grid-3 mt">
          <?= csrf_field() ?>
          <input type="hidden" name="assignment_id" value="<?= $aid ?>"><input type="hidden" name="submission_id" value="<?= (int)$r['submission_id'] ?>">
          <?= field('Marks (out of ' . num($assignment['total_marks']) . ')', input('marks', $r['marks'] !== null ? num($r['marks'], 2) : '', 'number', ['min' => 0, 'max' => $assignment['total_marks'], 'step' => '0.25'])) ?>
          <?= field('Feedback', input('feedback', $r['feedback'] ?? '', 'text', ['maxlength' => 2000]), '', 'span-2') ?>
          <div class="form-actions full">
            <button class="btn btn-ghost btn-sm" name="action" value="return"><?= icon('undo') ?> Return for resubmission</button>
            <button class="btn btn-primary btn-sm" name="action" value="grade"><?= icon('check') ?> <?= $r['status'] === 'graded' ? 'Update grade' : 'Save grade' ?></button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php layout_end();
