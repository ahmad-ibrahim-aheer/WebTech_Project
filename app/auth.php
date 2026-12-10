<?php
/**
 * Authentication (who you are) and authorization (what you may do).
 * Identity always comes from the server-side session, never from request input.
 */

function start_secure_session(): void
{
    $dir = STORAGE_PATH . '/sessions';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    ini_set('session.save_path', $dir);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)(60 * 60 * 24 * 14));
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('campusone_sid');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();

    $timeout = !empty($_SESSION['remember']) ? 60 * 60 * 24 * 14 : (int)config('session_timeout', 1800);
    if (!empty($_SESSION['uid']) && isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > $timeout) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('info', 'Your session expired. Please sign in again.');
    }
    $_SESSION['last_seen'] = time();
}

/** The signed-in user with role and student/teacher profile, or null. */
function current_user(): ?array
{
    static $cache = [];
    $uid = (int)($_SESSION['uid'] ?? 0);
    if ($uid === 0) {
        return null;
    }
    if (array_key_exists($uid, $cache)) {
        return $cache[$uid];
    }
    $user = db_one('SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$uid]);
    if (!$user || $user['status'] !== 'active') {
        unset($_SESSION['uid']);
        return $cache[$uid] = null;
    }
    if ($user['role'] === 'student') {
        $user['student'] = db_one(
            'SELECT s.*, d.name AS department_name, d.code AS department_code, p.name AS program_name, p.code AS program_code,
                    a.name AS session_name
             FROM students s
             LEFT JOIN departments d ON d.id = s.department_id
             LEFT JOIN programs p ON p.id = s.program_id
             LEFT JOIN academic_sessions a ON a.id = s.academic_session_id
             WHERE s.user_id = ?', [$uid]);
    } elseif ($user['role'] === 'teacher') {
        $user['teacher'] = db_one(
            'SELECT t.*, d.name AS department_name, d.code AS department_code
             FROM teachers t LEFT JOIN departments d ON d.id = t.department_id WHERE t.user_id = ?', [$uid]);
    }
    return $cache[$uid] = $user;
}

function home_path(string $role): string
{
    return match ($role) {
        'admin' => 'admin/dashboard.php',
        'teacher' => 'teacher/dashboard.php',
        default => 'student/dashboard.php',
    };
}

/**
 * Check credentials (email, registration number or employee number) and sign in.
 * Returns an error message, or null on success.
 */
function attempt_login(string $identifier, string $password, bool $remember): ?string
{
    $identifier = trim($identifier);
    $key = mb_strtolower($identifier);
    $since = date('Y-m-d H:i:s', time() - 900);
    $failures = (int)db_value('SELECT COUNT(*) FROM login_attempts WHERE identifier = ? AND success = 0 AND attempted_at >= ?', [$key, $since]);
    $ipFailures = (int)db_value('SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND success = 0 AND attempted_at >= ?', [client_ip(), $since]);
    if ($failures >= 5 || $ipFailures >= 20) {
        return 'Too many failed sign-in attempts. Please wait 15 minutes and try again.';
    }

    $user = db_one(
        'SELECT u.* FROM users u
         LEFT JOIN students s ON s.user_id = u.id
         LEFT JOIN teachers t ON t.user_id = u.id
         WHERE LOWER(u.email) = ? OR LOWER(s.registration_number) = ? OR LOWER(t.employee_number) = ?
         LIMIT 1', [$key, $key, $key]);

    // Verify against a dummy hash when the user does not exist, so timing does not reveal valid accounts.
    $hash = $user['password_hash'] ?? '$2y$10$7zijAk0OG0eKuJiJKtEpBOECfRFSuVhaYsgLandBnHkn3Q2bA7Hhi';
    $valid = password_verify($password, $hash) && $user !== null;

    db_insert('login_attempts', ['identifier' => $key, 'ip_address' => client_ip(), 'success' => $valid ? 1 : 0, 'attempted_at' => now()]);

    if (!$valid) {
        audit('auth.login_failed', 'user', $user['id'] ?? null, ['identifier' => $identifier], null);
        return 'The email, registration number or password is incorrect.';
    }
    if ($user['status'] !== 'active') {
        return 'Your account is inactive. Please contact the administration office.';
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db_update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
    }

    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$user['id'];
    $_SESSION['remember'] = $remember;
    $_SESSION['last_seen'] = time();
    if ($remember) {
        $params = session_get_cookie_params();
        setcookie(session_name(), session_id(), [
            'expires' => time() + 60 * 60 * 24 * 14, 'path' => $params['path'], 'secure' => $params['secure'],
            'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
    db_update('users', ['last_login_at' => now()], 'id = ?', [$user['id']]);
    audit('auth.login', 'user', (int)$user['id'], [], (int)$user['id']);
    return null;
}

function logout(): void
{
    if ($user = current_user()) {
        audit('auth.logout', 'user', (int)$user['id']);
    }
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $params['path'], 'httponly' => true, 'samesite' => 'Lax']);
    session_destroy();
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        if (defined('API_REQUEST')) {
            json_response(['error' => 'Authentication required.'], 401);
        }
        redirect('login.php?next=' . rawurlencode(current_path() . (empty($_GET) ? '' : '?' . http_build_query($_GET))));
    }
    return $user;
}

/** Require one of the given roles; responds 403 otherwise. */
function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        deny_access();
    }
    return $user;
}

function deny_access(string $message = 'You do not have permission to view this page.'): void
{
    if (defined('API_REQUEST')) {
        json_response(['error' => $message], 403);
    }
    http_response_code(403);
    render_error_page(403, 'Access denied', $message);
}

function is_role(string $role): bool
{
    return (current_user()['role'] ?? null) === $role;
}

/* ------------------------------------------------- Ownership checks */

function current_session_id(): int
{
    static $id = null;
    return $id ??= (int)db_value('SELECT id FROM academic_sessions WHERE is_current = 1 ORDER BY id DESC LIMIT 1');
}

function teacher_teaches(int $teacherId, int $courseId): bool
{
    return (bool)db_value('SELECT 1 FROM course_teachers WHERE teacher_id = ? AND course_id = ? AND academic_session_id = ?',
        [$teacherId, $courseId, current_session_id()]);
}

function student_enrolled(int $studentId, int $courseId): bool
{
    return (bool)db_value("SELECT 1 FROM enrollments WHERE student_id = ? AND course_id = ? AND academic_session_id = ? AND enrollment_status = 'active'",
        [$studentId, $courseId, current_session_id()]);
}

/** Teacher: must teach the course. Admin: always. Others: denied. */
function require_course_staff(array $user, int $courseId): void
{
    if ($user['role'] === 'admin') {
        return;
    }
    if ($user['role'] === 'teacher' && teacher_teaches((int)$user['teacher']['id'], $courseId)) {
        return;
    }
    deny_access('You are not assigned to this course.');
}
