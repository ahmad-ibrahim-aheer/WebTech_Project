<?php
// First page after login. Each role sees different numbers.
require 'config.php';
allow(['admin', 'teacher', 'student']);

$id = $user['id'];
if ($user['role'] == 'admin') {
    $boxes = [
        'Students' => query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn(),
        'Teachers' => query("SELECT COUNT(*) FROM users WHERE role = 'teacher'")->fetchColumn(),
        'Courses' => query('SELECT COUNT(*) FROM courses')->fetchColumn(),
        'Pending requests' => query("SELECT COUNT(*) FROM requests WHERE status = 'Pending'")->fetchColumn(),
    ];
} elseif ($user['role'] == 'teacher') {
    $boxes = [
        'My courses' => count(teacher_courses()),
        'Answers to mark' => query('SELECT COUNT(*) FROM submissions
            JOIN assignments ON assignments.id = submissions.assignment_id
            JOIN courses ON courses.id = assignments.course_id
            WHERE courses.teacher_id = ? AND submissions.marks IS NULL', [$id])->fetchColumn(),
    ];
} else {
    $boxes = [
        'My courses' => query('SELECT COUNT(*) FROM enrollments WHERE student_id = ?', [$id])->fetchColumn(),
        'Assignments to submit' => query('SELECT COUNT(*) FROM assignments
            JOIN enrollments ON enrollments.course_id = assignments.course_id
            WHERE enrollments.student_id = ? AND assignments.due_date >= CURDATE()
            AND assignments.id NOT IN (SELECT assignment_id FROM submissions WHERE student_id = ?)', [$id, $id])->fetchColumn(),
        'Pending requests' => query("SELECT COUNT(*) FROM requests WHERE student_id = ? AND status = 'Pending'", [$id])->fetchColumn(),
    ];
}
$news = query('SELECT * FROM announcements ORDER BY id DESC LIMIT 3')->fetchAll();

require 'header.php';
?>
<h2>Welcome, <?= e($user['name']) ?></h2>
<div class="boxes">
    <?php foreach ($boxes as $title => $number) { ?>
        <div class="box"><b><?= $number ?></b><?= $title ?></div>
    <?php } ?>
</div>

<h3>Latest announcements</h3>
<?php foreach ($news as $item) { ?>
    <p><b><?= e($item['type']) ?>: <?= e($item['title']) ?></b><br><?= e($item['message']) ?></p>
<?php } ?>
<?php require 'footer.php'; ?>
