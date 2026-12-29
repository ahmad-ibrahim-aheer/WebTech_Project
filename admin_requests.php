<?php
// Admin: reply to student requests and complaints
require 'config.php';
allow(['admin']);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    query('UPDATE requests SET status = ?, reply = ? WHERE id = ?', [$_POST['status'], $_POST['reply'], $_POST['id']]);
    go('admin_requests.php');
}

$list = query('SELECT requests.*, users.name FROM requests
               JOIN users ON users.id = requests.student_id ORDER BY requests.id DESC')->fetchAll();

require 'header.php';
?>
<h2>Requests and Complaints</h2>
<?php foreach ($list as $row) { ?>
    <form method="post">
        <b><?= e($row['type']) ?> from <?= e($row['name']) ?></b>
        <p><?= nl2br(e($row['message'])) ?></p>
        <input type="hidden" name="id" value="<?= $row['id'] ?>">
        <label>Status
            <select name="status">
                <?php foreach (['Pending', 'Approved', 'Rejected', 'Resolved'] as $status) { ?>
                    <option <?= $row['status'] == $status ? 'selected' : '' ?>><?= $status ?></option>
                <?php } ?>
            </select>
        </label>
        <label>Reply <input name="reply" maxlength="255" value="<?= e($row['reply']) ?>"></label>
        <button>Save</button>
    </form>
<?php } ?>
<?php require 'footer.php'; ?>
