<?php
/**
 * Serves a profile photo: avatar.php?u={user id}&v={version}.
 * Photos live outside the web root; this checks the viewer may see the photo before streaming it.
 */
require __DIR__ . '/../app/bootstrap.php';
$viewer = require_login();

$userId = get_int('u');
$photo = avatar_photos()[$userId] ?? null;
if (!$photo || !can_view_avatar($viewer, $userId, $photo['role'])) {
    http_response_code(404);
    exit;
}

$root = realpath(STORAGE_PATH . '/uploads/avatars');
$file = realpath(STORAGE_PATH . '/uploads/' . $photo['path']);
if (!$root || !$file || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
    http_response_code(404);
    exit;
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}

// The URL carries a version, so the browser may keep the photo; a new upload gets a new URL.
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=2592000, immutable');
header("Content-Security-Policy: default-src 'none'; sandbox");
header_remove('Pragma');
header_remove('Expires');
readfile($file);
