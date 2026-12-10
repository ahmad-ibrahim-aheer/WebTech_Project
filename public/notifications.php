<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

if (is_post()) {
    if (post('action') === 'open') {
        // Mark one as read, then follow its link (only links inside the app).
        $n = db_one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [post_int('id'), $user['id']]);
        if ($n) {
            db_update('notifications', ['is_read' => 1], 'id = ?', [$n['id']]);
            redirect(safe_next($n['link']) ?? 'notifications.php');
        }
    } else {
        db_update('notifications', ['is_read' => 1], 'user_id = ? AND is_read = 0', [$user['id']]);
        flash('success', 'All notifications marked as read.');
    }
    redirect('notifications.php');
}

$total = (int)db_value('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$user['id']]);
$page = paginate($total, 20);
$rows = db_all("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT {$page['limit']} OFFSET {$page['offset']}", [$user['id']]);
$unread = (int)db_value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$user['id']]);

$actions = $unread ? '<form method="post">' . csrf_field() . '<button class="btn btn-ghost" name="action" value="read-all">' . icon('done_all') . ' Mark all as read</button></form>' : '';
layout_start('Notifications', ['subtitle' => $unread . ' unread', 'actions' => $actions]);
?>
<div class="card">
  <?php if (!$rows): ?>
    <?= empty_state('notifications', 'No notifications', 'Updates about your courses, requests and events will appear here.') ?>
  <?php else: ?>
    <ul class="list">
      <?php foreach ($rows as $n): ?>
        <li class="<?= $n['is_read'] ? '' : 'unread' ?>">
          <span class="list-icon tone-<?= $n['is_read'] ? 'neutral' : 'primary' ?>"><?= icon('notifications') ?></span>
          <div class="list-body">
            <span class="list-title"><?= e($n['title']) ?></span>
            <span><?= e($n['message']) ?></span>
            <span class="list-meta"><?= e(time_ago($n['created_at'])) ?></span>
          </div>
          <?php if ($n['link']): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
              <button class="btn btn-ghost btn-sm" name="action" value="open">Open</button></form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
<?= pagination_links($page) ?>
<?php layout_end();
