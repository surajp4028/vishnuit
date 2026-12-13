<?php
declare(strict_types=1);

function ashwa_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!defined('ASHWA_DB_HOST')) {
        throw new RuntimeException('Ashwa is not installed.');
    }
    if (defined('ASHWA_DB_SOCKET') && ASHWA_DB_SOCKET !== '') {
        $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', ASHWA_DB_SOCKET, ASHWA_DB_NAME);
    } else {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            ASHWA_DB_HOST,
            defined('ASHWA_DB_PORT') ? ASHWA_DB_PORT : '3306',
            ASHWA_DB_NAME
        );
    }
    $pdo = new PDO($dsn, ASHWA_DB_USER, ASHWA_DB_PASSWORD, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function ashwa_table(string $name): string
{
    $prefix = defined('ASHWA_TABLE_PREFIX') ? ASHWA_TABLE_PREFIX : 'ashwa_';
    return $prefix . $name;
}

function ashwa_query(string $sql, array $params = []): PDOStatement
{
    $stmt = ashwa_db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function ashwa_fetch(string $sql, array $params = []): ?array
{
    $row = ashwa_query($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function ashwa_fetch_all(string $sql, array $params = []): array
{
    return ashwa_query($sql, $params)->fetchAll();
}

function ashwa_exec(string $sql, array $params = []): int
{
    $stmt = ashwa_query($sql, $params);
    return $stmt->rowCount();
}

function ashwa_insert_id(): string
{
    return ashwa_db()->lastInsertId();
}
