<?php
// Admin: add, edit and delete courses, and enroll students
require 'config.php';
allow(['admin']);

$edit = query('SELECT * FROM courses WHERE id = ?', [$_GET['edit'] ?? 0])->fetch();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['delete'])) {
        query('DELETE FROM courses WHERE id = ?', [$_POST['delete']]);
    } elseif (isset($_POST['enroll'])) {
        query('INSERT IGNORE INTO enrollments VALUES (?, ?)', [$_POST['student_id'], $_POST['course_id']]);
    } elseif (isset($_POST['remove'])) {
        query('DELETE FROM enrollments WHERE student_id = ? AND course_id = ?', [$_POST['student_id'], $_POST['course_id']]);
    } else {
        $values = [$_POST['name'], $_POST['teacher_id'], $_POST['day'], $_POST['time'], $_POST['room']];
        if ($edit) {
            $values[] = $edit['id'];
            query('UPDATE courses SET name = ?, teacher_id = ?, day = ?, time = ?, room = ? WHERE id = ?', $values);
        } else {
            query('INSERT INTO courses (name, teacher_id, day, time, room) VALUES (?, ?, ?, ?, ?)', $values);
        }
    }
    go('admin_courses.php');
}

$courses = query('SELECT courses.*, users.name AS teacher FROM courses
                  LEFT JOIN users ON users.id = courses.teacher_id ORDER BY courses.name')->fetchAll();
$teachers = query("SELECT * FROM users WHERE role = 'teacher' ORDER BY name")->fetchAll();
$students = query("SELECT * FROM users WHERE role = 'student' ORDER BY name")->fetchAll();
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

require 'header.php';
?>
<h2><?= $edit ? 'Edit' : 'Add' ?> course</h2>
<form method="post">
    <label>Course name <input name="name" maxlength="100" value="<?= e($edit['name'] ?? '') ?>" required></label>
    <label>Teacher
        <select name="teacher_id" required>
            <?php foreach ($teachers as $t) { ?>
                <option value="<?= $t['id'] ?>" <?= $edit && $edit['teacher_id'] == $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
            <?php } ?>
        </select>
    </label>
    <label>Day
        <select name="day">
            <?php foreach ($days as $day) { ?>
                <option <?= $edit && $edit['day'] == $day ? 'selected' : '' ?>><?= $day ?></option>
            <?php } ?>
        </select>
    </label>
    <label>Time <input name="time" maxlength="20" placeholder="09:00 - 10:30" value="<?= e($edit['time'] ?? '') ?>" required></label>
    <label>Room <input name="room" maxlength="30" value="<?= e($edit['room'] ?? '') ?>" required></label>
    <button>Save</button>
</form>

<h2>Enroll a student</h2>
<form method="post">
    <label>Student
        <select name="student_id" required>
            <?php foreach ($students as $s) { ?><option value="<?= $s['id'] ?>"><?= e($s['name']) ?></option><?php } ?>
        </select>
    </label>
    <label>Course
        <select name="course_id" required>
            <?php foreach ($courses as $c) { ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php } ?>
        </select>
    </label>
    <button name="enroll">Enroll</button>
    <button name="remove">Remove</button>
</form>

<h2>All courses</h2>
<table>
    <tr><th>Course</th><th>Teacher</th><th>Class</th><th>Students</th><th>Action</th></tr>
    <?php foreach ($courses as $c) { ?>
        <tr>
            <td><?= e($c['name']) ?></td>
            <td><?= e($c['teacher'] ?? 'Not assigned') ?></td>
            <td><?= e($c['day'] . ', ' . $c['time'] . ', ' . $c['room']) ?></td>
            <td><?= e(implode(', ', array_column(course_students($c['id']), 'name'))) ?></td>
            <td>
                <a href="admin_courses.php?edit=<?= $c['id'] ?>">Edit</a>
                <form method="post" class="inline delete"><button name="delete" value="<?= $c['id'] ?>">Delete</button></form>
            </td>
        </tr>
    <?php } ?>
</table>
<?php require 'footer.php'; ?>
