<?php
// This file is included at the top of every page.

date_default_timezone_set('Asia/Karachi');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_start();

// Connect to the database (default XAMPP username and password)
$db = new PDO('mysql:host=127.0.0.1;dbname=smart_campus;charset=utf8mb4', 'root', '');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$user = $_SESSION['user'] ?? null; // the logged in user

// Run an SQL query. The ? marks in $sql are filled from $values.
function query($sql, $values = [])
{
    global $db;
    $result = $db->prepare($sql);
    $result->execute($values);
    return $result;
}

// Make text safe to print in HTML
function e($text)
{
    return htmlspecialchars((string) $text);
}

// Go to another page and stop
function go($page)
{
    header("Location: $page");
    exit;
}

// Allow only the given roles to open the page
function allow($roles)
{
    global $user;
    if (!$user || !in_array($user['role'], $roles)) {
        go('index.php');
    }
}

// Courses of the logged in teacher
function teacher_courses()
{
    global $user;
    return query('SELECT * FROM courses WHERE teacher_id = ? ORDER BY name', [$user['id']])->fetchAll();
}

// Get one course, only if it belongs to the logged in teacher
function teacher_course($id)
{
    global $user;
    return query('SELECT * FROM courses WHERE id = ? AND teacher_id = ?', [$id, $user['id']])->fetch();
}

// Students of one course
function course_students($course_id)
{
    return query('SELECT users.id, users.name FROM users
                  JOIN enrollments ON enrollments.student_id = users.id
                  WHERE enrollments.course_id = ? ORDER BY users.name', [$course_id])->fetchAll();
}

function grade($total)
{
    if ($total >= 80) return 'A';
    if ($total >= 70) return 'B';
    if ($total >= 60) return 'C';
    if ($total >= 50) return 'D';
    return 'F';
}
