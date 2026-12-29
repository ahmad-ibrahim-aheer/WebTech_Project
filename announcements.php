<?php
// Everyone can read. Admin and teachers can also post.
require 'config.php';
allow(['admin', 'teacher', 'student']);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $user['role'] != 'student') {
    if (isset($_POST['delete'])) {
        // Admin can delete any post, a teacher only their own
        query("DELETE FROM announcements WHERE id = ? AND (user_id = ? OR ? = 'admin')",
            [$_POST['delete'], $user['id'], $user['role']]);
    } else {
        query('INSERT INTO announcements (user_id, type, title, message) VALUES (?, ?, ?, ?)',
            [$user['id'], $_POST['type'], $_POST['title'], $_POST['message']]);
    }
    go('announcements.php');
}

$list = query('SELECT announcements.*, users.name FROM announcements
               JOIN users ON users.id = announcements.user_id ORDER BY announcements.id DESC')->fetchAll();

require 'header.php';
?>
<h2>Announcements and Events</h2>
<?php if ($user['role'] != 'student') { ?>
    <form method="post">
        <label>Type <select name="type"><option>News</option><option>Event</option></select></label>
        <label>Title <input name="title" maxlength="100" required></label>
        <label>Message <textarea name="message" required></textarea></label>
        <button>Post</button>
    </form>
<?php } ?>

<?php foreach ($list as $item) { ?>
    <div class="card">
        <b><?= e($item['type']) ?>: <?= e($item['title']) ?></b>
        <p><?= nl2br(e($item['message'])) ?></p>
        <small>By <?= e($item['name']) ?> on <?= $item['created_at'] ?></small>
        <?php if ($user['role'] == 'admin' || $item['user_id'] == $user['id']) { ?>
            <form method="post" class="inline delete"><button name="delete" value="<?= $item['id'] ?>">Delete</button></form>
        <?php } ?>
    </div>
<?php } ?>
<?php require 'footer.php'; ?>
