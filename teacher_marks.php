<?php
// Teacher: enter exam marks of one course
require 'config.php';
allow(['teacher']);

$course = teacher_course($_GET['course_id'] ?? 0);
$parts = ['sessional' => 20, 'midterm' => 30, 'final' => 50]; // maximum marks

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $course) {
    foreach (course_students($course['id']) as $s) {
        $values = [$s['id'], $course['id']];
        foreach ($parts as $part => $max) {
            $mark = $_POST[$part][$s['id']] ?? '';
            if ($mark === '') {
                continue 2; // a box is empty, so skip this student
            }
            $values[] = max(0, min($max, (int) $mark));
        }
        query('REPLACE INTO results (student_id, course_id, sessional, midterm, final) VALUES (?, ?, ?, ?, ?)', $values);
    }
    go("teacher_marks.php?course_id={$course['id']}&saved=1");
}

require 'header.php';
?>
<h2>Marks</h2>
<?php require 'choose_course.php'; ?>
<?php if (isset($_GET['saved'])) { ?><p class="success">Marks saved.</p><?php } ?>

<?php if ($course) { ?>
    <form method="post">
        <p>Fill all three boxes of a student. Students with an empty box are not saved.</p>
        <table>
            <tr><th>Student</th><th>Sessional (20)</th><th>Midterm (30)</th><th>Final (50)</th></tr>
            <?php foreach (course_students($course['id']) as $s) {
                $old = query('SELECT * FROM results WHERE student_id = ? AND course_id = ?', [$s['id'], $course['id']])->fetch();
                ?>
                <tr>
                    <td><?= e($s['name']) ?></td>
                    <?php foreach ($parts as $part => $max) { ?>
                        <td><input type="number" name="<?= $part ?>[<?= $s['id'] ?>]" min="0" max="<?= $max ?>" value="<?= $old[$part] ?? '' ?>"></td>
                    <?php } ?>
                </tr>
            <?php } ?>
        </table>
        <button>Save marks</button>
    </form>
<?php } ?>
<?php require 'footer.php'; ?>
