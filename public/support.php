<?php
/**
 * Academic support: rule-based early-warning indicators for teachers (their
 * own courses) and administrators (everyone). Staff record a review and a
 * follow-up plan; the indicators never make decisions on their own.
 */
require __DIR__ . '/../app/bootstrap.php';
$user = require_role('teacher', 'admin');

// Which students this user may see.
if ($user['role'] === 'teacher') {
    $studentIds = array_map('intval', db_column(
        "SELECT DISTINCT e.student_id FROM enrollments e JOIN course_teachers ct ON ct.course_id = e.course_id AND ct.academic_session_id = e.academic_session_id
         WHERE ct.teacher_id = ? AND e.academic_session_id = ? AND e.enrollment_status = 'active'",
        [$user['teacher']['id'], current_session_id()]));
} else {
    $studentIds = array_map('intval', db_column("SELECT id FROM students WHERE enrollment_status = 'enrolled'"));
}

if (is_post()) {
    try {
        if (post('action') === 'refresh') {
            risk_refresh($studentIds);
            audit('risk.refresh', 'student', null, ['count' => count($studentIds)]);
            flash('success', 'Indicators recalculated for ' . count($studentIds) . ' students.');
            redirect('support.php');
        }
        $sid = post_int('student_id');
        ensure(in_array($sid, $studentIds, true), 'You cannot review this student.');
        $status = post('review_status');
        ensure(in_array($status, ['reviewed', 'action_planned'], true), 'Choose a review outcome.');
        $note = trim(post('review_note'));
        ensure(mb_strlen($note) >= 5 && mb_strlen($note) <= 2000, 'Write a short note (5 to 2000 characters) describing the follow-up.');
        $latest = risk_latest([$sid])[$sid] ?? null;
        ensure($latest !== null, 'No assessment found for this student.');
        db_update('academic_risk_assessments', ['review_status' => $status, 'review_note' => $note, 'reviewed_by' => $user['id'], 'reviewed_at' => now()],
            'id = ?', [$latest['id']]);
        audit('risk.review', 'student', $sid, ['status' => $status, 'level' => $latest['risk_level']]);
        flash('success', 'Review saved.');
        redirect('support.php?student=' . $sid);
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect('support.php');
    }
}

$risks = risk_latest($studentIds);
$names = $studentIds ? array_column(db_all(
    'SELECT s.id, u.name, s.registration_number, p.code AS program FROM students s JOIN users u ON u.id = s.user_id LEFT JOIN programs p ON p.id = s.program_id
     WHERE s.id IN (' . db_placeholders($studentIds) . ')', $studentIds), null, 'id') : [];
$level = in_array(get('level'), ['high', 'moderate', 'low', 'all'], true) ? get('level') : 'concern';
$review = in_array(get('review'), ['pending', 'reviewed', 'action_planned'], true) ? get('review') : '';
$list = array_filter($risks, function ($r) use ($level, $review) {
    $levelOk = match ($level) { 'all' => true, 'concern' => $r['risk_level'] !== 'low', default => $r['risk_level'] === $level };
    return $levelOk && ($review === '' || $r['review_status'] === $review);
});
uasort($list, fn($a, $b) => [$b['risk_score'], $a['student_id']] <=> [$a['risk_score'], $b['student_id']]);
$counts = array_count_values(array_column($risks, 'risk_level'));
$selected = get_int('student');
$detail = $selected && isset($risks[$selected]) ? $risks[$selected] : null;
$cfg = risk_settings();

$actions = '<form method="post">' . csrf_field() . '<button class="btn btn-ghost" name="action" value="refresh">' . icon('refresh') . ' Recalculate</button></form>';
layout_start('Academic Support', ['subtitle' => 'Early-warning indicators from attendance, marks and submissions', 'actions' => $actions]);
?>
<div class="grid cols-4">
  <?= stat_card('High concern', $counts['high'] ?? 0, 'priority_high', 'Score ' . num($cfg['high_score'], 0) . '+', 'danger', 'support.php?level=high') ?>
  <?= stat_card('Moderate concern', $counts['moderate'] ?? 0, 'warning', 'Score ' . num($cfg['moderate_score'], 0) . '–' . num($cfg['high_score'] - 1, 0), 'warning', 'support.php?level=moderate') ?>
  <?= stat_card('Low concern', $counts['low'] ?? 0, 'check_circle', 'No action needed', 'success', 'support.php?level=low') ?>
  <?= stat_card('Awaiting review', count(array_filter($risks, fn($r) => $r['risk_level'] !== 'low' && $r['review_status'] === 'pending')), 'pending_actions', 'Moderate or high', 'info', 'support.php?review=pending') ?>
</div>

<div class="alert alert-info mt"><?= icon('info') ?><span>These indicators are calculated by fixed, configurable rules — not by AI and not as a judgement of the student. Use them to start a supportive conversation. Students do not see their score.</span></div>

<div class="grid cols-main mt">
  <div>
    <form method="get" class="filters">
      <?= field('Level', select('level', ['concern' => 'Moderate and high', 'high' => 'High', 'moderate' => 'Moderate', 'low' => 'Low', 'all' => 'All students'], $level, ['class' => 'input select', 'data-autosubmit' => ''])) ?>
      <?= field('Review', select('review', ['pending' => 'Pending', 'reviewed' => 'Reviewed', 'action_planned' => 'Action planned'], $review ?: null, ['class' => 'input select', 'data-autosubmit' => ''], 'Any status')) ?>
      <noscript><button class="btn btn-ghost">Filter</button></noscript>
    </form>
    <?php if (!$list): ?>
      <div class="card"><?= empty_state('volunteer_activism', 'No students match', 'Try a different filter.') ?></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Student</th><th>Level</th><th class="num">Score</th><th>Main indicator</th><th>Review</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($list as $sid => $r): $n = $names[$sid] ?? ['name' => '?', 'registration_number' => '', 'program' => '']; ?>
            <tr>
              <td><div class="cell-user"><?= avatar($n['name'], 'sm', student_user_id((int)$n['id'])) ?><span><?= e($n['name']) ?><small class="mono"><?= e($n['registration_number']) ?> · <?= e($n['program']) ?></small></span></div></td>
              <td><?= risk_badge($r) ?></td>
              <td class="num"><?= (int)$r['risk_score'] ?></td>
              <td class="small"><?= e($r['indicators'][0]['label'] ?? 'No indicators') ?><?= count($r['indicators']) > 1 ? ' <span class="muted">+' . (count($r['indicators']) - 1) . ' more</span>' : '' ?></td>
              <td><?= status_badge($r['review_status']) ?></td>
              <td class="text-right"><a class="btn btn-<?= $selected === $sid ? 'primary' : 'ghost' ?> btn-sm" href="<?= e(query_with(['student' => $sid])) ?>#detail">Details</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div id="detail">
    <?php if ($detail): $n = $names[$selected]; ?>
      <?php card_start($n['name'], risk_badge($detail)); ?>
        <p class="small muted">Assessed <?= e(fmt_date($detail['assessment_date'])) ?> · score <?= (int)$detail['risk_score'] ?>/100</p>
        <ul class="list mt">
          <?php foreach ($detail['indicators'] as $i): ?>
            <li><span class="list-icon tone-<?= $i['points'] >= 20 ? 'danger' : 'warning' ?>"><?= icon(str_starts_with($i['code'], 'attendance') ? 'fact_check' : (str_starts_with($i['code'], 'assign') ? 'assignment_late' : 'trending_down')) ?></span>
              <div class="list-body"><span><?= e($i['label']) ?></span><span class="list-meta">+<?= (int)$i['points'] ?> points</span></div></li>
          <?php endforeach; ?>
          <?php if (!$detail['indicators']): ?><li class="muted">No indicators triggered.</li><?php endif; ?>
        </ul>
        <?php if ($detail['review_note']): ?>
          <div class="alert alert-primary mt"><?= icon('edit_note') ?><span><strong><?= e(status_label($detail['review_status'])) ?></strong> by <?= e($detail['reviewer_name'] ?? '—') ?> · <?= e(fmt_date($detail['reviewed_at'])) ?><br><?= e($detail['review_note']) ?></span></div>
        <?php endif; ?>
        <form method="post" class="form mt">
          <?= csrf_field() ?><input type="hidden" name="student_id" value="<?= $selected ?>">
          <?= field('Outcome', select('review_status', ['reviewed' => 'Reviewed — no action needed', 'action_planned' => 'Action planned'], $detail['review_status'] === 'pending' ? 'action_planned' : $detail['review_status'], ['class' => 'input select'])) ?>
          <?= field('Follow-up note', textarea('review_note', $detail['review_note'] ?? '', ['rows' => 3, 'required' => true, 'maxlength' => 2000, 'placeholder' => 'e.g. Met the student; agreed on weekly check-ins.'])) ?>
          <div class="form-actions"><button class="btn btn-primary">Save review</button></div>
        </form>
      <?php card_end(); ?>
    <?php else: ?>
      <?php card_start('How indicators are calculated'); ?>
        <ul class="list small">
          <li><div class="list-body">Overall attendance below <?= e(num($cfg['attendance_threshold'])) ?>%: <strong>+25</strong> (+40 if more than 15 points below)</div></li>
          <li><div class="list-body">Each course below the attendance minimum: <strong>+5</strong> (up to +15)</div></li>
          <li><div class="list-body">Average published marks below <?= e(num($cfg['marks_threshold'])) ?>%: <strong>+25</strong></div></li>
          <li><div class="list-body">Below the pass mark in two or more courses: <strong>+15</strong></div></li>
          <li><div class="list-body"><?= (int)$cfg['missed_assignments'] ?>+ assignments missed after the deadline: <strong>+20</strong> (one missed: +8)</div></li>
          <li><div class="list-body">Recent marks <?= e(num($cfg['decline_points'])) ?>+ points lower than earlier ones: <strong>+15</strong></div></li>
        </ul>
        <p class="small muted mt">Moderate from <?= e(num($cfg['moderate_score'], 0)) ?> points, high from <?= e(num($cfg['high_score'], 0)) ?>. Administrators can change these thresholds in Settings.</p>
      <?php card_end(); ?>
    <?php endif; ?>
  </div>
</div>
<?php layout_end();
