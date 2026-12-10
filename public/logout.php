<?php
require __DIR__ . '/../app/bootstrap.php';

// Sign-out is a POST with a CSRF token so other sites cannot log users out.
if (is_post()) {
    logout();
    session_start();
    flash('success', 'You have been signed out.');
}
redirect('login.php');
