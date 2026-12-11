<?php
/**
 * Loaded at the top of every page. Sets up configuration, error handling,
 * the database connection, the session and CSRF protection.
 */

define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . '/app');
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('STORAGE_PATH', ROOT_PATH . '/storage');

$config = require ROOT_PATH . '/config/config.php';
if (is_file(ROOT_PATH . '/config/config.local.php')) {
    $config = array_replace_recursive($config, require ROOT_PATH . '/config/config.local.php');
}
$GLOBALS['config'] = $config;

date_default_timezone_set($config['timezone']);
error_reporting(E_ALL);
ini_set('display_errors', $config['debug'] ? '1' : '0');
mb_internal_encoding('UTF-8');

require APP_PATH . '/helpers.php';
require APP_PATH . '/db.php';
require APP_PATH . '/auth.php';
require APP_PATH . '/ui.php';
require APP_PATH . '/layout.php';
require APP_PATH . '/services/notify.php';
require APP_PATH . '/services/academic.php';
require APP_PATH . '/services/risk.php';
require APP_PATH . '/services/ai.php';

if (PHP_SAPI === 'cli') {
    return;
}

send_security_headers();
start_secure_session();

// Every page except the setup screen needs an installed database.
if (!defined('SKIP_DB_CHECK')) {
    if (!db_ready()) {
        redirect('setup.php');
    }
    db_upgrade();
}

// CSRF protection for every form post (the JSON API checks its own header).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !defined('API_REQUEST')) {
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('error', 'The upload was too large. Files must be under ' . format_bytes(config('uploads.max_bytes')) . '.');
        redirect_back();
    }
    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        http_response_code(419);
        render_error_page(419, 'Session expired', 'Your form session expired. Go back, refresh the page and try again.');
    }
}
