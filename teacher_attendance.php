<?php
// Teacher: mark attendance of one course on one date
require 'config.php';
allow(['teacher']);

$course = teacher_course($_GET['course_id'] ?? 0);
$date = $_GET['date'] ?? date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $course) {
    foreach (course_students($course['id']) as $s) {
        // REPLACE adds a new row, or changes the old one if it is already there
        query('REPLACE INTO attendance VALUES (?, ?, ?, ?)',
            [$s['id'], $course['id'], $date, $_POST['status'][$s['id']] ?? 'Absent']);
    }
    go("teacher_attendance.php?course_id={$course['id']}&date=" . urlencode($date) . '&saved=1');
}

require 'header.php';
?>
<h2>Attendance</h2>
<?php require 'choose_course.php'; ?>
<?php if (isset($_GET['saved'])) { ?><p class="success">Attendance saved.</p><?php } ?>

<?php if ($course) {
    $old = query('SELECT student_id, status FROM attendance WHERE course_id = ? AND date = ?',
        [$course['id'], $date])->fetchAll(PDO::FETCH_KEY_PAIR);
    ?>
    <form method="post">
        <table>
            <tr><th>Student</th><th>Status</th></tr>
            <?php foreach (course_students($course['id']) as $s) { ?>
                <tr>
                    <td><?= e($s['name']) ?></td>
                    <td>
                        <select name="status[<?= $s['id'] ?>]">
                            <option>Present</option>
                            <option <?= ($old[$s['id']] ?? '') == 'Absent' ? 'selected' : '' ?>>Absent</option>
                        </select>
                    </td>
                </tr>
            <?php } ?>
        </table>
        <button>Save attendance</button>
    </form>
<?php } ?>
<?php require 'footer.php'; ?>
