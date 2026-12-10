<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('student');
$sid = (int)$user['student']['id'];

$all = student_assignments($sid);
$courseId = get_int('course');
if ($courseId) {
    $all = array_values(array_filter($all, fn($a) => (int)$a['course_id'] === $courseId));
}
$groups = ['pending' => [], 'submitted' => [], 'graded' => [], 'missed' => []];
foreach ($all as $a) {
    $state = assignment_state($a);
    $key = match ($state) {
        'pending', 'overdue', 'returned' => 'pending',
        'graded' => 'graded',
        'missed' => 'missed',
        default => 'submitted',
    };
    $groups[$key][] = $a;
}
$tab = array_key_exists(get('tab'), $groups) ? get('tab') : 'pending';
$list = $groups[$tab];
if ($tab !== 'pending') $list = array_reverse($list);

$courses = options_from(student_courses($sid), 'id', 'course_code');
layout_start('Assignments', ['subtitle' => count($groups['pending']) . ' to do · ' . count($groups['submitted']) . ' awaiting grading']);
?>
<div class="row between mb">
  <nav class="tabs grow" aria-label="Assignment status">
    <?php foreach (['pending' => 'To do', 'submitted' => 'Submitted', 'graded' => 'Graded', 'missed' => 'Missed'] as $key => $label): ?>
      <a class="tab <?= $tab === $key ? 'is-active' : '' ?>" href="<?= e(query_with(['tab' => $key])) ?>"><?= e($label) ?> <span class="muted">(<?= count($groups[$key]) ?>)</span></a>
    <?php endforeach; ?>
  </nav>
  <form method="get" class="row">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <?= select('course', $courses, $courseId ?: null, ['class' => 'input select input-sm', 'data-autosubmit' => '', 'aria-label' => 'Filter by course'], 'All courses') ?>
    <noscript><button class="btn btn-ghost btn-sm">Filter</button></noscript>
  </form>
</div>

<?php if (!$list): ?>
  <div class="card"><?= empty_state($tab === 'pending' ? 'task_alt' : 'inbox', $tab === 'pending' ? 'Nothing to do' : 'Nothing here yet', $tab === 'pending' ? 'You have submitted everything that is due.' : '') ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Assignment</th><th>Course</th><th>Deadline</th><th>Status</th><th class="num">Marks</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($list as $a): $state = assignment_state($a); ?>
        <tr>
          <td><a class="strong" href="<?= e(url('student/assignment.php?id=' . $a['id'])) ?>"><?= e($a['title']) ?></a>
            <?php if ($a['submitted_at']): ?><br><span class="small muted">Submitted <?= e(fmt_datetime($a['submitted_at'])) ?></span><?php endif; ?></td>
          <td><?= e($a['course_code']) ?></td>
          <td class="nowrap"><?= e(fmt_datetime($a['deadline'])) ?><br><span class="small muted"><?= e(deadline_label($a['deadline'])) ?></span></td>
          <td><?= status_badge($state) ?></td>
          <td class="num"><?= $a['marks'] !== null ? e(num($a['marks']) . ' / ' . num($a['total_marks'])) : '<span class="muted">— / ' . e(num($a['total_marks'])) . '</span>' ?></td>
          <td class="text-right"><a class="btn btn-<?= can_submit($a) && !$a['submission_id'] ? 'primary' : 'ghost' ?> btn-sm" href="<?= e(url('student/assignment.php?id=' . $a['id'])) ?>"><?= can_submit($a) && !$a['submission_id'] ? 'Submit' : 'View' ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php layout_end();
