<?php
/**
 * Academic data queries shared by the student, teacher and admin pages:
 * courses, rosters, timetables, attendance, assignments and results.
 */

/* ------------------------------------------------------------ Courses */

function student_courses(int $studentId, ?int $sessionId = null): array
{
    return db_all(
        "SELECT c.*, d.code AS department_code, u.name AS teacher_name, t.id AS teacher_id
         FROM enrollments e
         JOIN courses c ON c.id = e.course_id
         LEFT JOIN departments d ON d.id = c.department_id
         LEFT JOIN course_teachers ct ON ct.course_id = c.id AND ct.academic_session_id = e.academic_session_id
         LEFT JOIN teachers t ON t.id = ct.teacher_id
         LEFT JOIN users u ON u.id = t.user_id
         WHERE e.student_id = ? AND e.academic_session_id = ? AND e.enrollment_status IN ('active', 'completed')
         ORDER BY c.course_code",
        [$studentId, $sessionId ?? current_session_id()]);
}

function teacher_courses(int $teacherId): array
{
    return db_all(
        "SELECT c.*, d.code AS department_code,
                (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id AND e.academic_session_id = ct.academic_session_id AND e.enrollment_status = 'active') AS student_count
         FROM course_teachers ct
         JOIN courses c ON c.id = ct.course_id
         LEFT JOIN departments d ON d.id = c.department_id
         WHERE ct.teacher_id = ? AND ct.academic_session_id = ?
         ORDER BY c.course_code",
        [$teacherId, current_session_id()]);
}

/** Active students enrolled in a course this session. */
function course_students(int $courseId): array
{
    return db_all(
        "SELECT s.*, u.name, u.email, u.status AS account_status
         FROM enrollments e
         JOIN students s ON s.id = e.student_id
         JOIN users u ON u.id = s.user_id
         WHERE e.course_id = ? AND e.academic_session_id = ? AND e.enrollment_status = 'active'
         ORDER BY u.name",
        [$courseId, current_session_id()]);
}

function course_teacher(int $courseId): ?array
{
    return db_one(
        'SELECT t.*, u.name, u.email FROM course_teachers ct JOIN teachers t ON t.id = ct.teacher_id JOIN users u ON u.id = t.user_id
         WHERE ct.course_id = ? AND ct.academic_session_id = ?',
        [$courseId, current_session_id()]);
}

/* ---------------------------------------------------------- Timetable */

function timetable_for_student(int $studentId): array
{
    return db_all(
        "SELECT t.*, c.course_code, c.title, u.name AS teacher_name
         FROM timetables t
         JOIN courses c ON c.id = t.course_id
         JOIN enrollments e ON e.course_id = t.course_id AND e.academic_session_id = t.academic_session_id
              AND e.student_id = ? AND e.enrollment_status = 'active'
         LEFT JOIN teachers te ON te.id = t.teacher_id
         LEFT JOIN users u ON u.id = te.user_id
         WHERE t.academic_session_id = ?
         ORDER BY t.day_of_week, t.start_time",
        [$studentId, current_session_id()]);
}

function timetable_for_teacher(int $teacherId): array
{
    return db_all(
        "SELECT t.*, c.course_code, c.title, u.name AS teacher_name,
                (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = t.course_id AND e.academic_session_id = t.academic_session_id AND e.enrollment_status = 'active') AS student_count
         FROM timetables t
         JOIN courses c ON c.id = t.course_id
         LEFT JOIN teachers te ON te.id = t.teacher_id
         LEFT JOIN users u ON u.id = te.user_id
         WHERE t.teacher_id = ? AND t.academic_session_id = ?
         ORDER BY t.day_of_week, t.start_time",
        [$teacherId, current_session_id()]);
}

function slots_for_day(array $slots, int $day): array
{
    return array_values(array_filter($slots, fn($s) => (int)$s['day_of_week'] === $day));
}

/** Label for a slot relative to the current time: live / upcoming / done. */
function slot_state(array $slot, ?string $date = null): string
{
    $date ??= today();
    if ($date !== today()) return 'scheduled';
    $now = date('H:i');
    if ($now >= $slot['start_time'] && $now < $slot['end_time']) return 'live';
    return $now < $slot['start_time'] ? 'upcoming' : 'completed';
}

/* --------------------------------------------------------- Attendance */

function summarize_attendance(array $row): array
{
    $total = (int)$row['total'];
    $attended = (int)$row['present'] + (int)$row['late'];
    return [
        'total' => $total,
        'present' => (int)$row['present'],
        'late' => (int)$row['late'],
        'absent' => (int)$row['absent'],
        'attended' => $attended,
        'percent' => pct($attended, $total),
    ];
}

/** Attendance per course for a student: course_id => summary. Late counts as attended. */
function attendance_summary(int $studentId, ?int $sessionId = null): array
{
    $rows = db_all(
        "SELECT cs.course_id, COUNT(*) AS total,
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent
         FROM attendance a JOIN class_sessions cs ON cs.id = a.class_session_id
         WHERE a.student_id = ? AND cs.academic_session_id = ? AND cs.status = 'held'
         GROUP BY cs.course_id",
        [$studentId, $sessionId ?? current_session_id()]);
    $out = [];
    foreach ($rows as $row) {
        $out[(int)$row['course_id']] = summarize_attendance($row);
    }
    return $out;
}

function overall_attendance(array $summary): array
{
    $total = array_sum(array_column($summary, 'total'));
    $attended = array_sum(array_column($summary, 'attended'));
    return ['total' => $total, 'attended' => $attended, 'absent' => $total - $attended, 'percent' => pct($attended, $total)];
}

/** Attendance per student in one course: student_id => summary. */
function course_attendance(int $courseId): array
{
    $rows = db_all(
        "SELECT a.student_id, COUNT(*) AS total,
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent
         FROM attendance a JOIN class_sessions cs ON cs.id = a.class_session_id
         WHERE cs.course_id = ? AND cs.academic_session_id = ? AND cs.status = 'held'
         GROUP BY a.student_id",
        [$courseId, current_session_id()]);
    $out = [];
    foreach ($rows as $row) {
        $out[(int)$row['student_id']] = summarize_attendance($row);
    }
    return $out;
}

/** Classes a student must attend in a row to reach $target percent. */
function classes_needed(int $attended, int $total, float $target): int
{
    $t = $target / 100;
    if ($total === 0 || $attended / $total >= $t) return 0;
    return (int)ceil(($t * $total - $attended) / (1 - $t));
}

/* -------------------------------------------------------- Assignments */

function student_assignments(int $studentId): array
{
    return db_all(
        "SELECT a.*, c.course_code, c.title AS course_title,
                s.id AS submission_id, s.status AS submission_status, s.submitted_at, s.marks, s.feedback,
                s.original_name, s.file_path, s.attempts
         FROM assignments a
         JOIN enrollments e ON e.course_id = a.course_id AND e.academic_session_id = a.academic_session_id
              AND e.student_id = ? AND e.enrollment_status = 'active'
         JOIN courses c ON c.id = a.course_id
         LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.student_id = ?
         WHERE a.academic_session_id = ?
         ORDER BY a.deadline",
        [$studentId, $studentId, current_session_id()]);
}

/** pending / overdue / missed, or the submission status (submitted, late, under_review, graded, returned). */
function assignment_state(array $a): string
{
    if (!empty($a['submission_id'])) {
        return $a['submission_status'];
    }
    if (strtotime($a['deadline']) >= time()) {
        return 'pending';
    }
    return (int)$a['allow_late'] === 1 ? 'overdue' : 'missed';
}

function can_submit(array $a): bool
{
    $state = assignment_state($a);
    if (in_array($state, ['graded', 'missed', 'under_review'], true)) {
        return false;
    }
    return strtotime($a['deadline']) >= time() || (int)$a['allow_late'] === 1 || $state === 'returned';
}

/* ------------------------------------------------------------ Results */

/**
 * Results grouped by course for one student:
 * course_id => ['course' => ..., 'items' => [...], 'obtained', 'total', 'percent', 'grade'].
 */
function course_results(int $studentId, bool $publishedOnly = true, ?int $sessionId = null): array
{
    $sql = 'SELECT r.*, c.course_code, c.title AS course_title, c.credit_hours
            FROM results r JOIN courses c ON c.id = r.course_id
            WHERE r.student_id = ? AND r.academic_session_id = ?' . ($publishedOnly ? ' AND r.is_published = 1' : '') . '
            ORDER BY c.course_code, r.created_at, r.id';
    $out = [];
    foreach (db_all($sql, [$studentId, $sessionId ?? current_session_id()]) as $r) {
        $cid = (int)$r['course_id'];
        $out[$cid] ??= ['course_code' => $r['course_code'], 'course_title' => $r['course_title'], 'credit_hours' => (int)$r['credit_hours'],
            'items' => [], 'obtained' => 0.0, 'total' => 0.0];
        $out[$cid]['items'][] = $r;
        $out[$cid]['obtained'] += (float)$r['obtained_marks'];
        $out[$cid]['total'] += (float)$r['total_marks'];
    }
    foreach ($out as &$c) {
        $c['percent'] = pct($c['obtained'], $c['total']);
        $c['grade'] = grade_for($c['percent']);
    }
    return $out;
}

/** Credit-weighted GPA on a 4.0 scale for grouped course results. */
function gpa_for(array $courseResults): ?float
{
    $points = 0.0;
    $credits = 0;
    foreach ($courseResults as $c) {
        $points += grade_points($c['grade']) * $c['credit_hours'];
        $credits += $c['credit_hours'];
    }
    return $credits > 0 ? round($points / $credits, 2) : null;
}

/** Average percentage per assessment title (Quiz 1, Midterm, ...) in date order. */
function performance_trend(int $studentId): array
{
    $points = [];
    // Earlier sessions as one point each.
    $past = db_all('SELECT s.id, s.name FROM academic_sessions s WHERE s.is_current = 0 AND s.start_date < (SELECT start_date FROM academic_sessions WHERE is_current = 1 LIMIT 1) ORDER BY s.start_date');
    foreach ($past as $session) {
        $res = course_results($studentId, true, (int)$session['id']);
        if ($res) {
            $points[] = ['label' => $session['name'], 'value' => pct(array_sum(array_column($res, 'obtained')), array_sum(array_column($res, 'total')))];
        }
    }
    $rows = db_all(
        'SELECT r.title, MIN(r.created_at) AS first_at, SUM(r.obtained_marks) AS obtained, SUM(r.total_marks) AS total
         FROM results r WHERE r.student_id = ? AND r.academic_session_id = ? AND r.is_published = 1
         GROUP BY r.title ORDER BY first_at',
        [$studentId, current_session_id()]);
    foreach ($rows as $row) {
        $points[] = ['label' => $row['title'], 'value' => pct($row['obtained'], $row['total'])];
    }
    return $points;
}

/** Per-student percentage in one course (all entered marks, published or not). */
function course_marks(int $courseId, bool $publishedOnly = false): array
{
    $rows = db_all(
        'SELECT student_id, SUM(obtained_marks) AS obtained, SUM(total_marks) AS total, COUNT(*) AS items
         FROM results WHERE course_id = ? AND academic_session_id = ?' . ($publishedOnly ? ' AND is_published = 1' : '') . '
         GROUP BY student_id',
        [$courseId, current_session_id()]);
    $out = [];
    foreach ($rows as $row) {
        $out[(int)$row['student_id']] = ['percent' => pct($row['obtained'], $row['total']), 'items' => (int)$row['items']];
    }
    return $out;
}


/**
 * Clashes a new or edited timetable slot would cause in the current session:
 * the room, the teacher, or any enrolled student already busy at that time.
 */
function timetable_conflicts(int $courseId, int $teacherId, int $day, string $start, string $end, string $room, int $ignoreId = 0): array
{
    $session = current_session_id();
    $overlap = "t.academic_session_id = ? AND t.day_of_week = ? AND t.start_time < ? AND t.end_time > ? AND t.id <> ?";
    $base = [$session, $day, $end, $start, $ignoreId];
    $describe = fn($r) => $r["course_code"] . " " . day_name((int)$r["day_of_week"], true) . " " . $r["start_time"] . "–" . $r["end_time"] . " in " . $r["classroom"];
    $out = [];
    foreach (db_all("SELECT t.*, c.course_code FROM timetables t JOIN courses c ON c.id = t.course_id WHERE $overlap AND LOWER(t.classroom) = ?",
                 array_merge($base, [mb_strtolower($room)])) as $r) {
        $out[] = "Room " . $room . " is already booked: " . $describe($r) . ".";
    }
    foreach (db_all("SELECT t.*, c.course_code FROM timetables t JOIN courses c ON c.id = t.course_id WHERE $overlap AND t.teacher_id = ?",
                 array_merge($base, [$teacherId])) as $r) {
        $out[] = "The teacher is already teaching " . $describe($r) . ".";
    }
    foreach (db_all("SELECT t.*, c.course_code, COUNT(DISTINCT e2.student_id) AS students
                     FROM timetables t JOIN courses c ON c.id = t.course_id
                     JOIN enrollments e2 ON e2.course_id = t.course_id AND e2.academic_session_id = t.academic_session_id AND e2.enrollment_status = \x27active\x27
                     JOIN enrollments e1 ON e1.student_id = e2.student_id AND e1.course_id = ? AND e1.academic_session_id = t.academic_session_id AND e1.enrollment_status = \x27active\x27
                     WHERE $overlap AND t.course_id <> ? GROUP BY t.id",
                 array_merge([$courseId], $base, [$courseId])) as $r) {
        $out[] = (int)$r["students"] . " enrolled student(s) also take " . $describe($r) . ".";
    }
    foreach (db_all("SELECT t.*, c.course_code FROM timetables t JOIN courses c ON c.id = t.course_id WHERE $overlap AND t.course_id = ?",
                 array_merge($base, [$courseId])) as $r) {
        $out[] = "This course already meets at that time: " . $describe($r) . ".";
    }
    return $out;
}

/* -------------------------------------------------------------- Misc */

function department_options(): array
{
    return options_from(db_all('SELECT id, name FROM departments ORDER BY name'), 'id', 'name');
}

function program_options(): array
{
    return options_from(db_all('SELECT id, name FROM programs ORDER BY name'), 'id', 'name');
}

function session_options(): array
{
    return options_from(db_all('SELECT id, name FROM academic_sessions ORDER BY start_date DESC'), 'id', 'name');
}

function semester_options(): array
{
    $out = [];
    for ($i = 1; $i <= 8; $i++) $out[$i] = 'Semester ' . $i;
    return $out;
}

function day_options(): array
{
    $out = [];
    for ($i = 1; $i <= 6; $i++) $out[$i] = day_name($i);
    return $out;
}
