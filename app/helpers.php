<?php
/**
 * General-purpose helpers: configuration, escaping, URLs, input, dates,
 * flash messages, CSRF tokens, uploads and pagination.
 */

class ValidationError extends RuntimeException {}

function config(string $key, $default = null)
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/** Escape a value for HTML output. Use for every piece of dynamic text. */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ---------------------------------------------------------------- URLs */

function base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $configured = config('base_url');
    if ($configured !== null) {
        return $base = rtrim($configured, '/');
    }
    $public = str_replace('\\', '/', (string)realpath(PUBLIC_PATH));
    $script = str_replace('\\', '/', (string)realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $relDir = '';
    if ($script !== '' && stripos($script, $public) === 0) {
        $relDir = str_replace('\\', '/', substr(dirname($script), strlen($public)));
    }
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if ($relDir !== '' && substr($dir, -strlen($relDir)) === $relDir) {
        $dir = substr($dir, 0, -strlen($relDir));
    }
    return $base = rtrim($dir, '/');
}

function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = PUBLIC_PATH . '/assets/' . $path;
    return url('assets/' . $path) . '?v=' . (is_file($file) ? filemtime($file) : '1');
}

/** Current request path relative to the public folder, e.g. "student/dashboard.php". */
function current_path(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = base_url();
    if ($base !== '' && stripos($path, $base) === 0) {
        $path = substr($path, strlen($base));
    }
    $path = ltrim($path, '/');
    return $path === '' ? 'index.php' : $path;
}

function redirect(string $path): void
{
    $target = preg_match('~^https?://~i', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

/** Redirect to the page the request came from (same site only). */
function redirect_back(string $fallback = 'index.php'): void
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($ref !== '' && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
        header('Location: ' . $ref);
        exit;
    }
    redirect($fallback);
}

/** Only allow local, relative "next" targets so login cannot be used as an open redirect. */
function safe_next(?string $next): ?string
{
    if (!is_string($next) || $next === '' || str_starts_with($next, '//') || preg_match('~^[a-z][a-z0-9+.-]*:~i', $next)) {
        return null;
    }
    return ltrim($next, '/');
}

/* --------------------------------------------------------------- Input */

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function get(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function get_int(string $key, int $default = 0): int
{
    $value = $_GET[$key] ?? null;
    return (is_string($value) && ctype_digit($value)) ? (int)$value : $default;
}

function post_int(string $key, int $default = 0): int
{
    $value = $_POST[$key] ?? null;
    return (is_string($value) && ctype_digit($value)) ? (int)$value : $default;
}

/** Throw a ValidationError when a condition fails. */
function ensure(bool $condition, string $message): void
{
    if (!$condition) {
        throw new ValidationError($message);
    }
}

/** Returns a message when a new password is too weak, or null when it is acceptable. */
function password_problem(string $password, string $confirm): ?string
{
    if (strlen($password) < 8) return 'Passwords must be at least 8 characters long.';
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) return 'Use at least one letter and one number.';
    if ($password !== $confirm) return 'The two passwords do not match.';
    return null;
}

function valid_date(string $value): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

function valid_time(string $value): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value);
}

/* --------------------------------------------------------------- Dates */

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function fmt_date(?string $value, string $format = 'd M Y'): string
{
    return $value ? date($format, strtotime($value)) : '—';
}

function fmt_datetime(?string $value): string
{
    return $value ? date('d M Y, g:i A', strtotime($value)) : '—';
}

function fmt_time(?string $value): string
{
    if (!$value) {
        return '';
    }
    // Accepts a time ("14:30", "14:30:00") or a full date-time ("2026-12-16 14:30:00").
    $ts = strlen($value) > 8 ? strtotime($value) : strtotime('2000-01-01 ' . $value);
    return $ts === false ? '' : date('g:i A', $ts);
}

function day_name(int $day, bool $short = false): string
{
    $days = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $name = $days[$day] ?? '';
    return $short ? substr($name, 0, 3) : $name;
}

function time_ago(?string $value): string
{
    if (!$value) {
        return '';
    }
    $diff = time() - strtotime($value);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' h ago';
    if ($diff < 86400 * 7) return floor($diff / 86400) . ' d ago';
    return fmt_date($value);
}

/** "Due in 3 days", "Due today", "Overdue by 2 days". */
function deadline_label(string $deadline): string
{
    $seconds = strtotime($deadline) - time();
    $days = (int)floor(abs($seconds) / 86400);
    $hours = (int)floor(abs($seconds) / 3600);
    if ($seconds >= 0) {
        if ($hours < 24) return 'Due in ' . max(1, $hours) . ' h';
        return 'Due in ' . $days . ' day' . ($days === 1 ? '' : 's');
    }
    if ($hours < 24) return 'Overdue by ' . max(1, $hours) . ' h';
    return 'Overdue by ' . $days . ' day' . ($days === 1 ? '' : 's');
}

/* ------------------------------------------------------ Numbers/grades */

function pct($part, $whole, int $decimals = 1): float
{
    return (float)$whole > 0 ? round((float)$part / (float)$whole * 100, $decimals) : 0.0;
}

function grade_for(float $percent): string
{
    return match (true) {
        $percent >= 85 => 'A',
        $percent >= 80 => 'B+',
        $percent >= 75 => 'B',
        $percent >= 70 => 'C+',
        $percent >= 65 => 'C',
        $percent >= 50 => 'D',
        default => 'F',
    };
}

function grade_points(string $grade): float
{
    return ['A' => 4.0, 'B+' => 3.5, 'B' => 3.0, 'C+' => 2.5, 'C' => 2.0, 'D' => 1.0, 'F' => 0.0][$grade] ?? 0.0;
}

function format_bytes(int $bytes): string
{
    return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : round($bytes / 1024) . ' KB';
}

function num($value, int $decimals = 1): string
{
    $value = (float)$value;
    return floor($value) == $value ? (string)(int)$value : number_format($value, $decimals);
}

function initials(string $name): string
{
    $name = preg_replace('/^(Dr\.|Mr\.|Ms\.|Mrs\.|Prof\.)\s+/i', '', trim($name));
    $parts = preg_split('/\s+/', $name);
    $first = mb_substr($parts[0] ?? '', 0, 1);
    $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last);
}

function first_name(string $name): string
{
    $name = preg_replace('/^(Dr\.|Mr\.|Ms\.|Mrs\.|Prof\.)\s+/i', '', trim($name));
    return explode(' ', $name)[0];
}

/* ------------------------------------------------------ Flash and CSRF */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf($token): bool
{
    return is_string($token) && hash_equals(csrf_token(), $token);
}

/* -------------------------------------------------------------- Output */

function send_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; "
        . "style-src 'self' 'unsafe-inline'; font-src 'self'; "
        . "script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
}

function json_response($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
}

/**
 * Render a small, safe subset of Markdown (bold, bullet and numbered lists,
 * headings) produced by the AI assistant. The text is escaped first.
 */
function render_rich_text(string $text): string
{
    $html = '';
    $list = null;
    foreach (preg_split('/\R/', trim($text)) as $line) {
        $line = rtrim($line);
        $escaped = e($line);
        $escaped = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $escaped);
        $escaped = preg_replace('/`([^`]+)`/', '<code>$1</code>', $escaped);
        if (preg_match('/^\s*[-*•]\s+(.*)$/u', $escaped, $m)) {
            if ($list !== 'ul') { $html .= $list ? "</$list>" : ''; $html .= '<ul>'; $list = 'ul'; }
            $html .= '<li>' . $m[1] . '</li>';
            continue;
        }
        if (preg_match('/^\s*\d+[.)]\s+(.*)$/', $escaped, $m)) {
            if ($list !== 'ol') { $html .= $list ? "</$list>" : ''; $html .= '<ol>'; $list = 'ol'; }
            $html .= '<li>' . $m[1] . '</li>';
            continue;
        }
        if ($list) { $html .= "</$list>"; $list = null; }
        if ($line === '') continue;
        if (preg_match('/^#{1,4}\s+(.*)$/', $escaped, $m)) {
            $html .= '<h4>' . $m[1] . '</h4>';
        } else {
            $html .= '<p>' . $escaped . '</p>';
        }
    }
    if ($list) $html .= "</$list>";
    return $html;
}

/* ------------------------------------------------------------- Uploads */

/**
 * Validate and store an uploaded file outside the public folder.
 * Returns ['path' => relative storage path, 'name' => original name] or null when no file was sent.
 */
function store_upload(string $field, string $folder, bool $required = false): ?array
{
    $file = $_FILES[$field] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        ensure(!$required, 'Please choose a file to upload.');
        return null;
    }
    ensure(is_array($file['name']) === false, 'Upload one file at a time.');
    ensure($file['error'] === UPLOAD_ERR_OK, match ($file['error']) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is too large.',
        UPLOAD_ERR_PARTIAL => 'The upload did not finish. Please try again.',
        default => 'The file could not be uploaded.',
    });
    $max = (int)config('uploads.max_bytes');
    ensure($file['size'] > 0 && $file['size'] <= $max, 'Files must be between 1 byte and ' . format_bytes($max) . '.');

    $original = basename(str_replace('\\', '/', $file['name']));
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $allowed = config('uploads.extensions');
    ensure(in_array($ext, $allowed, true), 'Allowed file types: ' . implode(', ', $allowed) . '.');

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
    $mimeOk = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'txt' => ['text/plain'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
    ];
    if (isset($mimeOk[$ext])) {
        ensure(in_array($mime, $mimeOk[$ext], true), 'The file content does not match its .' . $ext . ' extension.');
    } else {
        // Office documents are ZIP containers (docx/pptx/xlsx) or OLE files (doc/ppt/xls).
        ensure(in_array($mime, ['application/zip', 'application/octet-stream', 'application/msword',
            'application/vnd.ms-excel', 'application/vnd.ms-powerpoint', 'application/CDFV2', 'application/x-ole-storage',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], true),
            'The file content does not match its .' . $ext . ' extension.');
    }

    $dir = STORAGE_PATH . '/uploads/' . $folder;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    ensure(move_uploaded_file($file['tmp_name'], $dir . '/' . $stored), 'The file could not be saved.');
    return ['path' => $folder . '/' . $stored, 'name' => mb_substr($original, 0, 200)];
}

/* ------------------------------------------------------ Profile photos */

/**
 * Validates an uploaded profile photo and stores it under storage/uploads/avatars.
 * With the GD extension the photo is centre-cropped and re-encoded as a 256 × 256 JPEG, which also
 * strips camera metadata such as GPS location. Returns the relative storage path.
 */
function store_avatar(string $field): string
{
    $file = $_FILES[$field] ?? null;
    ensure($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE, 'Choose a photo to upload.');
    ensure(!is_array($file['name']), 'Upload one photo at a time.');
    ensure($file['error'] === UPLOAD_ERR_OK, in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        ? 'The photo is too large.' : 'The photo could not be uploaded. Please try again.');
    $max = (int)config('uploads.avatar_max_bytes', 2 * 1024 * 1024);
    ensure($file['size'] > 0 && $file['size'] <= $max, 'Photos must be smaller than ' . format_bytes($max) . '.');

    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
    ensure(isset($types[$mime]), 'Use a JPG, PNG or WebP image.');
    $size = @getimagesize($file['tmp_name']);
    ensure($size !== false && $size[0] >= 64 && $size[1] >= 64, 'The image could not be read, or it is smaller than 64 × 64 pixels.');
    ensure($size[0] <= 4000 && $size[1] <= 4000, 'Use an image no larger than 4000 × 4000 pixels.');

    $dir = STORAGE_PATH . '/uploads/avatars';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $name = bin2hex(random_bytes(16));

    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
        $src = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
        ensure($src !== false, 'The image could not be read. Try another photo.');
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $out = imagecreatetruecolor(256, 256);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // transparent PNGs get a white background
        imagecopyresampled($out, $src, 0, 0, (int)(($w - $side) / 2), (int)(($h - $side) / 2), 256, 256, $side, $side);
        $ok = imagejpeg($out, $dir . '/' . $name . '.jpg', 88);
        imagedestroy($src);
        imagedestroy($out);
        ensure($ok, 'The photo could not be saved.');
        return 'avatars/' . $name . '.jpg';
    }

    // Without GD the validated original is kept; the browser crops it to a circle.
    $stored = $name . '.' . $types[$mime];
    ensure(move_uploaded_file($file['tmp_name'], $dir . '/' . $stored), 'The photo could not be saved.');
    return 'avatars/' . $stored;
}

/** Removes a stored profile photo file. Only paths inside storage/uploads/avatars are touched. */
function delete_avatar_file(?string $path): void
{
    if (!$path || !preg_match('~^avatars/[a-f0-9]{32}\.(jpg|png|webp)$~', $path)) {
        return;
    }
    $file = STORAGE_PATH . '/uploads/' . $path;
    if (is_file($file)) {
        unlink($file);
    }
}

/** User id => ['path' => ..., 'role' => ...] for every user with a photo. Loaded once per request. */
function avatar_photos(): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        try {
            foreach (db_all('SELECT u.id, u.avatar_path, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.avatar_path IS NOT NULL') as $row) {
                $map[(int)$row['id']] = ['path' => $row['avatar_path'], 'role' => $row['role']];
            }
        } catch (Throwable $e) {
            // column not added yet
        }
    }
    return $map;
}

/** users.id for a students.id, for lists that only carry the student id. Only students with a photo are loaded. */
function student_user_id(int $studentId): ?int
{
    static $map = null;
    if ($map === null) {
        $map = [];
        try {
            foreach (db_all('SELECT s.id, s.user_id FROM students s JOIN users u ON u.id = s.user_id WHERE u.avatar_path IS NOT NULL') as $row) {
                $map[(int)$row['id']] = (int)$row['user_id'];
            }
        } catch (Throwable $e) {
            // column not added yet
        }
    }
    return $map[$studentId] ?? null;
}

/** Students see their own photo and staff photos; teachers and admins see everyone's. */
function can_view_avatar(?array $viewer, int $ownerId, string $ownerRole): bool
{
    if (!$viewer) {
        return false;
    }
    return (int)$viewer['id'] === $ownerId || in_array($viewer['role'], ['teacher', 'admin'], true) || in_array($ownerRole, ['teacher', 'admin'], true);
}

/* ---------------------------------------------------------- Pagination */

function paginate(int $total, int $perPage = 20): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, get_int('page', 1)), $pages);
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'limit' => $perPage, 'total' => $total];
}

function query_with(array $changes): string
{
    $query = array_merge($_GET, $changes);
    $query = array_filter($query, fn($v) => $v !== null && $v !== '');
    return $query ? '?' . http_build_query($query) : '?';
}

function pagination_links(array $p): string
{
    if ($p['total'] <= 0) {
        return '';
    }
    $from = $p['offset'] + 1;
    $to = min($p['offset'] + $p['limit'], $p['total']);
    $html = '<nav class="pagination" aria-label="Pagination"><span class="pagination-info">Showing <strong>' . $from . '–' . $to
        . '</strong> of <strong>' . $p['total'] . '</strong></span>';
    if ($p['pages'] > 1) {
        $page = $p['page'];
        $pages = $p['pages'];
        $link = function (int $n, string $content, string $label, bool $enabled, bool $current = false): string {
            if ($current) {
                return '<span class="page-btn is-current" aria-current="page">' . $content . '</span>';
            }
            if (!$enabled) {
                return '<span class="page-btn is-disabled" aria-hidden="true">' . $content . '</span>';
            }
            return '<a class="page-btn" href="' . e(query_with(['page' => $n])) . '" aria-label="' . e($label) . '">' . $content . '</a>';
        };
        $html .= '<div class="pagination-links">' . $link($page - 1, icon('chevron_left'), 'Previous page', $page > 1);
        $last = 0;
        for ($i = 1; $i <= $pages; $i++) {
            $show = $i === 1 || $i === $pages || abs($i - $page) <= 1 || ($page <= 3 && $i <= 4) || ($page >= $pages - 2 && $i >= $pages - 3);
            if (!$show) {
                continue;
            }
            if ($last && $i > $last + 1) {
                $html .= '<span class="page-gap" aria-hidden="true">…</span>';
            }
            $html .= $link($i, (string)$i, 'Page ' . $i, true, $i === $page);
            $last = $i;
        }
        $html .= $link($page + 1, icon('chevron_right'), 'Next page', $page < $pages) . '</div>';
    }
    return $html . '</nav>';
}

/* ----------------------------------------------------------------- CSV */

/** Sends rows as a CSV download. Cells that start like a formula are prefixed so spreadsheets show them as text. */
function send_csv(string $filename, array $header, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^\w.-]+/', '_', $filename) . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows non-ASCII characters correctly
    $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
    fputcsv($out, $header);
    foreach ($rows as $row) {
        fputcsv($out, array_map($safe, array_values($row)));
    }
    fclose($out);
    exit;
}
