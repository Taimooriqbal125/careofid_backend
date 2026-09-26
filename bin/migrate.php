<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Infrastructure\Database\ConnectionFactory;
use CareOfID\Infrastructure\Database\MigrationRunner;

require dirname(__DIR__) . '/bootstrap/autoload.php';

$databaseName = null;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--database=')) {
        $databaseName = substr($argument, strlen('--database='));
    }
}

$config = Config::fromEnvironment();
$connection = (new ConnectionFactory($config))->connection($databaseName);
$runner = new MigrationRunner($connection, dirname(__DIR__) . '/database/migrations');
$completed = $runner->migrate();

if ($completed === []) {
    echo "No pending migrations.\n";
    exit(0);
}

foreach ($completed as $migration) {
    printf("Migrated %s: %s\n", $migration['version'], $migration['description']);
}

