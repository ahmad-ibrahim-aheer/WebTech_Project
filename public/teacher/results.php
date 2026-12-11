<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('teacher');
$tid = (int)$user['teacher']['id'];
$courses = teacher_courses($tid);
$courseOptions = options_from($courses, 'id', 'course_code');
$types = ['quiz' => 'Quiz', 'assignment' => 'Assignment', 'midterm' => 'Midterm', 'final' => 'Final', 'project' => 'Project'];

$courseId = get_int('course') ?: post_int('course_id');
if ($courseId && !isset($courseOptions[$courseId])) {
    deny_access('You do not teach this course.');
}

if (is_post() && $courseId) {
    try {
        $title = trim(post('title'));
        ensure($title !== '' && mb_strlen($title) <= 100, 'Enter an assessment title (up to 100 characters).');
        $existing = db_one('SELECT exam_type, total_marks FROM results WHERE course_id = ? AND academic_session_id = ? AND title = ? LIMIT 1', [$courseId, current_session_id(), $title]);
        $action = post('action');

        if (in_array($action, ['publish', 'unpublish'], true)) {
            ensure($existing !== null, 'There are no marks for this assessment yet.');
            $publish = $action === 'publish';
            db_update('results', ['is_published' => $publish ? 1 : 0, 'published_at' => $publish ? now() : null, 'updated_at' => now()],
                'course_id = ? AND academic_session_id = ? AND title = ?', [$courseId, current_session_id(), $title]);
            if ($publish) {
                notify(course_student_user_ids($courseId), 'Results published: ' . $courseOptions[$courseId], $title . ' marks are now available.', 'student/results.php#course-' . $courseId);
            }
            audit('results.' . $action, 'course', $courseId, ['title' => $title]);
            risk_refresh(array_map('intval', array_column(course_students($courseId), 'id')));
            flash('success', $publish ? 'Published — students can now see these marks.' : 'Unpublished — hidden from students.');
            redirect('teacher/results.php?course=' . $courseId . '&title=' . rawurlencode($title));
        }

        $type = $existing['exam_type'] ?? post('exam_type');
        $total = $existing ? (float)$existing['total_marks'] : (float)post('total_marks');
        ensure(array_key_exists($type, $types), 'Choose the assessment type.');
        ensure($total > 0 && $total <= 200, 'Total marks must be between 1 and 200.');
        $marks = $_POST['marks'] ?? [];
        ensure(is_array($marks), 'Invalid marks.');
        $students = course_students($courseId);
        $publish = (bool)post('publish');
        $changes = [];

        db_transaction(function () use ($students, $marks, $courseId, $title, $type, $total, $publish, $user, &$changes) {
            $current = array_column(db_all('SELECT * FROM results WHERE course_id = ? AND academic_session_id = ? AND title = ?',
                [$courseId, current_session_id(), $title]), null, 'student_id');
            $published = $current ? (int)reset($current)['is_published'] : 0;
            foreach ($students as $s) {
                $sid = (int)$s['id'];
                $raw = trim((string)($marks[$sid] ?? ''));
                if ($raw === '') continue;
                ensure(is_numeric($raw), 'Marks for ' . $s['name'] . ' must be a number.');
                $value = round((float)$raw, 2);
                ensure($value >= 0 && $value <= $total, 'Marks for ' . $s['name'] . ' must be between 0 and ' . num($total) . '.');
                $grade = grade_for(pct($value, $total));
                if (isset($current[$sid])) {
                    if ((float)$current[$sid]['obtained_marks'] !== $value) {
                        db_update('results', ['obtained_marks' => $value, 'grade' => $grade, 'entered_by' => $user['id'], 'updated_at' => now()], 'id = ?', [$current[$sid]['id']]);
                        $changes[] = ['student_id' => $sid, 'old' => (float)$current[$sid]['obtained_marks'], 'new' => $value];
                    }
                } else {
                    db_insert('results', ['student_id' => $sid, 'course_id' => $courseId, 'academic_session_id' => current_session_id(), 'exam_type' => $type,
                        'title' => $title, 'obtained_marks' => $value, 'total_marks' => $total, 'grade' => $grade, 'entered_by' => $user['id'],
                        'is_published' => ($publish || $published) ? 1 : 0, 'published_at' => ($publish || $published) ? now() : null,
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }
            if ($publish) {
                db_update('results', ['is_published' => 1, 'published_at' => now()], 'course_id = ? AND academic_session_id = ? AND title = ? AND is_published = 0',
                    [$courseId, current_session_id(), $title]);
            }
        });
        // Changing marks that students have already seen is recorded in detail.
        audit('results.save', 'course', $courseId, ['title' => $title, 'changed' => $changes]);
        if ($publish) {
            notify(course_student_user_ids($courseId), 'Results published: ' . $courseOptions[$courseId], $title . ' marks are now available.', 'student/results.php#course-' . $courseId);
        }
        risk_refresh(array_map('intval', array_column($students, 'id')));
        flash('success', 'Marks saved' . ($publish ? ' and published.' : '.') . ($changes ? ' ' . count($changes) . ' existing marks changed (recorded in the audit log).' : ''));
        redirect('teacher/results.php?course=' . $courseId . '&title=' . rawurlencode($title));
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect('teacher/results.php?course=' . $courseId . (post('title') !== '' ? '&title=' . rawurlencode(post('title')) : ''));
    }
}

$assessments = $courseId ? db_all(
    'SELECT title, exam_type, MAX(total_marks) AS total_marks, COUNT(*) AS entries, AVG(obtained_marks) AS average,
            MIN(is_published) AS published, MIN(created_at) AS first_at
     FROM results WHERE course_id = ? AND academic_session_id = ? GROUP BY title, exam_type ORDER BY first_at',
    [$courseId, current_session_id()]) : [];
$title = get('title');
$selected = null;
foreach ($assessments as $a) if ($a['title'] === $title) $selected = $a;
$isNew = $title !== '' && !$selected && get('new') === '1';
$students = $courseId ? course_students($courseId) : [];
$current = $selected ? array_column(db_all('SELECT student_id, obtained_marks FROM results WHERE course_id = ? AND academic_session_id = ? AND title = ?',
    [$courseId, current_session_id(), $title]), 'obtained_marks', 'student_id') : [];

layout_start('Marks & Results', ['subtitle' => $courseId ? $courseOptions[$courseId] . ' · enter marks per assessment and publish them' : 'Choose a course']);
?>
<form method="get" class="filters">
  <?= field('Course', select('course', $courseOptions, $courseId ?: null, ['class' => 'input select', 'data-autosubmit' => ''], 'Choose a course')) ?>
  <noscript><button class="btn btn-ghost">Open</button></noscript>
</form>

<?php if ($courseId): ?>
<div class="grid cols-side">
  <div class="stack">
    <?php card_start('Assessments'); ?>
      <?php if (!$assessments): ?><p class="muted">No marks entered yet.</p><?php endif; ?>
      <ul class="list">
        <?php foreach ($assessments as $a): $avgPct = pct($a['average'], $a['total_marks']); ?>
          <li>
            <div class="list-body">
              <a class="list-title" href="<?= e(url('teacher/results.php?course=' . $courseId . '&title=' . rawurlencode($a['title']))) ?>"><?= e($a['title']) ?></a>
              <span class="list-meta"><?= e($types[$a['exam_type']] ?? $a['exam_type']) ?> · out of <?= e(num($a['total_marks'])) ?> · <?= (int)$a['entries'] ?>/<?= count($students) ?> entered · avg <?= e(num($avgPct)) ?>%</span>
            </div>
            <?= (int)$a['published'] ? badge('Published', 'success') : badge('Draft', 'warning') ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php card_end(); ?>
    <?php card_start('Add assessment'); ?>
      <form method="get" class="form">
        <input type="hidden" name="course" value="<?= $courseId ?>"><input type="hidden" name="new" value="1">
        <?= field('Title', input('title', '', 'text', ['required' => true, 'maxlength' => 100, 'placeholder' => 'e.g. Quiz 3'])) ?>
        <div class="form-grid">
          <?= field('Type', select('type', $types, 'quiz', ['class' => 'input select'])) ?>
          <?= field('Out of', input('total', '10', 'number', ['min' => 1, 'max' => 200, 'step' => '0.5', 'required' => true])) ?>
        </div>
        <div class="form-actions"><button class="btn btn-secondary"><?= icon('add') ?> Enter marks</button></div>
      </form>
    <?php card_end(); ?>
  </div>

  <div>
    <?php if ($selected || $isNew):
        $total = $selected ? (float)$selected['total_marks'] : max(1, (float)get('total', '10'));
        $type = $selected['exam_type'] ?? (array_key_exists(get('type'), $types) ? get('type') : 'quiz');
    ?>
      <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="course_id" value="<?= $courseId ?>"><input type="hidden" name="title" value="<?= e($title) ?>">
        <input type="hidden" name="exam_type" value="<?= e($type) ?>"><input type="hidden" name="total_marks" value="<?= e($total) ?>">
        <div class="card-header">
          <div><h2><?= e($title) ?></h2><p class="small muted"><?= e($types[$type]) ?> · out of <?= e(num($total)) ?> · leave a field empty to skip a student</p></div>
          <?= $selected ? ((int)$selected['published'] ? badge('Published', 'success') : badge('Draft — not visible to students', 'warning')) : badge('New', 'info') ?>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Student</th><th>Registration no.</th><th class="num">Marks</th><th>Grade</th></tr></thead>
            <tbody>
            <?php foreach ($students as $s): $sid = (int)$s['id']; $value = $current[$sid] ?? null; ?>
              <tr>
                <td><?= e($s['name']) ?></td>
                <td class="mono"><?= e($s['registration_number']) ?></td>
                <td class="num"><input class="input input-sm text-right marks-input" type="number" name="marks[<?= $sid ?>]" value="<?= $value !== null ? e(num($value, 2)) : '' ?>" min="0" max="<?= e($total) ?>" step="0.25" aria-label="Marks for <?= e($s['name']) ?>"></td>
                <td><?= $value !== null ? badge(grade_for(pct($value, $total)), marks_tone(pct($value, $total))) : '<span class="muted">—</span>' ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="row between mt">
          <label class="checkbox"><input type="checkbox" name="publish" value="1" <?= $selected && (int)$selected['published'] ? 'checked disabled' : '' ?>> Publish to students when saving</label>
          <div class="row">
            <?php if ($selected): ?>
              <button class="btn btn-ghost" name="action" value="<?= (int)$selected['published'] ? 'unpublish' : 'publish' ?>" formnovalidate><?= (int)$selected['published'] ? 'Unpublish' : 'Publish now' ?></button>
            <?php endif; ?>
            <button class="btn btn-primary" name="action" value="save"><?= icon('save') ?> Save marks</button>
          </div>
        </div>
      </form>
    <?php else: ?>
      <div class="card"><?= empty_state('grading', 'Choose an assessment', 'Pick an assessment on the left to enter or edit marks, or add a new one.') ?></div>
    <?php endif; ?>
  </div>
</div>
<?php else: ?>
<div class="card"><?= empty_state('menu_book', 'Choose a course', 'Pick one of your courses above to enter marks, check them against the total and publish them to students.') ?></div>
<?php endif; ?>
<?php layout_end();
