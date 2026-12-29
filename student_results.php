<?php
// Student: my results
require 'config.php';
allow(['student']);

$list = query('SELECT results.*, courses.name FROM results
               JOIN courses ON courses.id = results.course_id WHERE student_id = ?', [$user['id']])->fetchAll();

require 'header.php';
?>
<h2>My Results</h2>
<table>
    <tr><th>Course</th><th>Sessional (20)</th><th>Midterm (30)</th><th>Final (50)</th><th>Total</th><th>Grade</th></tr>
    <?php foreach ($list as $r) {
        $total = $r['sessional'] + $r['midterm'] + $r['final'];
        ?>
        <tr>
            <td><?= e($r['name']) ?></td>
            <td><?= $r['sessional'] ?></td>
            <td><?= $r['midterm'] ?></td>
            <td><?= $r['final'] ?></td>
            <td><?= $total ?></td>
            <td><?= grade($total) ?></td>
        </tr>
    <?php } ?>
</table>
<?php require 'footer.php'; ?>
