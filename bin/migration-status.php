<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Infrastructure\Database\ConnectionFactory;
use CareOfID\Infrastructure\Database\MigrationRunner;

require dirname(__DIR__) . '/bootstrap/autoload.php';

$config = Config::fromEnvironment();
$runner = new MigrationRunner(
    (new ConnectionFactory($config))->connection(),
    dirname(__DIR__) . '/database/migrations'
);

foreach ($runner->status() as $migration) {
    printf(
        "%s  %-8s  %s  %s\n",
        $migration['version'],
        $migration['checksum_valid'] ? 'valid' : 'INVALID',
        $migration['applied_at'],
        $migration['description']
    );
}

