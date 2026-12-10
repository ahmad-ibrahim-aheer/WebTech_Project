<?php
/**
 * Streams uploaded files. Uploads live outside the web root, so every file
 * goes through this script and its permission check.
 */
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$id = get_int('id');

$file = match (get('type')) {
    // Assignment brief: enrolled students, the course teacher, admins.
    'assignment' => (function () use ($user, $id) {
        $a = db_one('SELECT * FROM assignments WHERE id = ?', [$id]);
        if (!$a || !$a['attachment_path']) return null;
        $ok = match ($user['role']) {
            'admin' => true,
            'teacher' => teacher_teaches((int)$user['teacher']['id'], (int)$a['course_id']),
            'student' => student_enrolled((int)$user['student']['id'], (int)$a['course_id']),
            default => false,
        };
        return $ok ? [$a['attachment_path'], $a['attachment_name']] : false;
    })(),
    // Submission: its student, the course teacher, admins.
    'submission' => (function () use ($user, $id) {
        $s = db_one('SELECT s.*, a.course_id FROM assignment_submissions s JOIN assignments a ON a.id = s.assignment_id WHERE s.id = ?', [$id]);
        if (!$s || !$s['file_path']) return null;
        $ok = match ($user['role']) {
            'admin' => true,
            'teacher' => teacher_teaches((int)$user['teacher']['id'], (int)$s['course_id']),
            'student' => (int)$s['student_id'] === (int)$user['student']['id'],
            default => false,
        };
        return $ok ? [$s['file_path'], $s['original_name']] : false;
    })(),
    // Request attachment: its student and admins.
    'request' => (function () use ($user, $id) {
        $r = db_one('SELECT * FROM requests WHERE id = ?', [$id]);
        if (!$r || !$r['attachment_path']) return null;
        $ok = $user['role'] === 'admin' || ($user['role'] === 'student' && (int)$r['student_id'] === (int)$user['student']['id']);
        return $ok ? [$r['attachment_path'], $r['attachment_name']] : false;
    })(),
    default => null,
};

if ($file === false) {
    deny_access('You do not have access to this file.');
}
$path = $file ? realpath(STORAGE_PATH . '/uploads/' . $file[0]) : false;
$root = realpath(STORAGE_PATH . '/uploads');
if (!$path || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
    http_response_code(404);
    render_error_page(404, 'File not found', 'This file is no longer available.');
}

$name = preg_replace('/[^\w.\- ]+/u', '_', (string)($file[1] ?: basename($path)));
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
$inline = in_array($mime, ['application/pdf', 'image/png', 'image/jpeg'], true);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode((string)$file[1]));
header('Cache-Control: private, no-store');
readfile($path);
