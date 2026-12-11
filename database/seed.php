<?php
/**
 * Demo data for CampusOne. Dates are relative to the day you install, so
 * deadlines and timetables always look current.
 *
 * Every demo account uses the password in DEMO_PASSWORD.
 */

const DEMO_PASSWORD = 'Campus@123';

function seed_database(callable $log): void
{
    mt_srand(2026);
    db_transaction(function () use ($log) {
        seed_all($log);
    });
    $log('Calculating academic support indicators');
    risk_refresh(db_column('SELECT id FROM students'));
    seed_reviews();
}

function seed_rand(): float
{
    return mt_rand() / mt_getrandmax();
}

function seed_clamp(float $v, float $min, float $max): float
{
    return max($min, min($max, $v));
}

function seed_all(callable $log): void
{
    $now = now();
    $hash = password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT);
    $today = new DateTimeImmutable('today');
    $semStart = $today->modify('monday this week')->modify('-14 weeks');
    $semEnd = $semStart->modify('+22 weeks');
    $season = fn(DateTimeImmutable $d) => ((int)$d->format('n') >= 7 ? 'Fall ' : 'Spring ') . $d->format('Y');
    $prevStart = $semStart->modify('-28 weeks');
    $prevEnd = $semStart->modify('-3 weeks');
    $at = fn(DateTimeImmutable $d, string $time = '09:00') => $d->format('Y-m-d') . ' ' . $time . ':00';

    /* ------------------------------------------------ Roles & settings */
    $log('Roles, departments, programs, sessions');
    $roles = [];
    foreach (['student' => 'Enrolled students', 'teacher' => 'Faculty members', 'admin' => 'Administration staff'] as $name => $desc) {
        $roles[$name] = db_insert('roles', ['name' => $name, 'description' => $desc]);
    }
    foreach ([
        'risk_attendance_threshold' => '75', 'risk_marks_threshold' => '50', 'risk_missed_assignments' => '2',
        'risk_decline_points' => '15', 'risk_moderate_score' => '30', 'risk_high_score' => '60',
        'schema_version' => (string)SCHEMA_VERSION,
    ] as $k => $v) {
        db_insert('settings', ['setting_key' => $k, 'setting_value' => $v]);
    }

    $depts = [];
    foreach ([['CS', 'Computer Science'], ['IT', 'Information Technology'], ['SE', 'Software Engineering'], ['MATH', 'Mathematics']] as [$code, $name]) {
        $depts[$code] = db_insert('departments', ['name' => 'Department of ' . $name, 'code' => $code]);
    }
    $programs = [];
    foreach ([['BSCS', 'BS Computer Science', 'CS'], ['BSIT', 'BS Information Technology', 'IT'], ['BSSE', 'BS Software Engineering', 'SE'], ['BSMATH', 'BS Mathematics', 'MATH']] as [$code, $name, $dept]) {
        $programs[$code] = db_insert('programs', ['department_id' => $depts[$dept], 'name' => $name, 'code' => $code]);
    }
    $prevSession = db_insert('academic_sessions', ['name' => $season($prevStart), 'start_date' => $prevStart->format('Y-m-d'), 'end_date' => $prevEnd->format('Y-m-d'), 'is_current' => 0]);
    $session = db_insert('academic_sessions', ['name' => $season($semStart), 'start_date' => $semStart->format('Y-m-d'), 'end_date' => $semEnd->format('Y-m-d'), 'is_current' => 1]);

    $user = function (string $role, string $name, string $email, string $phone) use ($roles, $hash, $now): int {
        return db_insert('users', ['role_id' => $roles[$role], 'name' => $name, 'email' => $email, 'phone' => $phone,
            'password_hash' => $hash, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    };

    /* ---------------------------------------------------------- Staff */
    $log('Administrator and faculty');
    $adminUser = $user('admin', 'Sana Malik', 'admin@uos.edu.pk', '+92 48 9230811');
    $user('admin', 'Kamran Haider', 'registrar@uos.edu.pk', '+92 48 9230812');

    $teachers = [];      // key => ['id' => teacher id, 'user' => user id]
    $facultyList = [
        ['ayesha', 'Dr. Ayesha Khan', 'ayesha.khan', 'CS', 'Associate Professor', 'Artificial Intelligence'],
        ['usman', 'Dr. Usman Tariq', 'usman.tariq', 'CS', 'Assistant Professor', 'Database Systems'],
        ['hira', 'Ms. Hira Javed', 'hira.javed', 'CS', 'Lecturer', 'Web Engineering'],
        ['hamza', 'Mr. Hamza Riaz', 'hamza.riaz', 'CS', 'Lecturer', 'Operating Systems'],
        ['fatima', 'Dr. Fatima Noor', 'fatima.noor', 'SE', 'Assistant Professor', 'Software Quality'],
        ['zain', 'Mr. Zain Ul Abideen', 'zain.abideen', 'SE', 'Lecturer', 'Human-Computer Interaction'],
        ['bilal', 'Mr. Bilal Ahmed', 'bilal.ahmed', 'IT', 'Lecturer', 'Computer Networks'],
        ['saima', 'Dr. Saima Iqbal', 'saima.iqbal', 'MATH', 'Associate Professor', 'Linear Algebra'],
    ];
    foreach ($facultyList as $i => [$key, $name, $mail, $dept, $designation, $spec]) {
        $uid = $user('teacher', $name, $mail . '@uos.edu.pk', '+92 300 ' . (4410000 + $i * 731));
        $teachers[$key] = ['user' => $uid, 'id' => db_insert('teachers', [
            'user_id' => $uid, 'employee_number' => 'UOS-FAC-' . (101 + $i), 'department_id' => $depts[$dept],
            'designation' => $designation, 'specialization' => $spec])];
    }

    /* -------------------------------------------------------- Courses */
    $log('Courses, teaching assignments, timetable');
    $courses = [];   // code => ['id', 'teacher', 'credits']
    $courseList = [
        ['CS-3501', 'Web Technologies', 3, 'CS', 5, 'hira', 'HTML5, CSS3, JavaScript and server-side programming with PHP and MySQL.'],
        ['CS-3502', 'Artificial Intelligence', 3, 'CS', 5, 'ayesha', 'Search, knowledge representation, reasoning under uncertainty and an introduction to machine learning.'],
        ['CS-3503', 'Database Systems', 4, 'CS', 5, 'usman', 'Relational model, SQL, normalization, transactions and indexing, with a weekly lab.'],
        ['CS-3504', 'Operating Systems', 3, 'CS', 5, 'hamza', 'Processes, threads, scheduling, synchronization, memory management and file systems.'],
        ['CS-3505', 'Software Engineering', 3, 'CS', 5, 'fatima', 'Software process models, requirements, design, testing and project management.'],
        ['MATH-3506', 'Linear Algebra', 3, 'MATH', 5, 'saima', 'Matrices, vector spaces, linear transformations, eigenvalues and applications in computing.'],
        ['IT-3501', 'Computer Networks', 3, 'IT', 5, 'bilal', 'Network models, IP addressing, routing, transport protocols and network security basics.'],
        ['IT-3511', 'Introduction to Artificial Intelligence', 3, 'IT', 5, 'ayesha', 'Foundations of AI for IT students: problem solving, search and simple learning methods.'],
        ['SE-3501', 'Software Quality Engineering', 3, 'SE', 5, 'fatima', 'Quality models, reviews, testing strategies, metrics and quality assurance processes.'],
        ['SE-3502', 'Human-Computer Interaction', 3, 'SE', 5, 'zain', 'User-centred design, prototyping, usability evaluation and accessibility.'],
    ];
    foreach ($courseList as [$code, $title, $credits, $dept, $sem, $teacher, $desc]) {
        $id = db_insert('courses', ['course_code' => $code, 'title' => $title, 'credit_hours' => $credits, 'department_id' => $depts[$dept],
            'semester' => $sem, 'capacity' => 60, 'description' => $desc, 'status' => 'active']);
        db_insert('course_teachers', ['course_id' => $id, 'teacher_id' => $teachers[$teacher]['id'], 'academic_session_id' => $session]);
        $courses[$code] = ['id' => $id, 'teacher' => $teacher, 'credits' => $credits];
    }
    $pastCourses = [];
    foreach ([
        ['CS-2401', 'Data Structures and Algorithms', 4, 'CS', 'usman'],
        ['CS-2402', 'Computer Organization and Architecture', 3, 'CS', 'hamza'],
        ['CS-2403', 'Theory of Automata', 3, 'CS', 'ayesha'],
        ['MATH-2404', 'Probability and Statistics', 3, 'MATH', 'saima'],
    ] as [$code, $title, $credits, $dept, $teacher]) {
        $id = db_insert('courses', ['course_code' => $code, 'title' => $title, 'credit_hours' => $credits, 'department_id' => $depts[$dept],
            'semester' => 4, 'capacity' => 60, 'description' => null, 'status' => 'active']);
        db_insert('course_teachers', ['course_id' => $id, 'teacher_id' => $teachers[$teacher]['id'], 'academic_session_id' => $prevSession]);
        $pastCourses[$code] = $id;
    }

    // [course, day (1 = Mon), start, end, room] — checked for teacher, room and student clashes.
    $slots = [
        ['CS-3501', 1, '08:30', '10:00', 'CS-101'], ['CS-3501', 3, '08:30', '10:00', 'Lab-2'],
        ['CS-3502', 1, '10:00', '11:30', 'CS-101'], ['CS-3502', 4, '10:00', '11:30', 'CS-101'],
        ['CS-3503', 2, '08:30', '10:00', 'CS-102'], ['CS-3503', 4, '08:30', '10:00', 'Lab-2'],
        ['CS-3504', 2, '10:00', '11:30', 'CS-101'], ['CS-3504', 5, '08:30', '10:00', 'CS-101'],
        ['CS-3505', 3, '10:00', '11:30', 'CS-101'], ['CS-3505', 5, '10:00', '11:30', 'CS-102'],
        ['MATH-3506', 1, '11:30', '13:00', 'Main Hall B'], ['MATH-3506', 3, '11:30', '13:00', 'Main Hall B'],
        ['IT-3501', 2, '11:30', '13:00', 'IT-201'], ['IT-3501', 4, '11:30', '13:00', 'IT-201'],
        ['IT-3511', 2, '14:00', '15:30', 'IT-201'], ['IT-3511', 5, '11:30', '13:00', 'IT-201'],
        ['SE-3501', 1, '14:00', '15:30', 'SE-301'], ['SE-3501', 4, '14:00', '15:30', 'SE-301'],
        ['SE-3502', 2, '11:30', '13:00', 'SE-301'], ['SE-3502', 5, '14:00', '15:30', 'SE-301'],
    ];
    $slotIds = [];
    foreach ($slots as $i => [$code, $day, $start, $end, $room]) {
        $slotIds[$i] = db_insert('timetables', ['course_id' => $courses[$code]['id'], 'teacher_id' => $teachers[$courses[$code]['teacher']]['id'],
            'academic_session_id' => $session, 'classroom' => $room, 'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end]);
    }

    /* ------------------------------------------------------- Students */
    $log('Students and enrollments');
    $cohorts = [
        'CS' => ['BSCS', ['CS-3501', 'CS-3502', 'CS-3503', 'CS-3504', 'CS-3505', 'MATH-3506'], [
            'Ahmad Ibrahim', 'Ayesha Siddiqui', 'Muhammad Hassan', 'Fatima Zahra', 'Ali Raza', 'Zainab Akhtar', 'Hamza Shahid',
            'Maryam Tariq', 'Usman Ghani', 'Hafsa Iqbal', 'Abdullah Khalid', 'Mahnoor Fatima', 'Bilal Hussain', 'Iqra Javed']],
        'IT' => ['BSIT', ['IT-3501', 'IT-3511', 'CS-3501', 'MATH-3506'], [
            'Saad Ahmed', 'Areeba Khan', 'Talha Mehmood', 'Noor ul Ain', 'Faizan Ali', 'Kinza Rehman', 'Umer Farooq', 'Sidra Batool']],
        'SE' => ['BSSE', ['SE-3501', 'SE-3502', 'CS-3503', 'CS-3505'], [
            'Haris Qureshi', 'Eman Asif', 'Danish Kamal', 'Laiba Shah', 'Fahad Anwar', 'Rimsha Yousaf', 'Arslan Butt', 'Hira Saleem']],
    ];
    // Hand-picked profiles so the demo shows every support level.
    $profiles = [
        'Ahmad Ibrahim' => [0.80, 0.90, ['CS-3504' => 0.70]],
        'Usman Ghani' => [0.42, 0.60, [], true],
        'Talha Mehmood' => [0.46, 0.64, [], true],
        'Arslan Butt' => [0.50, 0.58, []],
        'Bilal Hussain' => [0.56, 0.72, []],
        'Kinza Rehman' => [0.55, 0.78, [], true],
        'Danish Kamal' => [0.58, 0.70, []],
        'Iqra Javed' => [0.62, 0.74, []],
    ];
    $students = [];  // id => profile
    $byName = [];
    $regCounter = ['CS' => 31, 'IT' => 12, 'SE' => 18];
    foreach ($cohorts as $dept => [$program, $courseCodes, $names]) {
        foreach ($names as $name) {
            $reg = $name === 'Ahmad Ibrahim' ? 'UOS-2024-CS-047' : sprintf('UOS-2024-%s-%03d', $dept, $regCounter[$dept]++);
            if ($reg === 'UOS-2024-CS-047' && $name !== 'Ahmad Ibrahim') $reg = sprintf('UOS-2024-%s-%03d', $dept, $regCounter[$dept]++);
            $parts = preg_split('/\s+/', strtolower($name));
            $email = $parts[0] . '.' . end($parts) . '@uos.edu.pk';
            $uid = $user('student', $name, $email, '+92 3' . mt_rand(0, 4) . mt_rand(0, 9) . ' ' . mt_rand(1000000, 9999999));
            $sid = db_insert('students', ['user_id' => $uid, 'registration_number' => $reg, 'department_id' => $depts[$dept],
                'program_id' => $programs[$program], 'semester' => 5, 'academic_session_id' => $session, 'enrollment_status' => 'enrolled']);
            $p = $profiles[$name] ?? [0.62 + seed_rand() * 0.3, 0.82 + seed_rand() * 0.15, []];
            $students[$sid] = ['user' => $uid, 'name' => $name, 'dept' => $dept, 'ability' => $p[0], 'attendance' => $p[1],
                'overrides' => $p[2], 'decline' => $p[3] ?? false, 'courses' => $courseCodes];
            $byName[$name] = $sid;
            foreach ($courseCodes as $code) {
                db_insert('enrollments', ['student_id' => $sid, 'course_id' => $courses[$code]['id'], 'academic_session_id' => $session,
                    'enrollment_status' => 'active', 'enrolled_at' => $at($semStart, '08:00')]);
            }
            if ($dept === 'CS') {
                foreach ($pastCourses as $code => $cid) {
                    db_insert('enrollments', ['student_id' => $sid, 'course_id' => $cid, 'academic_session_id' => $prevSession,
                        'enrollment_status' => 'completed', 'enrolled_at' => $at($prevStart, '08:00')]);
                    $score = round(seed_clamp($p[0] * 100 + 6 + (seed_rand() - 0.5) * 18, 35, 97));
                    db_insert('results', ['student_id' => $sid, 'course_id' => $cid, 'academic_session_id' => $prevSession, 'exam_type' => 'final',
                        'title' => 'Final Result', 'obtained_marks' => $score, 'total_marks' => 100, 'grade' => grade_for($score),
                        'entered_by' => $teachers['usman']['user'], 'is_published' => 1, 'published_at' => $at($prevEnd),
                        'created_at' => $at($prevEnd), 'updated_at' => $at($prevEnd)]);
                }
            }
        }
    }
    $courseStudents = [];
    foreach ($students as $sid => $s) {
        foreach ($s['courses'] as $code) $courseStudents[$code][] = $sid;
    }

    /* ----------------------------------------------------- Attendance */
    $log('Class sessions and attendance');
    $cancelDate = $semStart->modify('+9 weeks')->format('Y-m-d');      // a Monday
    $insSession = db()->prepare('INSERT INTO class_sessions (course_id, timetable_id, academic_session_id, session_date, start_time, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $insAttendance = db()->prepare('INSERT INTO attendance (class_session_id, student_id, status, marked_by, marked_at) VALUES (?, ?, ?, ?, ?)');
    foreach ($slots as $i => [$code, $day, $start]) {
        $teacherUser = $teachers[$courses[$code]['teacher']]['user'];
        for ($week = 0; $week < 20; $week++) {
            $date = $semStart->modify('+' . ($week * 7 + $day - 1) . ' days');
            if ($date >= $today) break;
            $ds = $date->format('Y-m-d');
            $cancelled = $code === 'CS-3502' && $ds === $cancelDate;
            $insSession->execute([$courses[$code]['id'], $slotIds[$i], $session, $ds, $start, $cancelled ? 'cancelled' : 'held', $teacherUser]);
            if ($cancelled) continue;
            $csid = (int)db()->lastInsertId();
            foreach ($courseStudents[$code] as $sid) {
                $p = $students[$sid]['overrides'][$code] ?? $students[$sid]['attendance'];
                $r = seed_rand();
                $status = $r < $p - 0.05 ? 'present' : ($r < $p ? 'late' : 'absent');
                $insAttendance->execute([$csid, $sid, $status, $teacherUser, $ds . ' ' . $start . ':00']);
            }
        }
    }

    /* ---------------------------------------------------- Assignments */
    $log('Assignments and submissions');
    $topics = [
        'CS-3501' => ['Semantic HTML5 portfolio page', 'Responsive layout with CSS Grid and Flexbox', 'PHP form handling with validation and sessions'],
        'CS-3502' => ['Uninformed search: BFS vs DFS report', 'A* search on a grid map', 'Naive Bayes spam classifier'],
        'CS-3503' => ['ER diagram for a library system', 'Normalization up to BCNF', 'Advanced SQL: joins, views and transactions'],
        'CS-3504' => ['CPU scheduling simulation', 'Producer–consumer with semaphores', 'Page replacement algorithms comparison'],
        'CS-3505' => ['Software requirements specification', 'UML use case and class diagrams', 'Test plan and test cases'],
        'MATH-3506' => ['Systems of linear equations', 'Vector spaces and subspaces', 'Eigenvalues and diagonalization'],
        'IT-3501' => ['IPv4 subnetting worksheet', 'Packet analysis with Wireshark', 'Small office network in Packet Tracer'],
        'IT-3511' => ['Applications of AI essay', 'State-space search problems', 'Decision tree on a small dataset'],
        'SE-3501' => ['Quality attributes analysis', 'Code review checklist', 'Unit testing with a coverage report'],
        'SE-3502' => ['Heuristic evaluation of a website', 'Paper prototype of a mobile app', 'Usability test plan'],
    ];
    $feedbackPool = ['Well structured and clearly explained.', 'Good work — add more detail to the analysis section.',
        'Correct approach, but check your edge cases.', 'Excellent presentation and references.', 'Meets the requirements; formatting needs care.',
        'Incomplete in places — review the lecture notes for part 2.', 'Strong understanding shown. Keep it up.'];
    $ungradedSecond = ['CS-3502', 'IT-3511', 'CS-3504'];
    $dueOffset = 2;
    foreach ($topics as $code => $list) {
        $cid = $courses[$code]['id'];
        $teacherId = $teachers[$courses[$code]['teacher']]['id'];
        $teacherUser = $teachers[$courses[$code]['teacher']]['user'];
        $deadlines = [
            $semStart->modify('+4 weeks +4 days')->format('Y-m-d') . ' 23:59:00',
            $semStart->modify('+9 weeks +4 days')->format('Y-m-d') . ' 23:59:00',
            $today->modify('+' . $dueOffset . ' days')->format('Y-m-d') . ' 23:59:00',
        ];
        $dueOffset = $dueOffset >= 9 ? 2 : $dueOffset + 1;
        foreach ($list as $n => $topic) {
            $total = $n === 2 ? 20 : 10;
            $created = date('Y-m-d H:i:s', strtotime($deadlines[$n]) - 12 * 86400);
            $aid = db_insert('assignments', ['course_id' => $cid, 'teacher_id' => $teacherId, 'academic_session_id' => $session,
                'title' => 'Assignment ' . ($n + 1) . ': ' . $topic,
                'description' => "Complete the task described in class for \"$topic\". Submit a single file with your name and registration number on the first page. Cite any sources you use.",
                'submission_format' => $n === 0 ? 'PDF' : 'PDF or ZIP', 'deadline' => $deadlines[$n], 'total_marks' => $total,
                'allow_late' => $n === 1 ? 0 : 1, 'created_at' => $created]);
            foreach ($courseStudents[$code] as $sid) {
                $s = $students[$sid];
                $future = $n === 2;
                $chance = $future ? 0.25 : seed_clamp(0.35 + $s['attendance'] * 0.7, 0, 0.99);
                if ($s['name'] === 'Ahmad Ibrahim') $chance = $future ? 0 : 1;
                if ($s['decline'] && $n === 1) $chance = 0.2;
                if (seed_rand() > $chance) continue;
                $late = !$future && seed_rand() < 0.08;
                $submitted = date('Y-m-d H:i:s', strtotime($deadlines[$n]) + ($late ? mt_rand(3600, 30 * 3600) : -mt_rand(3600, 72 * 3600)));
                if ($future) $submitted = date('Y-m-d H:i:s', time() - mt_rand(3600, 40 * 3600));
                $graded = !$future && !($n === 1 && in_array($code, $ungradedSecond, true));
                $marks = $graded ? round(seed_clamp($s['ability'] + (seed_rand() - 0.45) * 0.25, 0.3, 1.0) * $total * 2) / 2 : null;
                db_insert('assignment_submissions', ['assignment_id' => $aid, 'student_id' => $sid, 'file_path' => null,
                    'original_name' => strtolower(str_replace(' ', '_', $s['name'])) . '_a' . ($n + 1) . '.pdf', 'comments' => null,
                    'submitted_at' => $submitted, 'attempts' => 1, 'status' => $graded ? 'graded' : ($late ? 'late' : 'submitted'),
                    'marks' => $marks, 'feedback' => $graded ? $feedbackPool[mt_rand(0, count($feedbackPool) - 1)] : null,
                    'graded_by' => $graded ? $teacherUser : null,
                    'graded_at' => $graded ? date('Y-m-d H:i:s', strtotime($deadlines[$n]) + 6 * 86400) : null]);
            }
        }
    }

    /* -------------------------------------------------------- Results */
    $log('Quiz and midterm results');
    $assessments = [['quiz', 'Quiz 1', 10, 3], ['quiz', 'Quiz 2', 10, 6], ['midterm', 'Midterm', 30, 8]];
    $ins = db()->prepare('INSERT INTO results (student_id, course_id, academic_session_id, exam_type, title, obtained_marks, total_marks, grade, entered_by, is_published, published_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)');
    foreach ($courses as $code => $c) {
        $teacherUser = $teachers[$c['teacher']]['user'];
        foreach ($assessments as $k => [$type, $title, $total, $week]) {
            $when = $semStart->modify("+$week weeks +2 days")->format('Y-m-d') . ' 15:00:00';
            foreach ($courseStudents[$code] as $sid) {
                $s = $students[$sid];
                $factor = $s['decline'] ? [1.18, 0.95, 0.72][$k] : 1.0;
                $score = round(seed_clamp($s['ability'] * $factor + (seed_rand() - 0.5) * 0.22, 0.12, 1.0) * $total * 2) / 2;
                $ins->execute([$sid, $c['id'], $session, $type, $title, $score, $total, grade_for(pct($score, $total)), $teacherUser, $when, $when, $when]);
            }
        }
    }

    /* -------------------------------------------- Announcements & events */
    $log('Announcements, events, requests, notifications');
    $ann = [
        ['Welcome to the ' . $season($semStart) . ' session', 'Classes begin on ' . $semStart->format('l, d F') . '. Check your timetable on CampusOne and make sure your course enrollments are correct. Contact your department office for any enrollment issues.', 'general', $adminUser, 'all', null, $at($semStart->modify('-3 days'))],
        ['Midterm results published', 'Midterm marks for all courses are now available under Results. If you find a discrepancy, submit an examination complaint through Requests & Complaints within 7 days.', 'examination', $adminUser, 'role', 'student', $at($semStart->modify('+9 weeks'), '16:00')],
        ['AI class cancelled on ' . date('d M', strtotime($cancelDate)), 'The Artificial Intelligence lecture on ' . date('l, d F', strtotime($cancelDate)) . ' is cancelled due to a faculty meeting. A make-up session will be announced.', 'cancellation', $teachers['ayesha']['user'], 'course', (string)$courses['CS-3502']['id'], $at((new DateTimeImmutable($cancelDate))->modify('-1 day'), '18:00')],
        ['Timetable update: Database Systems lab', 'From this week, the Thursday Database Systems session is held in Lab-2 instead of CS-102.', 'timetable', $adminUser, 'department', (string)$depts['CS'], $at($today->modify('-12 days'), '11:00')],
        ['Assignment 3 posted: PHP form handling', 'Build a registration form with server-side validation, sessions and a confirmation page. Details and the marking rubric are on the Assignments page.', 'assignment', $teachers['hira']['user'], 'course', (string)$courses['CS-3501']['id'], $at($today->modify('-6 days'), '10:30')],
        ['Career Fair registrations open', 'Over 40 companies will join the Career Fair at the Main Auditorium. Register on the Events page to receive your entry pass.', 'event', $adminUser, 'all', null, $at($today->modify('-2 days'), '09:15')],
        ['Final examination schedule for semester 5', 'The final examination schedule has been released. Exams start in the last week of the session; seating plans will be shared a week before.', 'examination', $adminUser, 'semester', '5', $at($today->modify('-1 day'), '14:00')],
    ];
    foreach ($ann as [$title, $content, $cat, $by, $type, $value, $when]) {
        db_insert('announcements', ['title' => $title, 'content' => $content, 'category' => $cat, 'created_by' => $by,
            'target_type' => $type, 'target_value' => $value, 'published_at' => $when]);
    }

    $events = [
        ['AI & Machine Learning Workshop', 'Hands-on session on building and evaluating simple machine learning models in Python. Bring a laptop.', 'workshop', 'CS Seminar Hall', 5, '10:00', '13:00', 1, 60],
        ['Career Fair ' . $today->format('Y'), 'Meet recruiters from software houses, banks and telecom companies. Bring printed CVs.', 'career_fair', 'Main Auditorium', 7, '09:00', '16:00', 1, 300],
        ['Inter-Department Cricket Tournament', 'Annual T20 tournament between departments. Team registrations through department sports reps.', 'sports', 'University Sports Ground', 18, '13:00', '18:00', 0, null],
        ['Cybersecurity Awareness Seminar', 'Talk on phishing, password hygiene and safe use of public Wi-Fi.', 'seminar', 'Main Auditorium', -20, '11:00', '12:30', 0, null],
        ['Science & Technology Exhibition', 'Students showcase semester projects. Prizes for the top three projects in each category.', 'competition', 'Examination Hall Complex', 30, '09:30', '15:00', 1, 120],
    ];
    $eventIds = [];
    foreach ($events as [$title, $desc, $cat, $venue, $offset, $start, $end, $reg, $cap]) {
        $day = $today->modify(($offset >= 0 ? '+' : '') . $offset . ' days');
        $eventIds[] = db_insert('events', ['title' => $title, 'description' => $desc, 'category' => $cat, 'venue' => $venue,
            'starts_at' => $at($day, $start), 'ends_at' => $at($day, $end), 'requires_registration' => $reg, 'capacity' => $cap,
            'created_by' => $adminUser, 'created_at' => $at($today->modify('-10 days'))]);
    }
    foreach (array_keys($students) as $sid) {
        if (seed_rand() < 0.45) db_insert('event_registrations', ['event_id' => $eventIds[0], 'student_id' => $sid, 'registered_at' => $now]);
        if (seed_rand() < 0.6 || $sid === $byName['Ahmad Ibrahim']) db_insert('event_registrations', ['event_id' => $eventIds[1], 'student_id' => $sid, 'registered_at' => $now]);
    }

    /* ------------------------------------------------------- Requests */
    $hoursAgo = fn(int $h) => date('Y-m-d H:i:s', time() - $h * 3600);
    $requests = [
        ['Ahmad Ibrahim', 'request', 'transcript', 'Official transcript for ' . $season($prevStart), 'I need an official transcript of my previous semester for a scholarship application.',
            [['submitted', 480], ['under_review', 460, 'Forwarded to the Examination Branch.'], ['approved', 420, 'Transcript is ready for collection at the Examination Branch, Block C.'], ['resolved', 380, 'Collected by the student.']]],
        ['Ahmad Ibrahim', 'request', 'attendance_correction', 'Attendance correction for Operating Systems', 'I was marked absent in the last Operating Systems class but I attended. I can share the lab sign-in sheet as proof.',
            [['submitted', 70], ['under_review', 50, 'Checking with the course instructor.']]],
        ['Hafsa Iqbal', 'complaint', 'infrastructure', 'Projector not working in CS-101', 'The projector in CS-101 turns off after a few minutes, which disrupts morning lectures.', [['submitted', 20]]],
        ['Talha Mehmood', 'request', 'leave', 'Medical leave for five days', 'I was unwell last week and could not attend classes. Please approve medical leave for five days.',
            [['submitted', 140], ['under_review', 120], ['more_info', 110, 'Please attach a medical certificate signed by a registered doctor.']]],
        ['Areeba Khan', 'complaint', 'examination', 'Midterm marks discrepancy in Computer Networks', 'My midterm total appears as 14/30, but the marked paper shows 19/30.',
            [['submitted', 300], ['under_review', 290], ['approved', 260, 'Marks re-checked and corrected by the instructor.'], ['resolved', 250, 'Corrected marks are visible on the Results page.']]],
        ['Haris Qureshi', 'request', 'course_enrollment', 'Enrollment in Artificial Intelligence elective', 'I would like to take Artificial Intelligence as an elective this semester.',
            [['submitted', 600], ['under_review', 590], ['rejected', 560, 'The course is at capacity this session. You can apply again next session.']]],
        ['Bilal Hussain', 'complaint', 'facilities', 'Wi-Fi unavailable on Library second floor', 'The campus Wi-Fi has not worked on the library second floor for three days.', [['submitted', 6]]],
        ['Mahnoor Fatima', 'request', 'technical_support', 'Cannot open assignment attachment', 'The attachment for the Database Systems assignment does not open on my phone.',
            [['submitted', 30], ['under_review', 26, 'Asked IT to check the file format.']]],
    ];
    foreach ($requests as [$name, $kind, $cat, $subject, $desc, $history]) {
        $sid = $byName[$name];
        $created = $hoursAgo($history[0][1]);
        $last = end($history);
        $rid = db_insert('requests', ['student_id' => $sid, 'kind' => $kind, 'category' => $cat, 'subject' => $subject, 'description' => $desc,
            'status' => $last[0], 'assigned_department_id' => in_array($cat, ['transcript', 'examination'], true) ? null : $depts['CS'],
            'response' => $last[2] ?? null, 'created_at' => $created, 'updated_at' => $hoursAgo($last[1])]);
        $from = null;
        foreach ($history as $h) {
            db_insert('request_history', ['request_id' => $rid, 'from_status' => $from, 'to_status' => $h[0], 'note' => $h[2] ?? null,
                'changed_by' => $h[0] === 'submitted' ? $students[$sid]['user'] : $adminUser, 'changed_at' => $hoursAgo($h[1])]);
            $from = $h[0];
        }
    }

    /* -------------------------------------------------- Notifications */
    $ahmad = $students[$byName['Ahmad Ibrahim']]['user'];
    foreach ([
        [$ahmad, 'New assignment in Web Technologies', 'Assignment 3: PHP form handling with validation and sessions has been posted.', 'student/assignments.php', 144, 1],
        [$ahmad, 'Midterm results published', 'Your midterm marks are available on the Results page.', 'student/results.php', 900, 1],
        [$ahmad, 'Attendance below 75% in CS-3504', 'Your attendance in Operating Systems has dropped below the required minimum.', 'student/attendance.php', 30, 0],
        [$ahmad, 'Request under review', 'Your request "Attendance correction for Operating Systems" is now under review.', 'student/requests.php', 50, 0],
        [$ahmad, 'Career Fair registration confirmed', 'You are registered for the Career Fair. Bring your student card.', 'events.php', 20, 0],
        [$teachers['ayesha']['user'], 'New submissions to review', 'Assignment 2 in Artificial Intelligence has submissions waiting for grading.', 'teacher/assignments.php', 48, 0],
        [$adminUser, 'New complaint submitted', 'Wi-Fi unavailable on Library second floor', 'admin/requests.php', 6, 0],
    ] as [$uid, $title, $msg, $link, $h, $read]) {
        db_insert('notifications', ['user_id' => $uid, 'title' => $title, 'message' => $msg, 'link' => $link, 'is_read' => $read, 'created_at' => $hoursAgo($h)]);
    }

    foreach ([
        [$adminUser, 'session.create', 'academic_session', $session, ['name' => $season($semStart)], 2400],
        [$teachers['hira']['user'], 'assignment.create', 'assignment', null, ['course' => 'CS-3501'], 144],
        [$adminUser, 'request.status', 'request', 1, ['to' => 'resolved'], 380],
    ] as [$uid, $action, $type, $id, $details, $h]) {
        db_insert('audit_logs', ['user_id' => $uid, 'action' => $action, 'entity_type' => $type, 'entity_id' => $id,
            'details' => json_encode($details), 'ip_address' => '127.0.0.1', 'created_at' => $hoursAgo($h)]);
    }
}

/** A couple of support cases that a teacher has already reviewed. */
function seed_reviews(): void
{
    $ayesha = (int)db_value("SELECT id FROM users WHERE email = 'ayesha.khan@uos.edu.pk'");
    $usman = db_value("SELECT s.id FROM students s JOIN users u ON u.id = s.user_id WHERE u.name = 'Usman Ghani'");
    if ($usman) {
        db_update('academic_risk_assessments', ['review_status' => 'action_planned', 'reviewed_by' => $ayesha, 'reviewed_at' => now(),
            'review_note' => 'Met the student after class. Agreed on weekly check-ins and a catch-up plan for missed assignments.'],
            'student_id = ?', [$usman]);
    }
}
