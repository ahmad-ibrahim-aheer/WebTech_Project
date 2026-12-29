<?php
// Teacher: create assignments and give marks to the answers
require 'config.php';
allow(['teacher']);

$course = teacher_course($_GET['course_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $course) {
    if (isset($_POST['title'])) {
        query('INSERT INTO assignments (course_id, title, details, due_date) VALUES (?, ?, ?, ?)',
            [$course['id'], $_POST['title'], $_POST['details'], $_POST['due_date']]);
    } else {
        $marks = max(0, min(10, (int) $_POST['marks'])); // keep marks between 0 and 10
        query('UPDATE submissions JOIN assignments ON assignments.id = submissions.assignment_id
               SET submissions.marks = ?
               WHERE assignments.id = ? AND submissions.student_id = ? AND assignments.course_id = ?',
            [$marks, $_POST['assignment_id'], $_POST['student_id'], $course['id']]);
    }
    go("teacher_assignments.php?course_id={$course['id']}");
}

require 'header.php';
?>
<h2>Assignments</h2>
<?php require 'choose_course.php'; ?>

<?php if ($course) { ?>
    <h3>New assignment for <?= e($course['name']) ?></h3>
    <form method="post">
        <label>Title <input name="title" maxlength="100" required></label>
        <label>Details <textarea name="details" required></textarea></label>
        <label>Due date <input type="date" name="due_date" min="<?= date('Y-m-d') ?>" required></label>
        <button>Create</button>
    </form>

    <?php foreach (query('SELECT * FROM assignments WHERE course_id = ? ORDER BY id DESC', [$course['id']]) as $a) {
        $answers = query('SELECT submissions.*, users.name FROM submissions
                          JOIN users ON users.id = submissions.student_id WHERE assignment_id = ?', [$a['id']])->fetchAll();
        ?>
        <h3><?= e($a['title']) ?> (due <?= $a['due_date'] ?>)</h3>
        <table>
            <tr><th>Student</th><th>Answer</th><th>Marks out of 10</th></tr>
            <?php foreach ($answers as $row) { ?>
                <tr>
                    <td><?= e($row['name']) ?></td>
                    <td><?= nl2br(e($row['answer'])) ?></td>
                    <td>
                        <form method="post" class="inline">
                            <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                            <input type="hidden" name="student_id" value="<?= $row['student_id'] ?>">
                            <input type="number" name="marks" min="0" max="10" value="<?= $row['marks'] ?>" required>
                            <button>Save</button>
                        </form>
                    </td>
                </tr>
            <?php } ?>
            <?php if (!$answers) { ?><tr><td colspan="3">No answers yet.</td></tr><?php } ?>
        </table>
    <?php } ?>
<?php } ?>
<?php require 'footer.php'; ?>
