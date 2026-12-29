<?php
// Student: see assignments and submit answers
require 'config.php';
allow(['student']);

$sql = 'SELECT assignments.*, courses.name AS course, submissions.answer, submissions.marks FROM assignments
        JOIN courses ON courses.id = assignments.course_id
        JOIN enrollments ON enrollments.course_id = courses.id
        LEFT JOIN submissions ON submissions.assignment_id = assignments.id AND submissions.student_id = enrollments.student_id
        WHERE enrollments.student_id = ?';

// A student can submit until the due date, if the answer is not marked yet
function is_open($a)
{
    return $a['due_date'] >= date('Y-m-d') && $a['marks'] === null;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $a = query("$sql AND assignments.id = ?", [$user['id'], $_POST['assignment_id']])->fetch();
    if ($a && is_open($a)) {
        query('REPLACE INTO submissions (assignment_id, student_id, answer) VALUES (?, ?, ?)',
            [$a['id'], $user['id'], $_POST['answer']]);
    }
    go('student_assignments.php');
}

$list = query("$sql ORDER BY due_date DESC", [$user['id']])->fetchAll();

require 'header.php';
?>
<h2>My Assignments</h2>
<?php foreach ($list as $a) { ?>
    <div class="card">
        <b><?= e($a['course']) ?>: <?= e($a['title']) ?></b> (due <?= $a['due_date'] ?>)
        <p><?= nl2br(e($a['details'])) ?></p>
        <p>
            Status: <?= $a['answer'] === null ? 'Not submitted' : 'Submitted' ?>
            <?= $a['marks'] === null ? '' : "| Marks: {$a['marks']} / 10" ?>
        </p>
        <?php if (is_open($a)) { ?>
            <form method="post">
                <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                <label>Your answer (or a link to your file) <textarea name="answer" required><?= e($a['answer']) ?></textarea></label>
                <button>Submit</button>
            </form>
        <?php } ?>
    </div>
<?php } ?>
<?php require 'footer.php'; ?>
