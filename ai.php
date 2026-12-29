<?php
// The "AI" of this project. It uses simple if/else rules on the student's own data.

// Check every course of a student and return attendance, marks and advice
function analyse_student($student_id)
{
    $courses = query("SELECT courses.id, courses.name, courses.teacher_id,
            (SELECT ROUND(AVG(status = 'Present') * 100) FROM attendance
             WHERE course_id = courses.id AND student_id = enrollments.student_id) AS attendance,
            (SELECT sessional + midterm + final FROM results
             WHERE course_id = courses.id AND student_id = enrollments.student_id) AS total
        FROM courses JOIN enrollments ON enrollments.course_id = courses.id
        WHERE enrollments.student_id = ? ORDER BY courses.name", [$student_id])->fetchAll();

    foreach ($courses as $i => $c) {
        $low_attendance = $c['attendance'] !== null && $c['attendance'] < 75;
        $low_marks = $c['total'] !== null && $c['total'] < 50;

        if ($low_attendance && $low_marks) {
            $advice = 'Attendance and marks are both low. Attend every class and meet the teacher.';
        } elseif ($low_attendance) {
            $advice = 'Attendance is below 75%. Do not miss more classes.';
        } elseif ($low_marks) {
            $advice = 'Marks are below 50. Study this course for 1 hour every day.';
        } elseif ($c['total'] !== null && $c['total'] < 70) {
            $advice = 'Fair result. Practise old papers to improve.';
        } elseif ($c['attendance'] === null && $c['total'] === null) {
            $advice = 'No data yet.';
        } else {
            $advice = 'Going well. Keep it up.';
        }

        $courses[$i]['advice'] = $advice;
        $courses[$i]['needs_support'] = $low_attendance || $low_marks;
    }
    return $courses;
}

// Find a word in the question and answer from the student's data
function answer_question($question, $student_id)
{
    $question = strtolower($question);
    $courses = analyse_student($student_id);
    $lines = [];

    if (str_contains($question, 'attendance')) {
        foreach ($courses as $c) {
            $lines[] = $c['name'] . ': ' . ($c['attendance'] === null ? 'no classes yet' : $c['attendance'] . '%');
        }
    } elseif (str_contains($question, 'mark') || str_contains($question, 'result')) {
        foreach ($courses as $c) {
            $lines[] = $c['name'] . ': ' . ($c['total'] === null ? 'no result yet' : $c['total'] . '/100, grade ' . grade($c['total']));
        }
    } elseif (str_contains($question, 'assignment')) {
        $list = query('SELECT title, due_date FROM assignments
            JOIN enrollments ON enrollments.course_id = assignments.course_id
            WHERE enrollments.student_id = ? AND due_date >= CURDATE()
            AND assignments.id NOT IN (SELECT assignment_id FROM submissions WHERE student_id = ?)',
            [$student_id, $student_id]);
        foreach ($list as $a) {
            $lines[] = $a['title'] . ' is due on ' . $a['due_date'];
        }
        if (!$lines) {
            $lines[] = 'You have no assignment to submit.';
        }
    } elseif (str_contains($question, 'study') || str_contains($question, 'plan') || str_contains($question, 'weak')) {
        foreach ($courses as $c) {
            $lines[] = $c['name'] . ': ' . $c['advice'];
        }
    } else {
        $lines[] = 'Please ask about attendance, marks, assignments or a study plan.';
    }
    return $lines ?: ['You are not enrolled in any course yet.'];
}
