<?php
// Menu links for each role
$menu = [
    'admin' => [
        'dashboard.php' => 'Dashboard',
        'admin_users.php?role=student' => 'Students',
        'admin_users.php?role=teacher' => 'Teachers',
        'admin_courses.php' => 'Courses',
        'admin_requests.php' => 'Requests',
        'support.php' => 'Student Support',
        'announcements.php' => 'Announcements',
    ],
    'teacher' => [
        'dashboard.php' => 'Dashboard',
        'teacher_attendance.php' => 'Attendance',
        'teacher_assignments.php' => 'Assignments',
        'teacher_marks.php' => 'Marks',
        'support.php' => 'Student Support',
        'announcements.php' => 'Announcements',
    ],
    'student' => [
        'dashboard.php' => 'Dashboard',
        'student_courses.php' => 'Courses & Timetable',
        'student_attendance.php' => 'Attendance',
        'student_assignments.php' => 'Assignments',
        'student_results.php' => 'Results',
        'student_requests.php' => 'Requests',
        'announcements.php' => 'Announcements',
        'student_assistant.php' => 'AI Assistant',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Smart Campus</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header>
    <h1>Smart Campus</h1>
    <?php if ($user) { ?>
        <p><?= e($user['name']) ?> (<?= e($user['role']) ?>) | <a href="logout.php">Logout</a></p>
    <?php } ?>
</header>
<?php if ($user) { ?>
    <nav>
        <?php foreach ($menu[$user['role']] as $link => $text) { ?>
            <a href="<?= e($link) ?>"><?= e($text) ?></a>
        <?php } ?>
    </nav>
<?php } ?>
<main>
