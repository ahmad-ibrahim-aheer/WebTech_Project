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
$levelTone = fn(string $lvl) => ['high' => 'danger', 'moderate' => 'warning', 'low' => 'success'][$lvl] ?? 'primary';
$indicatorIcon = fn(string $code) => str_starts_with($code, 'attendance') ? 'fact_check' : (str_starts_with($code, 'assign') ? 'assignment_late' : 'trending_down');
?>
<div class="grid cols-4">
  <?= stat_card('High concern', $counts['high'] ?? 0, 'priority_high', 'Score ' . num($cfg['high_score'], 0) . '+', 'danger', 'support.php?level=high') ?>
  <?= stat_card('Moderate concern', $counts['moderate'] ?? 0, 'warning', 'Score ' . num($cfg['moderate_score'], 0) . '–' . num($cfg['high_score'] - 1, 0), 'warning', 'support.php?level=moderate') ?>
  <?= stat_card('Low concern', $counts['low'] ?? 0, 'check_circle', 'No action needed', 'success', 'support.php?level=low') ?>
  <?= stat_card('Awaiting review', count(array_filter($risks, fn($r) => $r['risk_level'] !== 'low' && $r['review_status'] === 'pending')), 'pending_actions', 'Moderate or high', 'info', 'support.php?review=pending') ?>
</div>

<section class="card flush support-card">
  <div class="card-header support-head">
    <div class="support-title">
      <h2>Students to review</h2>
      <span class="badge badge-neutral"><?= count($list) ?></span>
    </div>
    <form method="get" class="support-filters">
      <?= field('Level', select('level', ['concern' => 'Moderate and high', 'high' => 'High', 'moderate' => 'Moderate', 'low' => 'Low', 'all' => 'All students'], $level, ['class' => 'input select input-sm', 'data-autosubmit' => '']), '', 'field-inline') ?>
      <?= field('Review', select('review', ['pending' => 'Pending', 'reviewed' => 'Reviewed', 'action_planned' => 'Action planned'], $review ?: null, ['class' => 'input select input-sm', 'data-autosubmit' => ''], 'Any status'), '', 'field-inline') ?>
      <noscript><button class="btn btn-ghost btn-sm">Filter</button></noscript>
    </form>
  </div>
  <?php if (!$list): ?>
    <?= empty_state('volunteer_activism', 'No students match', 'Try a different level or review status.') ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table support-table">
        <thead><tr><th>Student</th><th>Level</th><th class="num">Score</th><th>Main indicator</th><th>Review</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($list as $sid => $r): $n = $names[$sid] ?? ['id' => 0, 'name' => '?', 'registration_number' => '', 'program' => ''];
            $more = count($r['indicators']) - 1; $tone = $levelTone($r['risk_level']); ?>
          <tr class="<?= $selected === $sid ? 'is-selected' : '' ?>">
            <td><div class="cell-user"><?= avatar($n['name'], 'sm', student_user_id((int)$n['id'])) ?><span><strong><?= e($n['name']) ?></strong><small class="mono"><?= e($n['registration_number']) ?><?= $n['program'] ? ' · ' . e($n['program']) : '' ?></small></span></div></td>
            <td><?= risk_badge($r) ?></td>
            <td class="num" data-sort="<?= (int)$r['risk_score'] ?>"><span class="score-meter is-<?= e($tone) ?>"><strong><?= (int)$r['risk_score'] ?></strong><span class="score-track"><span style="width: <?= max(4, min(100, (int)$r['risk_score'])) ?>%"></span></span></span></td>
            <td><span class="indicator-cell"><span class="indicator-text"><?= e($r['indicators'][0]['label'] ?? 'No indicators') ?></span><?php if ($more > 0): ?><span class="indicator-more" title="<?= e(implode("\n", array_column(array_slice($r['indicators'], 1), 'label'))) ?>">+<?= $more ?> more</span><?php endif; ?></span></td>
            <td><?= status_badge($r['review_status']) ?></td>
            <td class="text-right"><a class="btn btn-<?= $selected === $sid ? 'primary' : 'secondary' ?> btn-sm" href="<?= e(query_with(['student' => $sid])) ?>" data-drawer-link>Details <?= icon('chevron_right') ?></a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <p class="support-note"><?= icon('info') ?> Rule-based indicators — not AI, and not a judgement of the student. Students never see their score.</p>
</section>

<?php if ($detail): $n = $names[$selected]; $tone = $levelTone($detail['risk_level']); ?>
  <div class="support-detail" data-dialog="" data-dialog-drawer data-dialog-open data-dialog-icon="person_search"
       data-dialog-title="Student review" data-dialog-close-url="<?= e(query_with(['student' => null])) ?>">
    <div class="detail-summary">
      <?= avatar($n['name'], 'lg', student_user_id((int)$n['id'])) ?>
      <div class="detail-who">
        <strong><?= e($n['name']) ?></strong>
        <small class="mono"><?= e($n['registration_number']) ?><?= $n['program'] ? ' · ' . e($n['program']) : '' ?></small>
        <span class="detail-badges"><?= risk_badge($detail) ?> <?= status_badge($detail['review_status']) ?></span>
      </div>
      <span class="ring detail-score is-<?= e($tone) ?>" style="--p: <?= max(0, min(100, (int)$detail['risk_score'])) ?>" title="Indicator score out of 100"><span><?= (int)$detail['risk_score'] ?></span></span>
    </div>
    <p class="detail-meta"><?= icon('event') ?> Assessed <?= e(fmt_date($detail['assessment_date'])) ?></p>

    <h3 class="detail-heading">Why this student was flagged</h3>
    <ul class="detail-indicators">
      <?php foreach ($detail['indicators'] as $i): ?>
        <li><span class="list-icon tone-<?= $i['points'] >= 20 ? 'danger' : 'warning' ?>"><?= icon($indicatorIcon($i['code'])) ?></span>
          <span class="detail-indicator-label"><?= e($i['label']) ?></span><span class="detail-points">+<?= (int)$i['points'] ?></span></li>
      <?php endforeach; ?>
      <?php if (!$detail['indicators']): ?><li class="muted">No indicators triggered.</li><?php endif; ?>
    </ul>

    <?php if ($detail['review_note']): ?>
      <h3 class="detail-heading">Latest review</h3>
      <div class="detail-review"><span class="detail-review-by"><?= icon('edit_note') ?> <strong><?= e(status_label($detail['review_status'])) ?></strong> by <?= e($detail['reviewer_name'] ?? '—') ?> · <?= e(fmt_date($detail['reviewed_at'])) ?></span>
        <p><?= e($detail['review_note']) ?></p></div>
    <?php endif; ?>

    <h3 class="detail-heading"><?= $detail['review_note'] ? 'Update the review' : 'Record a review' ?></h3>
    <form method="post" class="form">
      <?= csrf_field() ?><input type="hidden" name="student_id" value="<?= $selected ?>">
      <?= field('Outcome', select('review_status', ['reviewed' => 'Reviewed — no action needed', 'action_planned' => 'Action planned'], $detail['review_status'] === 'pending' ? 'action_planned' : $detail['review_status'], ['class' => 'input select'])) ?>
      <?= field('Follow-up note', textarea('review_note', $detail['review_note'] ?? '', ['rows' => 4, 'required' => true, 'maxlength' => 2000, 'placeholder' => 'e.g. Met the student; agreed on weekly check-ins.']), 'Visible to staff only.') ?>
      <div class="form-actions"><button class="btn btn-primary"><?= icon('check') ?> Save review</button></div>
    </form>
  </div>
<?php endif; ?>

<div class="support-rules" data-dialog="How it works" data-dialog-icon="help" data-dialog-secondary data-dialog-title="How indicators are calculated">
  <div class="alert alert-info"><?= icon('info') ?><span>These indicators are calculated by fixed, configurable rules — not by AI and not as a judgement of the student. Use them to start a supportive conversation. Students do not see their score.</span></div>
  <ul class="rules-list">
    <li><span>Overall attendance below <?= e(num($cfg['attendance_threshold'])) ?>%</span><strong>+25</strong><small>+40 if more than 15 points below</small></li>
    <li><span>Each course below the attendance minimum</span><strong>+5</strong><small>up to +15</small></li>
    <li><span>Average published marks below <?= e(num($cfg['marks_threshold'])) ?>%</span><strong>+25</strong></li>
    <li><span>Below the pass mark in two or more courses</span><strong>+15</strong></li>
    <li><span><?= (int)$cfg['missed_assignments'] ?>+ assignments missed after the deadline</span><strong>+20</strong><small>one missed: +8</small></li>
    <li><span>Recent marks <?= e(num($cfg['decline_points'])) ?>+ points lower than earlier ones</span><strong>+15</strong></li>
  </ul>
  <p class="small muted">Moderate from <?= e(num($cfg['moderate_score'], 0)) ?> points, high from <?= e(num($cfg['high_score'], 0)) ?>.<?= $user['role'] === 'admin' ? ' Change these thresholds in Settings.' : ' Administrators can change these thresholds.' ?></p>
</div>
<?php layout_end();
