<?php
/**
 * CampusOne JSON API (see docs/API.md).
 *
 * Authentication uses the same PHP session as the web pages. Every request
 * that changes data must send the session's CSRF token in an X-CSRF-Token
 * header (GET /api/auth/csrf returns it). Identity always comes from the
 * session — IDs in the request never decide whose data is returned.
 */
define('API_REQUEST', true);
require __DIR__ . '/../../app/bootstrap.php';

set_exception_handler(function (Throwable $e) {
    if ($e instanceof ValidationError) {
        json_response(['error' => $e->getMessage()], 422);
    }
    error_log('[api] ' . $e);
    json_response(['error' => config('debug') ? $e->getMessage() : 'Server error.'], 500);
});

$method = $_SERVER['REQUEST_METHOD'];
$path = trim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$path = preg_replace('~^.*?api/?~', '', $path, 1);           // works under /api and /project/public/api
$path = trim(preg_replace('~^index\.php/?~', '', $path), '/');
$parts = $path === '' ? [] : explode('/', $path);

function api_input(): array
{
    static $data = null;
    if ($data === null) {
        $raw = file_get_contents('php://input') ?: '';
        $data = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') ? (json_decode($raw, true) ?: []) : $_POST;
    }
    return is_array($data) ? $data : [];
}

function api_require_csrf(): void
{
    if (!verify_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        json_response(['error' => 'Missing or invalid X-CSRF-Token header.'], 419);
    }
}

function api_student_id(array $user, ?int $requested): int
{
    if ($user['role'] === 'student') {
        return (int)$user['student']['id'];   // students only ever see themselves
    }
    ensure($requested !== null && $requested > 0, 'Pass student_id.');
    if ($user['role'] === 'teacher') {
        $ok = db_value("SELECT 1 FROM enrollments e JOIN course_teachers ct ON ct.course_id = e.course_id AND ct.academic_session_id = e.academic_session_id
                        WHERE e.student_id = ? AND ct.teacher_id = ? AND e.academic_session_id = ? AND e.enrollment_status = 'active'",
            [$requested, $user['teacher']['id'], current_session_id()]);
        if (!$ok) deny_access('This student is not in any of your courses.');
    }
    return $requested;
}

function api_course_id(array $user): int
{
    $courseId = get_int('course_id');
    ensure($courseId > 0, 'Pass course_id.');
    require_course_staff($user, $courseId);
    return $courseId;
}

if ($method !== 'GET' && $method !== 'HEAD') {
    api_require_csrf();
}

$route = $method . ' ' . implode('/', array_map(fn($p) => ctype_digit($p) ? '{id}' : $p, $parts));
$id = null;
foreach ($parts as $p) if (ctype_digit($p)) $id = (int)$p;

switch ($route) {
    /* ------------------------------------------------------------ Auth */
    case 'GET auth/csrf':
        json_response(['csrf_token' => csrf_token()]);

    case 'POST auth/login':
        $in = api_input();
        $error = attempt_login((string)($in['identifier'] ?? ''), (string)($in['password'] ?? ''), false);
        if ($error !== null) json_response(['error' => $error], 401);
        $u = current_user();
        json_response(['user' => ['id' => (int)$u['id'], 'name' => $u['name'], 'role' => $u['role']], 'csrf_token' => csrf_token()]);

    case 'POST auth/logout':
        logout();
        json_response(['ok' => true]);

    case 'GET auth/me':
        $u = require_login();
        $out = ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']];
        if ($u['role'] === 'student') $out['student'] = ['registration_number' => $u['student']['registration_number'], 'program' => $u['student']['program_name'], 'semester' => (int)$u['student']['semester']];
        if ($u['role'] === 'teacher') $out['teacher'] = ['employee_number' => $u['teacher']['employee_number'], 'department' => $u['teacher']['department_name']];
        json_response($out);

    /* -------------------------------------------------------- Students */
    case 'GET students':
        $u = require_role('admin', 'teacher');
        if ($u['role'] === 'teacher') {
            $rows = course_students(api_course_id($u));
        } else {
            $q = '%' . mb_strtolower(get('q')) . '%';
            $rows = db_all('SELECT s.*, u.name, u.email, u.status AS account_status FROM students s JOIN users u ON u.id = s.user_id
                            WHERE LOWER(u.name) LIKE ? OR LOWER(s.registration_number) LIKE ? ORDER BY u.name LIMIT 200', [$q, $q]);
        }
        json_response(['data' => array_map(fn($s) => ['id' => (int)$s['id'], 'name' => $s['name'], 'email' => $s['email'],
            'registration_number' => $s['registration_number'], 'semester' => (int)$s['semester']], $rows)]);

    case 'GET students/{id}':
        $u = require_login();
        $sid = api_student_id($u, $id);
        $s = db_one('SELECT s.*, u.name, u.email, p.name AS program, d.name AS department FROM students s JOIN users u ON u.id = s.user_id
                     LEFT JOIN programs p ON p.id = s.program_id LEFT JOIN departments d ON d.id = s.department_id WHERE s.id = ?', [$sid]);
        if (!$s) json_response(['error' => 'Student not found.'], 404);
        json_response(['id' => (int)$s['id'], 'name' => $s['name'], 'email' => $s['email'], 'registration_number' => $s['registration_number'],
            'program' => $s['program'], 'department' => $s['department'], 'semester' => (int)$s['semester'], 'enrollment_status' => $s['enrollment_status']]);

    /* --------------------------------------------------------- Courses */
    case 'GET courses':
        $u = require_login();
        $rows = match ($u['role']) {
            'student' => student_courses((int)$u['student']['id']),
            'teacher' => teacher_courses((int)$u['teacher']['id']),
            default => db_all("SELECT * FROM courses WHERE status = 'active' ORDER BY course_code"),
        };
        json_response(['data' => array_map(fn($c) => ['id' => (int)$c['id'], 'course_code' => $c['course_code'], 'title' => $c['title'],
            'credit_hours' => (int)$c['credit_hours'], 'semester' => (int)$c['semester']], $rows)]);

    case 'GET courses/{id}':
        $u = require_login();
        if ($u['role'] === 'student' && !student_enrolled((int)$u['student']['id'], $id)) deny_access('You are not enrolled in this course.');
        if ($u['role'] !== 'student') require_course_staff($u, $id);
        $c = db_one('SELECT * FROM courses WHERE id = ?', [$id]);
        if (!$c) json_response(['error' => 'Course not found.'], 404);
        $t = course_teacher($id);
        json_response(['id' => (int)$c['id'], 'course_code' => $c['course_code'], 'title' => $c['title'], 'credit_hours' => (int)$c['credit_hours'],
            'description' => $c['description'], 'teacher' => $t['name'] ?? null,
            'timetable' => array_map(fn($s) => ['day' => day_name((int)$s['day_of_week']), 'start' => $s['start_time'], 'end' => $s['end_time'], 'room' => $s['classroom']],
                db_all('SELECT * FROM timetables WHERE course_id = ? AND academic_session_id = ? ORDER BY day_of_week, start_time', [$id, current_session_id()]))]);

    /* -------------------------------------------------- Academic data */
    case 'GET timetable':
        $u = require_role('student', 'teacher');
        $slots = $u['role'] === 'student' ? timetable_for_student((int)$u['student']['id']) : timetable_for_teacher((int)$u['teacher']['id']);
        json_response(['data' => array_map(fn($s) => ['course_code' => $s['course_code'], 'title' => $s['title'], 'day' => day_name((int)$s['day_of_week']),
            'start' => $s['start_time'], 'end' => $s['end_time'], 'room' => $s['classroom'], 'teacher' => $s['teacher_name']], $slots)]);

    case 'GET attendance':
        $u = require_login();
        if ($u['role'] === 'student') {
            $sid = (int)$u['student']['id'];
            $codes = array_column(student_courses($sid), 'course_code', 'id');
            $summary = attendance_summary($sid);
            json_response(['overall' => overall_attendance($summary), 'courses' => array_map(fn($cid, $a) => ['course_code' => $codes[$cid] ?? null] + $a,
                array_keys($summary), $summary)]);
        }
        $courseId = api_course_id($u);
        $att = course_attendance($courseId);
        json_response(['data' => array_map(fn($s) => ['student_id' => (int)$s['id'], 'name' => $s['name']] + ($att[(int)$s['id']] ?? ['total' => 0, 'percent' => 0.0]),
            course_students($courseId))]);

    case 'GET assignments':
        $u = require_login();
        if ($u['role'] === 'student') {
            json_response(['data' => array_map(fn($a) => ['id' => (int)$a['id'], 'course_code' => $a['course_code'], 'title' => $a['title'],
                'deadline' => $a['deadline'], 'total_marks' => (float)$a['total_marks'], 'status' => assignment_state($a),
                'marks' => $a['marks'] !== null ? (float)$a['marks'] : null], student_assignments((int)$u['student']['id']))]);
        }
        $courseId = api_course_id($u);
        json_response(['data' => array_map(fn($a) => ['id' => (int)$a['id'], 'title' => $a['title'], 'deadline' => $a['deadline'], 'total_marks' => (float)$a['total_marks'],
            'submissions' => (int)$a['submissions']], db_all('SELECT a.*, (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id) AS submissions
                FROM assignments a WHERE a.course_id = ? AND a.academic_session_id = ? ORDER BY a.deadline', [$courseId, current_session_id()]))]);

    case 'GET results':
        $u = require_login();
        if ($u['role'] === 'student') {
            $res = course_results((int)$u['student']['id']);
            json_response(['gpa' => gpa_for($res), 'courses' => array_values(array_map(fn($c) => [
                'course_code' => $c['course_code'], 'percent' => $c['percent'], 'grade' => $c['grade'],
                'items' => array_map(fn($i) => ['title' => $i['title'], 'type' => $i['exam_type'], 'obtained' => (float)$i['obtained_marks'], 'total' => (float)$i['total_marks']], $c['items'])], $res))]);
        }
        $courseId = api_course_id($u);
        json_response(['data' => array_map(fn($r) => ['student_id' => (int)$r['student_id'], 'title' => $r['title'], 'obtained' => (float)$r['obtained_marks'],
            'total' => (float)$r['total_marks'], 'published' => (bool)$r['is_published']],
            db_all('SELECT * FROM results WHERE course_id = ? AND academic_session_id = ? ORDER BY title, student_id', [$courseId, current_session_id()]))]);

    /* -------------------------------------------------------- Requests */
    case 'GET requests':
        $u = require_role('student', 'admin');
        $rows = $u['role'] === 'student'
            ? db_all('SELECT * FROM requests WHERE student_id = ? ORDER BY updated_at DESC', [$u['student']['id']])
            : db_all('SELECT * FROM requests ORDER BY updated_at DESC LIMIT 200');
        json_response(['data' => array_map(fn($r) => ['id' => (int)$r['id'], 'kind' => $r['kind'], 'category' => $r['category'], 'subject' => $r['subject'],
            'status' => $r['status'], 'response' => $r['response'], 'created_at' => $r['created_at'], 'updated_at' => $r['updated_at']], $rows)]);

    case 'POST requests':
        $u = require_role('student');
        $in = api_input();
        $kind = ($in['kind'] ?? '') === 'complaint' ? 'complaint' : 'request';
        $category = (string)($in['category'] ?? '');
        $subject = trim((string)($in['subject'] ?? ''));
        $description = trim((string)($in['description'] ?? ''));
        ensure(array_key_exists($category, request_categories($kind)), 'Unknown category for a ' . $kind . '.');
        ensure($subject !== '' && mb_strlen($subject) <= 200, 'subject is required (max 200 characters).');
        ensure(mb_strlen($description) >= 10 && mb_strlen($description) <= 5000, 'description must be 10–5000 characters.');
        $rid = db_transaction(function () use ($u, $kind, $category, $subject, $description) {
            $rid = db_insert('requests', ['student_id' => $u['student']['id'], 'kind' => $kind, 'category' => $category, 'subject' => $subject,
                'description' => $description, 'status' => 'submitted', 'assigned_department_id' => $u['student']['department_id'], 'created_at' => now(), 'updated_at' => now()]);
            db_insert('request_history', ['request_id' => $rid, 'from_status' => null, 'to_status' => 'submitted', 'changed_by' => $u['id'], 'changed_at' => now()]);
            return $rid;
        });
        audit('request.create', 'request', $rid, ['kind' => $kind, 'via' => 'api']);
        json_response(['id' => $rid, 'status' => 'submitted'], 201);

    /* ------------------------------------------------------------- AI */
    case 'POST ai/chat':
        $u = require_role('student');
        $message = trim((string)(api_input()['message'] ?? ''));
        ensure($message !== '', 'message is required.');
        ensure(mb_strlen($message) <= 1000, 'Keep questions under 1000 characters.');
        $recent = (int)db_value('SELECT COUNT(*) FROM ai_interactions WHERE user_id = ? AND created_at > ?', [$u['id'], date('Y-m-d H:i:s', time() - 600)]);
        if ($recent >= 20) json_response(['error' => 'You have asked a lot of questions in the last 10 minutes. Please wait a few minutes.'], 429);
        json_response(ai_answer($u, $message));

    case 'GET ai/recommendations':
        $u = require_role('student');
        json_response(['data' => ai_recommendations($u)]);

    case 'GET ai/performance-analysis':
        $u = require_login();
        $sid = api_student_id($u, get_int('student_id') ?: null);
        $res = course_results($sid);
        $att = attendance_summary($sid);
        json_response([
            'student_id' => $sid,
            'gpa' => gpa_for($res),
            'overall_attendance' => overall_attendance($att)['percent'],
            'trend' => performance_trend($sid),
            'courses' => array_values(array_map(fn($cid, $c) => ['course_code' => $c['course_code'], 'marks_percent' => $c['percent'], 'grade' => $c['grade'],
                'attendance_percent' => $att[$cid]['percent'] ?? null], array_keys($res), $res)),
        ]);

    case 'GET ai/risk-assessment':
        $u = require_role('teacher', 'admin');
        $sid = api_student_id($u, get_int('student_id') ?: null);
        $risk = risk_latest([$sid])[$sid] ?? null;
        if (!$risk) {
            risk_snapshot($sid);
            $risk = risk_latest([$sid])[$sid];
        }
        json_response(['student_id' => $sid, 'risk_level' => $risk['risk_level'], 'risk_score' => (int)$risk['risk_score'],
            'indicators' => $risk['indicators'],
            'assessed_on' => $risk['assessment_date'], 'review_status' => $risk['review_status'],
            'note' => 'Rule-based indicators to prompt a supportive conversation, not an automated decision.']);

    /* -------------------------------------------- Notifications & feeds */
    case 'GET notifications':
        $u = require_login();
        json_response(['unread' => (int)db_value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$u['id']]),
            'data' => array_map(fn($n) => ['id' => (int)$n['id'], 'title' => $n['title'], 'message' => $n['message'], 'link' => $n['link'],
                'is_read' => (bool)$n['is_read'], 'created_at' => $n['created_at']],
                db_all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50', [$u['id']]))]);

    case 'POST notifications/{id}/read':
        $u = require_login();
        db_update('notifications', ['is_read' => 1], 'id = ? AND user_id = ?', [$id, $u['id']]);
        json_response(['ok' => true]);

    case 'POST notifications/read-all':
        $u = require_login();
        db_update('notifications', ['is_read' => 1], 'user_id = ? AND is_read = 0', [$u['id']]);
        json_response(['ok' => true]);

    case 'GET announcements':
        $u = require_login();
        [$sql, $params] = announcement_visibility($u);
        json_response(['data' => array_map(fn($a) => ['id' => (int)$a['id'], 'title' => $a['title'], 'content' => $a['content'], 'category' => $a['category'],
            'published_at' => $a['published_at']], db_all("SELECT a.* FROM announcements a WHERE $sql ORDER BY a.published_at DESC LIMIT 50", $params))]);

    case 'GET events':
        require_login();
        json_response(['data' => array_map(fn($e) => ['id' => (int)$e['id'], 'title' => $e['title'], 'category' => $e['category'], 'venue' => $e['venue'],
            'starts_at' => $e['starts_at'], 'ends_at' => $e['ends_at'], 'requires_registration' => (bool)$e['requires_registration']],
            db_all('SELECT * FROM events WHERE ends_at >= ? ORDER BY starts_at', [now()]))]);

    default:
        json_response(['error' => 'Unknown endpoint: ' . $method . ' /api/' . $path], 404);
}
