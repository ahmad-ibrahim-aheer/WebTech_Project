<?php
/**
 * Router for PHP's built-in web server (Apache uses public/.htaccess instead):
 *
 *   C:\xampp\php\php.exe -S localhost:8000 -t public public/router.php
 */
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');

// Never serve dot-files such as .htaccess.
if (preg_match('~/\.~', $path)) {
    http_response_code(404);
    exit('Not found');
}

if (preg_match('~^/api(/|$)~', $path)) {
    $_SERVER['SCRIPT_NAME'] = '/api/index.php';
    $_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/api/index.php';
    require __DIR__ . '/api/index.php';
    return true;
}

$file = __DIR__ . $path;
if (is_file($file) || (is_dir($file) && is_file(rtrim($file, '/') . '/index.php'))) {
    return false; // let the built-in server handle it
}

http_response_code(404);
require __DIR__ . '/../app/bootstrap.php';
render_error_page(404, 'Page not found', 'The page you are looking for does not exist or has moved.');
