<?php
/**
 * db.php · 配置读取 + PDO 连接
 */

declare(strict_types=1);

function qm_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/config.php';
    }
    return $cfg;
}

function qm_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c = qm_config()['db'];
    $dsn = 'mysql:host=' . $c['host']
         . ';port=' . (int)$c['port']
         . ';dbname=' . $c['name']
         . ';charset=utf8mb4';

    $pdo = new PDO($dsn, (string)$c['user'], (string)$c['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}
