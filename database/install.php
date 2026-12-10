<?php
/**
 * Creates the database schema and loads demo data.
 *
 *   C:\xampp\php\php.exe database\install.php
 *
 * WARNING: drops and recreates every CampusOne table.
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/seed.php';

const CAMPUSONE_TABLES = [
    'login_attempts', 'password_resets', 'settings', 'academic_risk_assessments', 'ai_interactions', 'audit_logs',
    'event_registrations', 'events', 'request_history', 'requests', 'notifications', 'announcements', 'results',
    'assignment_submissions', 'assignments', 'attendance', 'class_sessions', 'timetables', 'enrollments',
    'course_teachers', 'courses', 'teachers', 'students', 'academic_sessions', 'programs', 'departments', 'users', 'roles',
];

function install_database(?callable $log = null): void
{
    $log ??= function (string $msg) {};
    $mysql = db_driver() === 'mysql';

    if ($mysql) {
        // Create the database itself if it does not exist yet.
        $m = config('db.mysql');
        $server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $m['host'], $m['port']), $m['username'], $m['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $m['database']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }

    $pdo = db();
    $log('Dropping existing tables');
    $pdo->exec($mysql ? 'SET FOREIGN_KEY_CHECKS = 0' : 'PRAGMA foreign_keys = OFF');
    foreach (CAMPUSONE_TABLES as $table) {
        $pdo->exec('DROP TABLE IF EXISTS ' . $table);
    }
    $pdo->exec($mysql ? 'SET FOREIGN_KEY_CHECKS = 1' : 'PRAGMA foreign_keys = ON');

    $log('Creating schema');
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        if ($mysql) {
            $statement = str_replace('INTEGER PRIMARY KEY AUTOINCREMENT', 'INT AUTO_INCREMENT PRIMARY KEY', $statement);
            if (stripos($statement, 'CREATE TABLE') === 0) {
                $statement .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            }
        }
        $pdo->exec($statement);
    }

    $log('Loading demo data');
    seed_database($log);
    $log('Done');
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $start = microtime(true);
    install_database(function (string $msg) { echo '  · ' . $msg . PHP_EOL; });
    printf("CampusOne database ready (%s, %.1fs).\nDemo password for every account: %s\n",
        db_driver(), microtime(true) - $start, DEMO_PASSWORD);
}
