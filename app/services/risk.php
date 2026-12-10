<?php
/**
 * Academic support indicators.
 *
 * Risk is calculated from documented, configurable rules (Admin → Settings),
 * not guessed by an AI model. Each rule adds points to a 0–100 score:
 *
 *   Overall attendance below the threshold ............ +25 (+15 more if 15 points below)
 *   Courses with attendance below the threshold ....... +5 each (max +15)
 *   Average published marks below the pass threshold .. +25
 *   Two or more courses below the pass threshold ...... +15
 *   Missed assignments (past deadline, not submitted) . +8 for one, +20 at the configured count
 *   Marks declining between early and recent tests .... +15
 *
 * Score >= high_score → High concern; >= moderate_score → Moderate; else Low.
 * Indicators support a conversation with the student; they never make academic decisions by themselves.
 */

function risk_settings(): array
{
    return [
        'attendance_threshold' => (float)setting('risk_attendance_threshold', 75),
        'marks_threshold' => (float)setting('risk_marks_threshold', 50),
        'missed_assignments' => (int)setting('risk_missed_assignments', 2),
        'decline_points' => (float)setting('risk_decline_points', 15),
        'moderate_score' => (float)setting('risk_moderate_score', 30),
        'high_score' => (float)setting('risk_high_score', 60),
    ];
}

function risk_evaluate(int $studentId): array
{
    $cfg = risk_settings();
    $score = 0;
    $indicators = [];
    $add = function (string $code, string $label, int $points) use (&$score, &$indicators) {
        $score += $points;
        $indicators[] = ['code' => $code, 'label' => $label, 'points' => $points];
    };

    // Attendance
    $courses = options_from(student_courses($studentId), 'id', 'course_code');
    $attendance = attendance_summary($studentId);
    $overall = overall_attendance($attendance);
    if ($overall['total'] > 0 && $overall['percent'] < $cfg['attendance_threshold']) {
        $points = $overall['percent'] < $cfg['attendance_threshold'] - 15 ? 40 : 25;
        $add('attendance_overall', 'Overall attendance ' . num($overall['percent']) . '% (minimum ' . num($cfg['attendance_threshold']) . '%)', $points);
    }
    $lowCourses = [];
    foreach ($attendance as $courseId => $a) {
        if ($a['total'] > 0 && $a['percent'] < $cfg['attendance_threshold']) {
            $lowCourses[] = ($courses[$courseId] ?? 'Course') . ' ' . num($a['percent']) . '%';
        }
    }
    if ($lowCourses) {
        $add('attendance_courses', 'Low attendance in ' . implode(', ', $lowCourses), min(15, 5 * count($lowCourses)));
    }

    // Marks
    $results = course_results($studentId, true);
    if ($results) {
        $avg = pct(array_sum(array_column($results, 'obtained')), array_sum(array_column($results, 'total')));
        if ($avg < $cfg['marks_threshold']) {
            $add('marks_average', 'Average marks ' . num($avg) . '% (pass mark ' . num($cfg['marks_threshold']) . '%)', 25);
        }
        $failing = array_filter($results, fn($c) => $c['percent'] < $cfg['marks_threshold']);
        if (count($failing) >= 2) {
            $add('marks_courses', 'Below pass mark in ' . count($failing) . ' courses: ' . implode(', ', array_column($failing, 'course_code')), 15);
        }
    }

    // Assignments
    $missed = array_filter(student_assignments($studentId),
        fn($a) => empty($a['submission_id']) && strtotime($a['deadline']) < time());
    if (count($missed) >= max(1, $cfg['missed_assignments'])) {
        $add('assignments_missed', count($missed) . ' assignments not submitted after the deadline', 20);
    } elseif (count($missed) === 1) {
        $add('assignments_missed', '1 assignment not submitted after the deadline', 8);
    }

    // Trend: compare the first and second half of this session's published assessments.
    $current = db_all(
        'SELECT r.title, SUM(r.obtained_marks) AS o, SUM(r.total_marks) AS t, MIN(r.created_at) AS d
         FROM results r WHERE r.student_id = ? AND r.academic_session_id = ? AND r.is_published = 1 GROUP BY r.title ORDER BY d',
        [$studentId, current_session_id()]);
    if (count($current) >= 2) {
        $half = intdiv(count($current), 2);
        $early = array_slice($current, 0, $half);
        $recent = array_slice($current, $half);
        $earlyPct = pct(array_sum(array_column($early, 'o')), array_sum(array_column($early, 't')));
        $recentPct = pct(array_sum(array_column($recent, 'o')), array_sum(array_column($recent, 't')));
        if ($earlyPct - $recentPct >= $cfg['decline_points']) {
            $add('marks_decline', 'Marks fell from ' . num($earlyPct) . '% to ' . num($recentPct) . '% in recent assessments', 15);
        }
    }

    $score = min(100, $score);
    $level = $score >= $cfg['high_score'] ? 'high' : ($score >= $cfg['moderate_score'] ? 'moderate' : 'low');
    return [
        'score' => $score,
        'level' => $level,
        'indicators' => $indicators,
        'attendance' => $overall['percent'],
        'marks' => $results ? pct(array_sum(array_column($results, 'obtained')), array_sum(array_column($results, 'total'))) : null,
        'missed' => count($missed),
    ];
}

/** Evaluate and store today's assessment (one row per student per day). */
function risk_snapshot(int $studentId): array
{
    $r = risk_evaluate($studentId);
    $existing = db_one('SELECT * FROM academic_risk_assessments WHERE student_id = ? AND assessment_date = ?', [$studentId, today()]);
    $data = [
        'risk_level' => $r['level'],
        'risk_score' => $r['score'],
        'indicators' => json_encode($r['indicators'], JSON_UNESCAPED_UNICODE),
    ];
    if ($existing) {
        if ($existing['risk_level'] !== $r['level']) {
            $data += ['review_status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null];
        }
        db_update('academic_risk_assessments', $data, 'id = ?', [$existing['id']]);
    } else {
        // Carry forward the latest review when the level has not changed.
        $previous = db_one('SELECT * FROM academic_risk_assessments WHERE student_id = ? ORDER BY assessment_date DESC LIMIT 1', [$studentId]);
        $carry = $previous && $previous['risk_level'] === $r['level'];
        db_insert('academic_risk_assessments', $data + [
            'student_id' => $studentId,
            'assessment_date' => today(),
            'review_status' => $carry ? $previous['review_status'] : 'pending',
            'review_note' => $carry ? $previous['review_note'] : null,
            'reviewed_by' => $carry ? $previous['reviewed_by'] : null,
            'reviewed_at' => $carry ? $previous['reviewed_at'] : null,
        ]);
    }
    return $r;
}

function risk_refresh(array $studentIds): void
{
    db_transaction(function () use ($studentIds) {
        foreach (array_unique($studentIds) as $id) {
            risk_snapshot((int)$id);
        }
    });
}

function risk_refresh_course(int $courseId): void
{
    risk_refresh(array_column(course_students($courseId), 'id'));
}

/** Latest stored assessment per student: student_id => row (indicators decoded). */
function risk_latest(array $studentIds): array
{
    if (!$studentIds) return [];
    $rows = db_all(
        'SELECT r.*, u.name AS reviewer_name FROM academic_risk_assessments r
         LEFT JOIN users u ON u.id = r.reviewed_by
         WHERE r.student_id IN (' . db_placeholders($studentIds) . ')
           AND r.assessment_date = (SELECT MAX(r2.assessment_date) FROM academic_risk_assessments r2 WHERE r2.student_id = r.student_id)',
        array_values($studentIds));
    $out = [];
    foreach ($rows as $row) {
        $row['indicators'] = json_decode((string)$row['indicators'], true) ?: [];
        $out[(int)$row['student_id']] = $row;
    }
    return $out;
}

function risk_badge(?array $risk): string
{
    if (!$risk) return badge('Not assessed', 'neutral');
    return badge(status_label($risk['risk_level'] ?? $risk['level']), status_tone($risk['risk_level'] ?? $risk['level']));
}
