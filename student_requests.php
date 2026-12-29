<?php
// Student: send a request or complaint and see the reply
require 'config.php';
allow(['student']);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    query('INSERT INTO requests (student_id, type, message) VALUES (?, ?, ?)',
        [$user['id'], $_POST['type'], $_POST['message']]);
    go('student_requests.php');
}

$list = query('SELECT * FROM requests WHERE student_id = ? ORDER BY id DESC', [$user['id']])->fetchAll();

require 'header.php';
?>
<h2>New Request or Complaint</h2>
<form method="post">
    <label>Type <select name="type"><option>Request</option><option>Complaint</option></select></label>
    <label>Message <textarea name="message" required></textarea></label>
    <button>Send</button>
</form>

<h2>My Requests</h2>
<table>
    <tr><th>Type</th><th>Message</th><th>Status</th><th>Reply</th></tr>
    <?php foreach ($list as $r) { ?>
        <tr>
            <td><?= $r['type'] ?></td>
            <td><?= nl2br(e($r['message'])) ?></td>
            <td><?= $r['status'] ?></td>
            <td><?= e($r['reply']) ?></td>
        </tr>
    <?php } ?>
</table>
<?php require 'footer.php'; ?>
