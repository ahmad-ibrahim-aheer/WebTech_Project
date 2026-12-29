<?php
// Student: my attendance
require 'config.php';
require 'ai.php';
allow(['student']);

$list = query('SELECT attendance.*, courses.name FROM attendance
               JOIN courses ON courses.id = attendance.course_id
               WHERE student_id = ? ORDER BY date DESC', [$user['id']])->fetchAll();

require 'header.php';
?>
<h2>My Attendance</h2>
<table>
    <tr><th>Course</th><th>Attendance</th></tr>
    <?php foreach (analyse_student($user['id']) as $c) { ?>
        <tr><td><?= e($c['name']) ?></td><td><?= $c['attendance'] === null ? 'No classes yet' : $c['attendance'] . '%' ?></td></tr>
    <?php } ?>
</table>

<h3>All classes</h3>
<table>
    <tr><th>Date</th><th>Course</th><th>Status</th></tr>
    <?php foreach ($list as $row) { ?>
        <tr><td><?= $row['date'] ?></td><td><?= e($row['name']) ?></td><td><?= $row['status'] ?></td></tr>
    <?php } ?>
</table>
<?php require 'footer.php'; ?>
