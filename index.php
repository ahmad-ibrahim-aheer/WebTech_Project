<?php
// Login page
require 'config.php';

if ($user) {
    go('dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $found = query('SELECT * FROM users WHERE email = ?', [$_POST['email']])->fetch();

    if ($found && password_verify($_POST['password'], $found['password'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $found['id'], 'name' => $found['name'], 'role' => $found['role']];
        go('dashboard.php');
    }
    $error = 'Wrong email or password.';
}

require 'header.php';
?>
<h2>Login</h2>
<?php if ($error) { ?><p class="error"><?= $error ?></p><?php } ?>
<form method="post">
    <label>Email <input type="email" name="email" required></label>
    <label>Password <input type="password" name="password" id="password" required></label>
    <label class="check"><input type="checkbox" id="show"> Show password</label>
    <button>Login</button>
</form>
<?php require 'footer.php'; ?>
