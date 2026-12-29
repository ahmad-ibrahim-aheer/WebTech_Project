<?php
// Admin and teacher: students who may need extra help
require 'config.php';
require 'ai.php';
allow(['admin', 'teacher']);

$students = query("SELECT * FROM users WHERE role = 'student' ORDER BY name")->fetchAll();

require 'header.php';
?>
<h2>Students Who May Need Support</h2>
<p>A student is listed if attendance is below 75% or marks are below 50.</p>
<table>
    <tr><th>Student</th><th>Course</th><th>Attendance</th><th>Marks</th><th>Advice</th></tr>
    <?php foreach ($students as $s) {
        foreach (analyse_student($s['id']) as $c) {
            // A teacher sees only their own courses
            $my_course = $user['role'] == 'admin' || $c['teacher_id'] == $user['id'];
            if ($c['needs_support'] && $my_course) { ?>
                <tr>
                    <td><?= e($s['name']) ?></td>
                    <td><?= e($c['name']) ?></td>
                    <td><?= $c['attendance'] === null ? '-' : $c['attendance'] . '%' ?></td>
                    <td><?= $c['total'] ?? '-' ?></td>
                    <td><?= $c['advice'] ?></td>
                </tr>
            <?php }
        }
    } ?>
</table>
<?php require 'footer.php'; ?>
