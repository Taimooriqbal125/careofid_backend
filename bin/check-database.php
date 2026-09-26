<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Infrastructure\Database\ConnectionFactory;

require dirname(__DIR__) . '/bootstrap/autoload.php';

$config = Config::fromEnvironment();
$pdo = (new ConnectionFactory($config))->connection();
$result = $pdo->query('SELECT VERSION() AS version, @@character_set_server AS charset, @@time_zone AS timezone')->fetch();

if (!is_array($result)) {
    fwrite(STDERR, "Database check failed.\n");
    exit(1);
}

printf(
    "Database connected: MySQL %s; charset=%s; timezone=%s\n",
    $result['version'],
    $result['charset'],
    $result['timezone']
);
