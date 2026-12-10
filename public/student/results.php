<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('student');
$sid = (int)$user['student']['id'];

$results = course_results($sid);
$gpa = gpa_for($results);
$past = db_all('SELECT id, name FROM academic_sessions WHERE is_current = 0 ORDER BY start_date DESC');
$history = [];
foreach ($past as $session) {
    $r = course_results($sid, true, (int)$session['id']);
    if ($r) $history[] = ['session' => $session, 'results' => $r, 'gpa' => gpa_for($r)];
}
$obtained = array_sum(array_column($results, 'obtained'));
$total = array_sum(array_column($results, 'total'));

layout_start('Results', ['subtitle' => 'Published marks only · grades are provisional until final results are announced']);
?>
<div class="grid cols-4">
  <?= stat_card('Projected GPA', $gpa !== null ? number_format($gpa, 2) : '—', 'grading', 'Credit-weighted, 4.0 scale', 'primary') ?>
  <?= stat_card('Overall percentage', $total > 0 ? num(pct($obtained, $total)) . '%' : '—', 'percent', num($obtained) . ' of ' . num($total) . ' marks', $total > 0 ? marks_tone(pct($obtained, $total)) : 'neutral') ?>
  <?= stat_card('Courses with marks', count($results), 'menu_book', 'This session', 'info') ?>
  <?= stat_card('Previous GPA', $history ? number_format((float)$history[0]['gpa'], 2) : '—', 'history_edu', $history ? $history[0]['session']['name'] : 'No earlier results', 'neutral') ?>
</div>

<div class="grid cols-main">
  <div class="stack">
    <?php if (!$results): ?>
      <div class="card"><?= empty_state('grading', 'No results yet', 'Marks appear here once your teachers publish them.') ?></div>
    <?php endif; ?>
    <?php foreach ($results as $cid => $c): ?>
      <section class="card" id="course-<?= (int)$cid ?>">
        <div class="card-header">
          <div><h2><?= e($c['course_code'] . ' · ' . $c['course_title']) ?></h2><p class="small muted"><?= e($c['credit_hours']) ?> credit hours</p></div>
          <div class="row"><strong><?= e(num($c['percent'])) ?>%</strong><?= badge($c['grade'], marks_tone($c['percent'])) ?></div>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Assessment</th><th>Type</th><th class="num">Marks</th><th class="num">Percentage</th><th>Published</th></tr></thead>
            <tbody>
            <?php foreach ($c['items'] as $item): $p = pct($item['obtained_marks'], $item['total_marks']); ?>
              <tr>
                <td class="strong"><?= e($item['title']) ?></td>
                <td><?= e(status_label($item['exam_type'])) ?></td>
                <td class="num"><?= e(num($item['obtained_marks']) . ' / ' . num($item['total_marks'])) ?></td>
                <td class="num"><?= badge(num($p) . '%', marks_tone($p)) ?></td>
                <td class="small muted"><?= e(fmt_date($item['published_at'])) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    <?php endforeach; ?>
  </div>

  <div class="stack">
    <?php card_start('Performance trend'); ?>
      <?= line_chart(performance_trend($sid)) ?>
    <?php card_end(); ?>
    <?php card_start('Grading scale'); ?>
      <table class="table">
        <tbody>
        <?php foreach ([['A', '85–100', '4.0'], ['B+', '80–84', '3.5'], ['B', '75–79', '3.0'], ['C+', '70–74', '2.5'], ['C', '65–69', '2.0'], ['D', '50–64', '1.0'], ['F', 'Below 50', '0.0']] as [$g, $range, $gp]): ?>
          <tr><td class="strong"><?= $g ?></td><td><?= $range ?>%</td><td class="num"><?= $gp ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php card_end(); ?>
    <?php foreach ($history as $h): ?>
      <?php card_start($h['session']['name'] . ' · GPA ' . number_format((float)$h['gpa'], 2)); ?>
        <ul class="list">
          <?php foreach ($h['results'] as $c): ?>
            <li><div class="list-body"><span class="list-title"><?= e($c['course_code']) ?></span><span class="list-meta"><?= e($c['course_title']) ?></span></div>
              <div class="list-aside"><strong><?= e(num($c['percent'])) ?>%</strong><?= badge($c['grade'], marks_tone($c['percent'])) ?></div></li>
          <?php endforeach; ?>
        </ul>
      <?php card_end(); ?>
    <?php endforeach; ?>
  </div>
</div>
<?php layout_end();
