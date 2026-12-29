<?php
// Admin: add, edit and delete students or teachers
require 'config.php';
allow(['admin']);

$role = ($_GET['role'] ?? '') == 'teacher' ? 'teacher' : 'student';
$edit = query('SELECT * FROM users WHERE id = ? AND role = ?', [$_GET['edit'] ?? 0, $role])->fetch();
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['delete'])) {
        query('DELETE FROM users WHERE id = ? AND role = ?', [$_POST['delete'], $role]);
        go("admin_users.php?role=$role");
    }

    $id = $edit ? $edit['id'] : 0;
    if (query('SELECT id FROM users WHERE email = ? AND id != ?', [$_POST['email'], $id])->fetch()) {
        $error = 'This email is already used.';
    } elseif (!$edit && $_POST['password'] == '') {
        $error = 'Password is required.';
    } else {
        // When editing, an empty password means keep the old one
        $password = $_POST['password'] == '' ? $edit['password'] : password_hash($_POST['password'], PASSWORD_DEFAULT);
        if ($edit) {
            query('UPDATE users SET name = ?, email = ?, password = ? WHERE id = ?',
                [$_POST['name'], $_POST['email'], $password, $id]);
        } else {
            query('INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)',
                [$_POST['name'], $_POST['email'], $password, $role]);
        }
        go("admin_users.php?role=$role");
    }
}

$list = query('SELECT * FROM users WHERE role = ? ORDER BY name', [$role])->fetchAll();

require 'header.php';
?>
<h2><?= $edit ? 'Edit' : 'Add' ?> <?= $role ?></h2>
<?php if ($error) { ?><p class="error"><?= $error ?></p><?php } ?>
<form method="post">
    <label>Name <input name="name" maxlength="100" value="<?= e($edit['name'] ?? '') ?>" required></label>
    <label>Email <input type="email" name="email" maxlength="100" value="<?= e($edit['email'] ?? '') ?>" required></label>
    <label>Password <?= $edit ? '(leave empty to keep the old one)' : '' ?> <input type="password" name="password"></label>
    <button>Save</button>
</form>

<h2>All <?= $role ?>s</h2>
<table>
    <tr><th>Name</th><th>Email</th><th>Action</th></tr>
    <?php foreach ($list as $row) { ?>
        <tr>
            <td><?= e($row['name']) ?></td>
            <td><?= e($row['email']) ?></td>
            <td>
                <a href="admin_users.php?role=<?= $role ?>&amp;edit=<?= $row['id'] ?>">Edit</a>
                <form method="post" class="inline delete"><button name="delete" value="<?= $row['id'] ?>">Delete</button></form>
            </td>
        </tr>
    <?php } ?>
</table>
<?php require 'footer.php'; ?>
