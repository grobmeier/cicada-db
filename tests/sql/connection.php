<?php
declare(strict_types=1);

$driver = $argv[1] ?? 'sqlite';
$pdo = match ($driver) {
    'sqlite' => new PDO('sqlite::memory:'),
    'mysql' => new PDO('mysql:host=mysql;dbname=test;charset=utf8mb4', 'cicada', 'test'),
    'pgsql' => new PDO('pgsql:host=pgsql;dbname=test', 'cicada', 'test'),
};
if ($driver === 'mysql' && ($argv[2] ?? '') === 'native') {
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
}
printf("PHP %s / %s %s %s\n", PHP_VERSION, $driver, $pdo->getAttribute(PDO::ATTR_SERVER_VERSION), $argv[2] ?? '');
