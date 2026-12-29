<?php
// Student: my courses and weekly timetable
require 'config.php';
allow(['student']);

$list = query("SELECT courses.*, users.name AS teacher FROM courses
               JOIN enrollments ON enrollments.course_id = courses.id
               LEFT JOIN users ON users.id = courses.teacher_id
               WHERE enrollments.student_id = ?
               ORDER BY FIELD(day, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'), time", [$user['id']])->fetchAll();

require 'header.php';
?>
<h2>My Courses and Timetable</h2>
<table>
    <tr><th>Day</th><th>Time</th><th>Course</th><th>Teacher</th><th>Room</th></tr>
    <?php foreach ($list as $c) { ?>
        <tr>
            <td><?= e($c['day']) ?></td>
            <td><?= e($c['time']) ?></td>
            <td><?= e($c['name']) ?></td>
            <td><?= e($c['teacher'] ?? 'Not assigned') ?></td>
            <td><?= e($c['room']) ?></td>
        </tr>
    <?php } ?>
</table>
<?php require 'footer.php'; ?>
