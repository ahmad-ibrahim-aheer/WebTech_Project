<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');

$fields = [
    'risk_attendance_threshold' => ['Minimum attendance (%)', 50, 100, 'Below this, attendance counts against a student. Also used for attendance colours across the portal.'],
    'risk_marks_threshold' => ['Pass mark (%)', 30, 80, 'Average published marks below this add to the score.'],
    'risk_missed_assignments' => ['Missed assignments', 1, 10, 'This many missed deadlines adds 20 points (one adds 8).'],
    'risk_decline_points' => ['Decline in marks (points)', 5, 50, 'A drop of at least this many percentage points between earlier and recent assessments adds 15.'],
    'risk_moderate_score' => ['Moderate concern from score', 10, 90, ''],
    'risk_high_score' => ['High concern from score', 20, 100, 'Must be higher than the moderate score.'],
];

if (is_post()) {
    try {
        $values = [];
        foreach ($fields as $key => [$label, $min, $max]) {
            $raw = post($key);
            ensure(is_numeric($raw), $label . ' must be a number.');
            $v = (float)$raw;
            ensure($v >= $min && $v <= $max, $label . ' must be between ' . $min . ' and ' . $max . '.');
            $values[$key] = $v == (int)$v ? (string)(int)$v : (string)$v;
        }
        ensure((float)$values['risk_high_score'] > (float)$values['risk_moderate_score'], 'The high-concern score must be above the moderate-concern score.');
        $old = [];
        foreach ($values as $key => $v) {
            $old[$key] = setting($key);
            save_setting($key, $v);
        }
        $ids = array_map('intval', db_column("SELECT id FROM students WHERE enrollment_status = 'enrolled'"));
        risk_refresh($ids);
        audit('settings.update', 'settings', null, ['old' => $old, 'new' => $values]);
        flash('success', 'Thresholds saved and indicators recalculated for ' . count($ids) . ' students.');
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/settings.php');
}

$dbInfo = db_driver() === 'sqlite' ? 'SQLite · ' . basename((string)config('db.sqlite_path')) : 'MySQL · ' . config('db.mysql.database') . '@' . config('db.mysql.host');
layout_start('Settings', ['subtitle' => 'Academic support rules and system status']);
?>
<div class="grid cols-main">
  <?php card_start('Academic support thresholds'); ?>
    <p class="muted mb">These rules decide when a student is flagged for support. They are transparent on purpose: staff and auditors can see exactly why a student was flagged. AI is not used for this.</p>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <div class="form-grid">
        <?php foreach ($fields as $key => [$label, $min, $max, $hint]): ?>
          <?= field($label, input($key, setting($key), 'number', ['required' => true, 'min' => $min, 'max' => $max, 'step' => '1']), $hint) ?>
        <?php endforeach; ?>
      </div>
      <div class="form-actions"><button class="btn btn-primary"><?= icon('save') ?> Save and recalculate</button></div>
    </form>
  <?php card_end(); ?>

  <div class="stack">
    <?php card_start('AI assistant'); ?>
      <dl class="kv kv-stacked">
        <dt>Status</dt><dd><?= ai_enabled() ? badge('Connected', 'success') : badge('Records-only mode', 'warning') ?></dd>
        <dt>Model</dt><dd class="mono"><?= e(config('ai.model')) ?></dd>
        <dt>Effort</dt><dd><?= e(config('ai.effort')) ?></dd>
      </dl>
      <p class="small muted mt"><?= ai_enabled()
          ? 'Students get answers from Claude, grounded in their own records. If a call fails, the built-in engine answers instead.'
          : 'No API key is configured, so the assistant answers from academic records with built-in rules. Set the ANTHROPIC_API_KEY environment variable, or ai.api_key in config/config.local.php, to enable full answers.' ?></p>
    <?php card_end(); ?>
    <?php card_start('System'); ?>
      <dl class="kv kv-stacked">
        <dt>PHP</dt><dd><?= e(PHP_VERSION) ?></dd>
        <dt>Database</dt><dd><?= e($dbInfo) ?></dd>
        <dt>Time zone</dt><dd><?= e(date_default_timezone_get()) ?></dd>
        <dt>Upload limit</dt><dd><?= e(format_bytes((int)config('uploads.max_bytes'))) ?> · <?= e(implode(', ', config('uploads.extensions'))) ?></dd>
        <dt>Debug mode</dt><dd><?= config('debug') ? badge('On — turn off in production', 'warning') : badge('Off', 'success') ?></dd>
      </dl>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
