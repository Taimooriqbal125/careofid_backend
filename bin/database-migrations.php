<?php
declare(strict_types=1);
use CareOfID\Config\Config;
use CareOfID\Infrastructure\Database\ConnectionFactory;
use CareOfID\Infrastructure\Database\MigrationRunner;
require dirname(__DIR__) . '/bootstrap/autoload.php';
$command = $argv[1] ?? 'status';
if (!in_array($command, ['status', 'dry-run', 'apply'], true) || count($argv) > 2) {
    fwrite(STDERR, "Usage: php bin/database-migrations.php [status|dry-run|apply]\n"); exit(2);
}
try {
    $config = Config::fromEnvironment();
    $connection = (new ConnectionFactory($config))->connection();
    printf("Target: %s:%d / %s (environment: %s)\n", $config->string('database.host'), $config->integer('database.port'), $connection->query('SELECT DATABASE()')->fetchColumn(), $config->string('app.environment'));
    $runner = new MigrationRunner($connection, dirname(__DIR__) . '/database/migrations');
    $report = $runner->inventory();
    if (!$report['ledger_exists']) echo "Migration ledger does not exist; no migrations are recorded.\n";
    $invalid = false;
    foreach ($report['migrations'] as $migration) {
        if ($command === 'status' || $migration['state'] !== 'applied') printf("%-8s %s  %s  %s\n", strtoupper($migration['state']), $migration['version'], $migration['applied_at'] ?? '-', $migration['description']);
        if (in_array($migration['state'], ['invalid', 'missing'], true)) $invalid = true;
    }
    if ($invalid) { fwrite(STDERR, "Migration ledger contains invalid or missing migration files.\n"); exit(1); }
    if ($command === 'apply') {
        $completed = $runner->migrate();
        if ($completed === []) echo "No pending migrations.\n";
        foreach ($completed as $migration) printf("Migrated %s: %s\n", $migration['version'], $migration['description']);
    }
} catch (Throwable $exception) {
    $message = $exception instanceof PDOException ? 'Database operation failed. Check the database connection and server logs.' : $exception->getMessage();
    fwrite(STDERR, "Migration command failed: " . $message . "\n"); exit(1);
}
