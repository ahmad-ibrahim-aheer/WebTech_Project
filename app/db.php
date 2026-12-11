<?php
/**
 * Database access through PDO. Every query uses prepared statements, so
 * user input is never concatenated into SQL.
 *
 * Works with SQLite (default, no setup) and MySQL / MariaDB (XAMPP).
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $cfg = config('db');
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if ($cfg['driver'] === 'mysql') {
        $m = $cfg['mysql'];
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $m['host'], $m['port'], $m['database']);
        $pdo = new PDO($dsn, $m['username'], $m['password'], $options);
    } else {
        $path = $cfg['sqlite_path'];
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    return $pdo;
}

function db_driver(): string
{
    return config('db.driver') === 'mysql' ? 'mysql' : 'sqlite';
}

function db_query(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function db_all(string $sql, array $params = []): array
{
    return db_query($sql, $params)->fetchAll();
}

function db_one(string $sql, array $params = []): ?array
{
    $row = db_query($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function db_value(string $sql, array $params = [])
{
    $value = db_query($sql, $params)->fetchColumn();
    return $value === false ? null : $value;
}

/** Column => value list for one column, e.g. db_column('SELECT id FROM ...'). */
function db_column(string $sql, array $params = []): array
{
    return db_query($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
}

function db_check_identifier(string $name): string
{
    if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException('Invalid SQL identifier: ' . $name);
    }
    return $name;
}

function db_insert(string $table, array $data): int
{
    $columns = array_map('db_check_identifier', array_keys($data));
    $sql = 'INSERT INTO ' . db_check_identifier($table) . ' (' . implode(', ', $columns) . ') VALUES ('
        . implode(', ', array_fill(0, count($columns), '?')) . ')';
    db_query($sql, array_values($data));
    return (int)db()->lastInsertId();
}

/** UPDATE $table SET $data WHERE $where (with ? placeholders bound to $params). */
function db_update(string $table, array $data, string $where, array $params = []): int
{
    $sets = [];
    foreach (array_keys($data) as $column) {
        $sets[] = db_check_identifier($column) . ' = ?';
    }
    $sql = 'UPDATE ' . db_check_identifier($table) . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where;
    return db_query($sql, array_merge(array_values($data), $params))->rowCount();
}

/** Run $fn inside a transaction; rolls back and rethrows on error. */
function db_transaction(callable $fn)
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** "?, ?, ?" for an IN (...) list. */
function db_placeholders(array $values): string
{
    return implode(', ', array_fill(0, max(1, count($values)), '?'));
}

/** Schema version of database/schema.sql. Raise it when a change needs db_upgrade() for existing installs. */
const SCHEMA_VERSION = 2;

/**
 * Brings an older installed database up to SCHEMA_VERSION without reinstalling, so existing data is kept.
 * Version 2 adds users.avatar_path for profile photos.
 */
function db_upgrade(): void
{
    if ((int)setting('schema_version', '1') >= SCHEMA_VERSION) {
        return;
    }
    $columns = db_driver() === 'sqlite'
        ? array_column(db_all('PRAGMA table_info(users)'), 'name')
        : db_column("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'");
    if (!$columns) {
        return; // not installed yet
    }
    if (!in_array('avatar_path', $columns, true)) {
        db()->exec('ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL');
    }
    save_setting('schema_version', (string)SCHEMA_VERSION);
}

/** True when the schema is installed and seeded with at least one user. */
function db_ready(): bool
{
    try {
        return (int)db_value('SELECT COUNT(*) FROM users') > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function setting(string $key, $default = null)
{
    $cache = &$GLOBALS['__settings_cache'];
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db_all('SELECT setting_key, setting_value FROM settings') as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            // settings table not installed yet
        }
    }
    return $cache[$key] ?? $default;
}

function save_setting(string $key, string $value): void
{
    if (db_value('SELECT COUNT(*) FROM settings WHERE setting_key = ?', [$key])) {
        db_update('settings', ['setting_value' => $value], 'setting_key = ?', [$key]);
    } else {
        db_insert('settings', ['setting_key' => $key, 'setting_value' => $value]);
    }
    if (isset($GLOBALS['__settings_cache'])) {
        $GLOBALS['__settings_cache'][$key] = $value; // later reads in this request see the new value
    }
}
