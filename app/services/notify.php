<?php
/**
 * Notifications, announcement audiences and the audit log.
 */

/**
 * Record an important action. The actor defaults to the signed-in user;
 * pass $actorId explicitly (null allowed) to override.
 */
function audit(string $action, ?string $entityType = null, $entityId = null, array $details = [], ?int $actorId = null): void
{
    if (func_num_args() < 5) {
        $actorId = isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : null;
    }
    db_insert('audit_logs', [
        'user_id' => $actorId,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId !== null ? (int)$entityId : null,
        'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        'ip_address' => PHP_SAPI === 'cli' ? 'cli' : client_ip(),
        'created_at' => now(),
    ]);
}

/** Send an in-app notification to one or more users. */
function notify($userIds, string $title, string $message, ?string $link = null): void
{
    $stmt = db()->prepare('INSERT INTO notifications (user_id, title, message, link, is_read, created_at) VALUES (?, ?, ?, ?, 0, ?)');
    $time = now();
    foreach (array_unique(array_map('intval', (array)$userIds)) as $id) {
        if ($id > 0) {
            $stmt->execute([$id, $title, $message, $link, $time]);
        }
    }
}

function user_ids_for_students(array $studentIds): array
{
    if (!$studentIds) return [];
    return array_map('intval', db_column('SELECT user_id FROM students WHERE id IN (' . db_placeholders($studentIds) . ')', array_values($studentIds)));
}

function course_student_user_ids(int $courseId): array
{
    return array_map('intval', db_column(
        "SELECT s.user_id FROM enrollments e JOIN students s ON s.id = e.student_id
         WHERE e.course_id = ? AND e.academic_session_id = ? AND e.enrollment_status = 'active'",
        [$courseId, current_session_id()]));
}

/** SQL condition + params selecting the announcements a user may see. */
function announcement_visibility(array $user): array
{
    if ($user['role'] === 'admin') {
        return ['1 = 1', []];
    }
    if ($user['role'] === 'student') {
        $s = $user['student'];
        $courseIds = array_map('strval', db_column(
            "SELECT course_id FROM enrollments WHERE student_id = ? AND academic_session_id = ? AND enrollment_status = 'active'",
            [$s['id'], current_session_id()]));
        $sql = "(a.target_type = 'all' OR (a.target_type = 'role' AND a.target_value = 'student')
                 OR (a.target_type = 'department' AND a.target_value = ?) OR (a.target_type = 'semester' AND a.target_value = ?)";
        $params = [(string)$s['department_id'], (string)$s['semester']];
    } else {
        $t = $user['teacher'];
        $courseIds = array_map('strval', db_column('SELECT course_id FROM course_teachers WHERE teacher_id = ? AND academic_session_id = ?',
            [$t['id'], current_session_id()]));
        $sql = "(a.target_type = 'all' OR (a.target_type = 'role' AND a.target_value = 'teacher')
                 OR (a.target_type = 'department' AND a.target_value = ?) OR a.created_by = ?";
        $params = [(string)$t['department_id'], (int)$user['id']];
    }
    if ($courseIds) {
        $sql .= " OR (a.target_type = 'course' AND a.target_value IN (" . db_placeholders($courseIds) . '))';
        $params = array_merge($params, $courseIds);
    }
    return [$sql . ')', $params];
}

/** User IDs who should receive an announcement. */
function announcement_recipients(string $targetType, string $targetValue): array
{
    $sql = match ($targetType) {
        'all' => ["SELECT id FROM users WHERE status = 'active'", []],
        'role' => ["SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = ? AND u.status = 'active'", [$targetValue]],
        'department' => ['SELECT user_id FROM students WHERE department_id = ? UNION SELECT user_id FROM teachers WHERE department_id = ?', [(int)$targetValue, (int)$targetValue]],
        'semester' => ['SELECT user_id FROM students WHERE semester = ?', [(int)$targetValue]],
        'course' => null,
        default => ['SELECT id FROM users WHERE 1 = 0', []],
    };
    if ($sql === null) {
        $ids = course_student_user_ids((int)$targetValue);
        $teacher = db_value('SELECT t.user_id FROM course_teachers ct JOIN teachers t ON t.id = ct.teacher_id WHERE ct.course_id = ? AND ct.academic_session_id = ?',
            [(int)$targetValue, current_session_id()]);
        if ($teacher) $ids[] = (int)$teacher;
        return $ids;
    }
    return array_map('intval', db_column($sql[0], $sql[1]));
}

function announcement_target_label(array $a): string
{
    return match ($a['target_type']) {
        'all' => 'Everyone',
        'role' => ucfirst($a['target_value']) . 's',
        'department' => (string)(db_value('SELECT name FROM departments WHERE id = ?', [(int)$a['target_value']]) ?? 'Department'),
        'semester' => 'Semester ' . $a['target_value'],
        'course' => (string)(db_value('SELECT course_code FROM courses WHERE id = ?', [(int)$a['target_value']]) ?? 'Course'),
        default => '—',
    };
}

/* ----------------------------------------------------------- Requests */

function request_categories(string $kind = ''): array
{
    $request = [
        'transcript' => 'Transcript', 'attendance_correction' => 'Attendance correction', 'leave' => 'Leave application',
        'course_enrollment' => 'Course enrollment', 'fee' => 'Fee and finance', 'technical_support' => 'Technical support',
        'other_request' => 'Other request',
    ];
    $complaint = [
        'examination' => 'Examination', 'infrastructure' => 'Infrastructure', 'facilities' => 'Facilities',
        'faculty' => 'Teaching and faculty', 'harassment' => 'Harassment or misconduct', 'other_complaint' => 'Other complaint',
    ];
    return match ($kind) {
        'request' => $request,
        'complaint' => $complaint,
        default => $request + $complaint,
    };
}

/** Allowed status changes for staff handling a request. */
function request_transitions(string $status): array
{
    return [
        'submitted' => ['under_review', 'rejected'],
        'under_review' => ['approved', 'rejected', 'more_info'],
        'more_info' => ['under_review', 'rejected'],
        'approved' => ['resolved'],
        'rejected' => ['resolved'],
        'resolved' => [],
    ][$status] ?? [];
}

/** Change a request's status, record the history row, notify the student and audit it. */
function request_change_status(array $request, string $to, string $note, int $actorId): void
{
    ensure(in_array($to, request_transitions($request['status']), true), 'That status change is not allowed.');
    ensure(in_array($to, ['rejected', 'more_info'], true) === false || trim($note) !== '', 'Add a note explaining the decision for the student.');
    db_transaction(function () use ($request, $to, $note, $actorId) {
        $data = ['status' => $to, 'updated_at' => now()];
        if (trim($note) !== '') $data['response'] = $note;
        db_update('requests', $data, 'id = ?', [$request['id']]);
        db_insert('request_history', ['request_id' => $request['id'], 'from_status' => $request['status'], 'to_status' => $to,
            'note' => trim($note) !== '' ? $note : null, 'changed_by' => $actorId, 'changed_at' => now()]);
    });
    $studentUser = (int)db_value('SELECT user_id FROM students WHERE id = ?', [$request['student_id']]);
    notify($studentUser, ucfirst($request['kind']) . ' ' . strtolower(status_label($to)), '"' . $request['subject'] . '" is now ' . strtolower(status_label($to)) . '.', 'student/requests.php?id=' . $request['id']);
    audit('request.status', 'request', (int)$request['id'], ['from' => $request['status'], 'to' => $to]);
}
