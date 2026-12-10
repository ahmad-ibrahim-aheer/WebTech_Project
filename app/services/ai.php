<?php
/**
 * AI-powered student assistant.
 *
 * Flow (SRS 4.3): the student is authenticated by session → only that student's
 * records are loaded → identifying details (email, registration number) are left
 * out → the context goes to the model → the answer is returned and logged.
 *
 * With an Anthropic API key configured, answers come from Claude (raw HTTPS via
 * PHP's curl extension). Without one — or if the call fails — a rule-based engine
 * answers the common questions directly from the database, so the assistant never
 * invents attendance, marks or deadlines.
 */

function ai_enabled(): bool
{
    return (string)config('ai.api_key') !== '' && function_exists('curl_init');
}

/** Everything the assistant may know about the signed-in student. Keys starting with "_" stay on the server. */
function ai_student_context(array $user): array
{
    $s = $user['student'];
    $sid = (int)$s['id'];
    $cfg = risk_settings();
    $courses = student_courses($sid);
    $attendance = attendance_summary($sid);
    $results = course_results($sid, true);
    $risk = risk_latest([$sid])[$sid] ?? null;

    $courseRows = [];
    foreach ($courses as $c) {
        $cid = (int)$c['id'];
        $a = $attendance[$cid] ?? null;
        $r = $results[$cid] ?? null;
        $courseRows[] = [
            'code' => $c['course_code'],
            'title' => $c['title'],
            'credit_hours' => (int)$c['credit_hours'],
            'teacher' => $c['teacher_name'],
            'attendance_percent' => $a['percent'] ?? null,
            'classes_attended' => $a['attended'] ?? 0,
            'classes_held' => $a['total'] ?? 0,
            'marks_percent' => $r['percent'] ?? null,
            'grade_so_far' => $r['grade'] ?? null,
            'assessments' => $r ? array_map(fn($i) => $i['title'] . ': ' . num($i['obtained_marks']) . '/' . num($i['total_marks']), $r['items']) : [],
        ];
    }

    $assignmentRows = [];
    foreach (student_assignments($sid) as $a) {
        $assignmentRows[] = [
            'course' => $a['course_code'],
            'title' => $a['title'],
            'deadline' => date('D d M Y, g:i A', strtotime($a['deadline'])),
            'status' => assignment_state($a),
            'marks' => $a['marks'] !== null ? num($a['marks']) . '/' . num($a['total_marks']) : null,
            '_deadline' => $a['deadline'],
            '_allow_late' => (int)$a['allow_late'],
        ];
    }

    $slots = timetable_for_student($sid);
    $week = array_map(fn($t) => day_name((int)$t['day_of_week']) . ' ' . $t['start_time'] . '–' . $t['end_time'] . ': '
        . $t['course_code'] . ' ' . $t['title'] . ' (' . $t['classroom'] . ')', $slots);

    return [
        'first_name' => first_name($user['name']),
        'program' => $s['program_name'],
        'semester' => (int)$s['semester'],
        'academic_session' => $s['session_name'],
        'now' => date('l, d F Y, g:i A'),
        'attendance_minimum_percent' => $cfg['attendance_threshold'],
        'pass_mark_percent' => $cfg['marks_threshold'],
        'overall_attendance_percent' => overall_attendance($attendance)['percent'],
        'projected_gpa' => gpa_for($results),
        'courses' => $courseRows,
        'assignments' => $assignmentRows,
        'weekly_timetable' => $week,
        'academic_concern' => $risk ? ['level' => $risk['risk_level'], 'reasons' => array_column($risk['indicators'], 'label')] : null,
        '_slots' => $slots,
    ];
}

/** Remove server-only keys before sending context to an external model. */
function ai_public_context(array $ctx): array
{
    $clean = [];
    foreach ($ctx as $key => $value) {
        if (is_string($key) && str_starts_with($key, '_')) continue;
        $clean[$key] = is_array($value) ? ai_public_context($value) : $value;
    }
    return $clean;
}

/**
 * Answer a student's question. Returns ['answer' => text, 'html' => safe HTML, 'source' => 'llm'|'rules'].
 */
function ai_answer(array $user, string $question): array
{
    $question = mb_substr(trim($question), 0, 1000);
    $ctx = ai_student_context($user);
    $history = array_slice($_SESSION['ai_history'] ?? [], -6);

    $answer = null;
    $source = 'rules';
    if (ai_enabled()) {
        $answer = ai_claude_answer($ctx, $question, $history);
        if ($answer !== null) {
            $source = 'llm';
        }
    }
    if ($answer === null) {
        $answer = ai_rules_answer($ctx, $question);
    }

    $_SESSION['ai_history'][] = ['q' => $question, 'a' => mb_substr($answer, 0, 2000)];
    $_SESSION['ai_history'] = array_slice($_SESSION['ai_history'], -10);
    db_insert('ai_interactions', ['user_id' => $user['id'], 'question' => $question, 'answer' => $answer, 'source' => $source, 'created_at' => now()]);

    return ['answer' => $answer, 'html' => render_rich_text($answer), 'source' => $source];
}

/** Call the Claude Messages API. Returns the answer text, or null if the call fails. */
function ai_claude_answer(array $ctx, string $question, array $history): ?string
{
    $system = "You are the CampusOne Assistant, an AI study assistant for students of " . config('institution') . ".\n"
        . "Rules:\n"
        . "- For facts about this student (attendance, marks, grades, deadlines, timetable) use ONLY the data inside <student_data>. "
        . "Never invent or estimate records that are not there; if something is missing, say so and suggest who to ask.\n"
        . "- You give guidance, not official decisions. Do not promise grades, exemptions or approvals; point to the teacher or administration for those.\n"
        . "- You may use general knowledge to explain course concepts and study techniques.\n"
        . "- Keep answers short and practical: a one-line answer first, then at most 6 bullet points.\n"
        . "- Format with plain text, **bold**, '-' bullets and numbered lists only. No tables, no headings above level 3.\n"
        . "- The 'academic_concern' field is a rule-based support indicator, not a judgement; mention it gently and only when relevant.";

    $convo = '';
    foreach ($history as $turn) {
        $convo .= "Student: " . $turn['q'] . "\nAssistant: " . $turn['a'] . "\n\n";
    }
    $content = "<student_data>\n" . json_encode(ai_public_context($ctx), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n</student_data>\n\n"
        . ($convo !== '' ? "<recent_conversation>\n" . trim($convo) . "\n</recent_conversation>\n\n" : '')
        . "Student's question: " . $question;

    $body = [
        'model' => config('ai.model'),
        'max_tokens' => 16000,
        'system' => $system,
        'output_config' => ['effort' => config('ai.effort', 'low')],
        'fallbacks' => 'default',
        'messages' => [['role' => 'user', 'content' => $content]],
    ];

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => (int)config('ai.timeout', 90),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-api-key: ' . config('ai.api_key'),
            'anthropic-version: 2026-10-21',
            'anthropic-beta: server-side-fallback-2026-07-01',
        ],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $status !== 200) {
        error_log('CampusOne AI request failed: HTTP ' . $status . ' ' . $error . ' ' . substr((string)$raw, 0, 500));
        return null;
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return null;
    }
    if (($data['stop_reason'] ?? '') === 'refusal') {
        return "I can't help with that request. For questions about your studies, try asking about your courses, attendance, marks or deadlines.";
    }
    $text = '';
    foreach ($data['content'] ?? [] as $block) {
        if (($block['type'] ?? '') === 'text') {
            $text .= $block['text'];
        }
    }
    $text = trim($text);
    return $text !== '' ? $text : null;
}

/* ===================================================== Rule-based engine */

function ai_rules_answer(array $ctx, string $question): string
{
    $q = mb_strtolower($question);
    $has = function (string ...$words) use ($q): bool {
        foreach ($words as $w) {
            if (str_contains($q, $w)) return true;
        }
        return false;
    };

    if ($has('study plan', 'study timetable', 'study schedule', 'revision plan', 'plan my week', 'study routine', 'timetable for study', 'prepare a study')) {
        return ai_rule_study_plan($ctx);
    }
    if ($has('attendance', 'absent', 'absence', 'bunk', 'classes missed', 'missed class')) return ai_rule_attendance($ctx);
    if ($has('assignment', 'due', 'deadline', 'homework', 'submission', 'submit')) return ai_rule_assignments($ctx);
    if ($has('attention', 'weak', 'improve', 'focus', 'struggl', 'risk', 'concern', 'better', 'tips', 'advice')) return ai_rule_improve($ctx);
    if ($has('result', 'marks', 'grade', 'gpa', 'score', 'quiz', 'midterm', 'exam')) return ai_rule_results($ctx);
    if ($has('timetable', 'schedule', 'class today', 'classes today', 'today', 'tomorrow', 'next class', 'lecture')) {
        return ai_rule_schedule($ctx, $has('tomorrow'));
    }
    if ($has('summar', 'progress', 'overview', 'how am i', 'how i am', 'report')) return ai_rule_summary($ctx);
    if ($has('explain', 'what is', 'what are', 'define', 'how does', 'how do', 'teach me', 'topic')) return ai_rule_concept($ctx);
    return ai_rule_help($ctx, (bool)preg_match('/\b(hi|hello|hey|salam|assalam|aoa)\b/u', $q) || $has('help', 'what can you'));
}

function ai_rule_help(array $ctx, bool $greeting): string
{
    return ($greeting ? 'Hi ' . $ctx['first_name'] . "! I can answer questions from your academic records.\n\n" : "I'm not sure I understood that. Here is what I can help with:\n\n")
        . "- **Attendance** — \"What is my attendance percentage?\"\n"
        . "- **Deadlines** — \"What assignments are due this week?\"\n"
        . "- **Results** — \"How are my marks so far?\"\n"
        . "- **Focus areas** — \"Which subjects need more attention?\"\n"
        . "- **Planning** — \"Help me prepare a study timetable.\"\n"
        . "- **Schedule** — \"What classes do I have today?\"\n"
        . "- **Summary** — \"Summarize my recent academic progress.\"";
}

function ai_rule_attendance(array $ctx): string
{
    $min = (float)$ctx['attendance_minimum_percent'];
    $held = array_sum(array_column($ctx['courses'], 'classes_held'));
    $attended = array_sum(array_column($ctx['courses'], 'classes_attended'));
    if ($held === 0) {
        return 'No attendance has been recorded for your courses yet this session.';
    }
    $out = '**Your overall attendance is ' . num($ctx['overall_attendance_percent']) . "%** ($attended of $held classes). The minimum required is " . num($min) . "%.\n\n";
    $low = 0;
    foreach ($ctx['courses'] as $c) {
        if (!$c['classes_held']) continue;
        $line = '- **' . $c['code'] . ' ' . $c['title'] . ':** ' . num($c['attendance_percent']) . '% (' . $c['classes_attended'] . '/' . $c['classes_held'] . ')';
        if ($c['attendance_percent'] < $min) {
            $low++;
            $need = classes_needed($c['classes_attended'], $c['classes_held'], $min);
            $line .= ' — below ' . num($min) . "%; attend the next $need class" . ($need === 1 ? '' : 'es') . ' in a row to recover.';
        }
        $out .= $line . "\n";
    }
    $out .= "\n" . ($low ? "Focus on the course" . ($low > 1 ? 's' : '') . " marked above. Late arrivals count as attended." : 'You are above the minimum in every course. Keep it up!');
    return $out;
}

function ai_rule_assignments(array $ctx): string
{
    $soon = $later = $overdue = $graded = [];
    $week = time() + 7 * 86400;
    foreach ($ctx['assignments'] as $a) {
        $line = '- **' . $a['course'] . ' · ' . $a['title'] . '** — ' . $a['deadline'];
        if ($a['status'] === 'pending') {
            $line .= ' (' . deadline_label($a['_deadline']) . ')';
            if (strtotime($a['_deadline']) <= $week) {
                $soon[] = $line;
            } else {
                $later[] = $line;
            }
        } elseif (in_array($a['status'], ['overdue', 'missed'], true)) {
            $overdue[] = $line . ($a['status'] === 'overdue' ? ' — late submission still accepted' : ' — closed');
        } elseif ($a['status'] === 'graded') {
            $graded[] = '- **' . $a['course'] . ' · ' . $a['title'] . ':** ' . $a['marks'];
        }
    }
    $out = $soon ? "**Due in the next 7 days:**\n" . implode("\n", $soon) . "\n\n" : "Nothing is due in the next 7 days.\n\n";
    if ($later) $out .= "**Later this session:**\n" . implode("\n", $later) . "\n\n";
    if ($overdue) $out .= "**Not submitted after the deadline:**\n" . implode("\n", $overdue) . "\n\n";
    if ($graded) $out .= "**Recently graded:**\n" . implode("\n", array_slice($graded, -3)) . "\n\n";
    $out .= 'Submit from the Assignments page. Start the nearest deadline first.';
    return trim($out);
}

function ai_rule_results(array $ctx): string
{
    $withMarks = array_values(array_filter($ctx['courses'], fn($c) => $c['marks_percent'] !== null));
    if (!$withMarks) {
        return 'No marks have been published for your courses yet. Check back after your first quizzes are graded.';
    }
    usort($withMarks, fn($a, $b) => $b['marks_percent'] <=> $a['marks_percent']);
    $out = '**Published marks so far**' . ($ctx['projected_gpa'] !== null ? ' — projected GPA **' . number_format($ctx['projected_gpa'], 2) . '/4.00**' : '') . ":\n\n";
    foreach ($withMarks as $c) {
        $out .= '- **' . $c['code'] . ' ' . $c['title'] . ':** ' . num($c['marks_percent']) . '% (' . $c['grade_so_far'] . ') — ' . implode(', ', $c['assessments']) . "\n";
    }
    $best = $withMarks[0];
    $worst = end($withMarks);
    $out .= "\nStrongest: **" . $best['title'] . '**. ';
    if ($worst['code'] !== $best['code']) {
        $out .= 'Needs the most work: **' . $worst['title'] . '**.';
    }
    $out .= "\n\nThese figures use published assessments only; your final grades also depend on the remaining exams.";
    return $out;
}

/** Courses ordered from weakest to strongest (marks weigh 60%, attendance 40%). */
function ai_weak_courses(array $ctx): array
{
    $courses = $ctx['courses'];
    foreach ($courses as &$c) {
        $c['_score'] = 0.6 * ($c['marks_percent'] ?? 70) + 0.4 * ($c['attendance_percent'] ?? 90);
    }
    usort($courses, fn($a, $b) => $a['_score'] <=> $b['_score']);
    return $courses;
}

function ai_rule_improve(array $ctx): string
{
    $min = (float)$ctx['attendance_minimum_percent'];
    $pass = (float)$ctx['pass_mark_percent'];
    $out = '';
    $flagged = 0;
    foreach (array_slice(ai_weak_courses($ctx), 0, 3) as $c) {
        $reasons = [];
        if ($c['marks_percent'] !== null && $c['marks_percent'] < 65) {
            $reasons[] = 'marks ' . num($c['marks_percent']) . '%' . ($c['marks_percent'] < $pass ? ' (below the pass mark)' : '');
        }
        if ($c['attendance_percent'] !== null && $c['attendance_percent'] < $min + 5) {
            $reasons[] = 'attendance ' . num($c['attendance_percent']) . '%';
        }
        if (!$reasons) continue;
        $flagged++;
        $out .= '- **' . $c['code'] . ' ' . $c['title'] . '** — ' . implode(', ', $reasons) . '. ';
        $out .= ($c['attendance_percent'] !== null && $c['attendance_percent'] < $min)
            ? 'Attend every class until you are back above ' . num($min) . "%, and ask {$c['teacher']} for the notes you missed.\n"
            : 'Revise the topics from your lowest assessment (' . ($c['assessments'] ? end($c['assessments']) : 'recent work') . ") and practise past questions.\n";
    }
    $overdue = array_filter($ctx['assignments'], fn($a) => $a['status'] === 'overdue');
    if ($overdue) {
        $flagged++;
        $out .= '- **Late work:** ' . count($overdue) . ' assignment' . (count($overdue) > 1 ? 's are' : ' is') . " overdue but still accepted — submitting late beats a zero.\n";
    }
    if (!$flagged) {
        return 'You are doing well across all courses — no subject is below the attendance or marks thresholds. To stay ahead, '
            . "review each week's lectures on the weekend and start assignments as soon as they are posted.";
    }
    $head = "**These subjects need the most attention:**\n\n";
    if ($ctx['academic_concern'] && $ctx['academic_concern']['level'] !== 'low') {
        $head = 'Your academic support indicator is **' . status_label($ctx['academic_concern']['level']) . "**. It is a guide, not a judgement — here is where to focus:\n\n";
    }
    return $head . $out . "\n**Habits that help:** 25-minute focused study blocks, a short weekly review of each course, and asking questions in office hours early.";
}

function ai_rule_schedule(array $ctx, bool $tomorrow): string
{
    $day = (int)date('N', $tomorrow ? strtotime('+1 day') : time());
    $label = $tomorrow ? 'tomorrow (' . day_name($day) . ')' : 'today (' . day_name($day) . ')';
    $slots = slots_for_day($ctx['_slots'], $day);
    if (!$slots) {
        $next = null;
        for ($i = 1; $i <= 7 && !$next; $i++) {
            $d = (($day - 1 + $i) % 7) + 1;
            $s = slots_for_day($ctx['_slots'], $d);
            if ($s) $next = [$d, $s[0]];
        }
        return "You have no classes $label." . ($next ? ' Your next class is **' . $next[1]['course_code'] . ' ' . $next[1]['title'] . '** on ' . day_name($next[0]) . ' at ' . fmt_time($next[1]['start_time']) . '.' : '');
    }
    $out = "**Your classes $label:**\n\n";
    foreach ($slots as $s) {
        $out .= '- **' . fmt_time($s['start_time']) . '–' . fmt_time($s['end_time']) . ':** ' . $s['course_code'] . ' ' . $s['title'] . ' in ' . $s['classroom'] . ' with ' . $s['teacher_name'] . "\n";
    }
    return trim($out);
}

function ai_rule_study_plan(array $ctx): string
{
    $courses = ai_weak_courses($ctx);
    if (!$courses) {
        return 'You are not enrolled in any courses yet, so there is nothing to plan.';
    }
    // Weakest two courses get three sessions a week, the others one or two.
    $queue = [];
    foreach ($courses as $i => $c) {
        $times = $i < 2 ? 3 : ($i < 4 ? 2 : 1);
        for ($k = 0; $k < $times; $k++) $queue[] = $c;
    }
    $deadlines = array_values(array_filter($ctx['assignments'], fn($a) => $a['status'] === 'pending' && strtotime($a['_deadline']) <= time() + 7 * 86400));

    $out = "**A study plan for the next 7 days** (weakest subjects get more time):\n\n";
    $qi = 0;
    for ($i = 0; $i < 7; $i++) {
        $ts = strtotime("+$i day");
        $dayNum = (int)date('N', $ts);
        $classes = count(slots_for_day($ctx['_slots'], $dayNum));
        $parts = [];
        foreach ($deadlines as $a) {
            $dueDay = date('Y-m-d', strtotime($a['_deadline']));
            if ($dueDay === date('Y-m-d', strtotime('+1 day', $ts)) || ($i === 0 && $dueDay === date('Y-m-d', $ts))) {
                $parts[] = 'finish **' . $a['course'] . ' ' . $a['title'] . '** (due ' . $a['deadline'] . ')';
            }
        }
        $blocks = $dayNum === 7 ? 1 : ($classes >= 3 ? 1 : 2);
        for ($b = 0; $b < $blocks && $queue; $b++) {
            $c = $queue[$qi % count($queue)];
            $qi++;
            $parts[] = $c['code'] . ' ' . $c['title'];
        }
        $when = $dayNum === 7 ? '11:00 AM–12:30 PM' : ($blocks === 1 ? '6:00–7:30 PM' : '5:00–6:30 PM and 8:00–9:00 PM');
        $out .= ($i + 1) . '. **' . date('l', $ts) . "** ($when): " . implode('; ', $parts) . ($dayNum === 7 ? ' — then a 20-minute review of the whole week' : '') . "\n";
    }
    return $out . "\nEach block: 10 minutes reviewing notes, 50 minutes of practice questions, a short break. Adjust the times around your other commitments.";
}

function ai_rule_summary(array $ctx): string
{
    $pending = count(array_filter($ctx['assignments'], fn($a) => $a['status'] === 'pending'));
    $overdue = count(array_filter($ctx['assignments'], fn($a) => $a['status'] === 'overdue'));
    $marks = array_filter($ctx['courses'], fn($c) => $c['marks_percent'] !== null);
    $out = '**Your progress this session (' . $ctx['academic_session'] . "):**\n\n";
    $out .= '- **Attendance:** ' . num($ctx['overall_attendance_percent']) . '% overall (minimum ' . num($ctx['attendance_minimum_percent']) . "%)\n";
    if ($marks) {
        $sorted = ai_weak_courses(['courses' => array_values($marks)]);
        $out .= '- **Marks:** projected GPA ' . number_format((float)$ctx['projected_gpa'], 2) . '/4.00; strongest in ' . end($sorted)['title'] . ', weakest in ' . $sorted[0]['title'] . "\n";
    } else {
        $out .= "- **Marks:** nothing published yet\n";
    }
    $out .= "- **Assignments:** $pending pending" . ($overdue ? ", $overdue overdue" : '') . "\n";
    if ($ctx['academic_concern']) {
        $out .= '- **Support indicator:** ' . status_label($ctx['academic_concern']['level'])
            . ($ctx['academic_concern']['reasons'] ? ' — ' . implode('; ', $ctx['academic_concern']['reasons']) : '') . "\n";
    }
    return $out . "\nAsk me \"Which subjects need more attention?\" for specific next steps.";
}

function ai_rule_concept(array $ctx): string
{
    $list = implode(', ', array_map(fn($c) => $c['title'], $ctx['courses']));
    return "Explaining course topics needs the AI model, which is not connected on this server yet (an administrator can add an API key in the configuration).\n\n"
        . "Meanwhile I can still help with your attendance, marks, deadlines and a study plan. For concepts in $list, "
        . 'check the material your teachers attached to assignments, or ask in office hours.';
}

/* ====================================================== Recommendations */

/** Short, data-based recommendations for the student dashboard. */
function ai_recommendations(array $user, ?array $ctx = null): array
{
    $ctx ??= ai_student_context($user);
    $min = (float)$ctx['attendance_minimum_percent'];
    $items = [];
    foreach ($ctx['assignments'] as $a) {
        if ($a['status'] === 'pending' && strtotime($a['_deadline']) <= time() + 3 * 86400) {
            $items[] = ['icon' => 'alarm', 'tone' => 'warning', 'title' => 'Finish ' . $a['title'], 'text' => $a['course'] . ' · ' . deadline_label($a['_deadline']) . '.'];
        } elseif ($a['status'] === 'overdue') {
            $items[] = ['icon' => 'assignment_late', 'tone' => 'danger', 'title' => 'Submit ' . $a['title'] . ' late', 'text' => $a['course'] . ' still accepts it — a late submission beats a zero.'];
        }
    }
    foreach ($ctx['courses'] as $c) {
        if ($c['classes_held'] && $c['attendance_percent'] < $min) {
            $need = classes_needed($c['classes_attended'], $c['classes_held'], $min);
            $items[] = ['icon' => 'event_busy', 'tone' => 'danger', 'title' => 'Raise attendance in ' . $c['code'],
                'text' => 'At ' . num($c['attendance_percent']) . "%. Attend the next $need class" . ($need === 1 ? '' : 'es') . ' to reach ' . num($min) . '%.'];
        }
    }
    $weak = array_values(array_filter(ai_weak_courses($ctx), fn($c) => $c['marks_percent'] !== null && $c['marks_percent'] < 65));
    foreach (array_slice($weak, 0, 2) as $c) {
        $items[] = ['icon' => 'psychology', 'tone' => 'primary', 'title' => 'Revise ' . $c['title'],
            'text' => 'Marks at ' . num($c['marks_percent']) . '%. Practise topics from ' . ($c['assessments'] ? explode(':', end($c['assessments']))[0] : 'recent assessments') . '.'];
    }
    if (!$items) {
        $items[] = ['icon' => 'verified', 'tone' => 'success', 'title' => "You're on track", 'text' => 'Attendance and marks are above the thresholds in every course.'];
    }
    $items[] = ['icon' => 'auto_awesome', 'tone' => 'primary', 'title' => 'Plan your week', 'text' => 'Ask the assistant for a study timetable built around your classes.'];
    return array_slice($items, 0, 4);
}
