<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('student');

if (is_post() && post('action') === 'clear') {
    unset($_SESSION['ai_history']);
    flash('success', 'Conversation cleared.');
    redirect('student/assistant.php');
}

$history = $_SESSION['ai_history'] ?? [];
$ctx = ai_student_context($user);
$recommendations = ai_recommendations($user, $ctx);
$suggestions = [
    'How is my attendance?',
    'What assignments are due this week?',
    'Which courses should I focus on?',
    'Make me a study plan for this week',
    'What classes do I have tomorrow?',
    'Explain normalization in databases',
];

$clear = '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="clear"><button class="btn btn-ghost">' . icon('restart_alt') . ' New conversation</button></form>';
layout_start('AI Academic Assistant', ['subtitle' => 'Ask about your courses, deadlines, attendance and study plans', 'actions' => $clear]);
?>
<div class="grid cols-main">
  <section class="card chat">
    <div class="chat-head">
      <span class="stat-icon tone-primary"><?= icon('auto_awesome') ?></span>
      <div class="grow">
        <strong>CampusOne Assistant</strong>
        <p class="small muted"><?= ai_enabled() ? 'Powered by Claude, using your CampusOne records' : 'Answers from your CampusOne records (AI model not configured)' ?></p>
      </div>
    </div>
    <div class="chat-log" id="chat-log" aria-live="polite">
      <div class="msg msg-bot"><div class="prose"><p>Hi <?= e(first_name($user['name'])) ?>! I can see your courses, timetable, attendance, published marks and assignment deadlines. Ask me anything about them, or ask for help understanding a topic.</p></div></div>
      <?php foreach ($history as $turn): ?>
        <div class="msg msg-user"><?= e($turn['q']) ?></div>
        <div class="msg msg-bot"><div class="prose"><?= render_rich_text($turn['a']) ?></div></div>
      <?php endforeach; ?>
      <?php if (!$history): ?>
        <div class="suggestions" id="chat-suggestions">
          <?php foreach ($suggestions as $s): ?>
            <button type="button" class="suggestion" data-suggestion="<?= e($s) ?>"><?= e($s) ?></button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <form class="chat-form" id="chat-form" method="post" action="<?= e(url('api/ai/chat')) ?>">
      <label for="chat-input" class="sr-only">Your question</label>
      <input class="input" id="chat-input" name="message" type="text" maxlength="1000" placeholder="Ask about your courses, deadlines or a topic…" autocomplete="off" required>
      <button class="btn btn-primary" type="submit"><?= icon('send') ?> Send</button>
    </form>
  </section>

  <div class="stack">
    <?php card_start('Recommended for you'); ?>
      <?php foreach ($recommendations as $r): ?>
        <div class="rec"><span class="list-icon tone-<?= e($r['tone']) ?>"><?= icon($r['icon']) ?></span><div><strong><?= e($r['title']) ?></strong><p><?= e($r['text']) ?></p></div></div>
      <?php endforeach; ?>
    <?php card_end(); ?>
    <?php card_start('About this assistant'); ?>
      <ul class="list small">
        <li><span class="list-icon tone-info"><?= icon('database') ?></span><div class="list-body">It reads only your own records — never other students' data.</div></li>
        <li><span class="list-icon tone-warning"><?= icon('gavel') ?></span><div class="list-body">It gives guidance, not official decisions. Grades, attendance and requests are decided by staff.</div></li>
        <li><span class="list-icon tone-primary"><?= icon('shield_person') ?></span><div class="list-body">Only your first name and academic figures are shared with the AI model — not your email or registration number.</div></li>
      </ul>
    <?php card_end(); ?>
  </div>
</div>
<?php layout_end();
