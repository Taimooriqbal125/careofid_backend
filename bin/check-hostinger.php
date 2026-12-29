<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Infrastructure\Database\ConnectionFactory;
use CareOfID\Infrastructure\Database\MigrationRunner;

require dirname(__DIR__) . '/bootstrap/autoload.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $root = dirname(__DIR__);
    $config = Config::fromEnvironment();
    $url = parse_url($config->string('app.url'));
    if ($config->string('app.environment') !== 'staging' || $config->boolean('app.debug')) {
        throw new RuntimeException('The temporary Hostinger deployment requires staging with debug disabled.');
    }
    if (($url['scheme'] ?? '') !== 'https' || !str_ends_with($url['host'] ?? '', '.hostingersite.com')) {
        throw new RuntimeException('Expected an HTTPS Hostinger temporary address.');
    }
    foreach (['pdo_mysql', 'curl', 'mbstring', 'openssl', 'fileinfo', 'gd', 'sodium'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException('Missing PHP extension: ' . $extension);
        }
    }
    if (!in_array($config->string('database.host'), ['127.0.0.1', 'localhost'], true)) {
        throw new RuntimeException('The deployed app must connect to the Hostinger-local database host.');
    }
    $permissions = fileperms($root . '/.env');
    if ($permissions === false || ($permissions & 0077) !== 0) {
        throw new RuntimeException('The private .env must have mode 600.');
    }
    $public = realpath(dirname($root) . '/public_html');
    if ($public === false || str_starts_with($root . '/', $public . '/')) {
        throw new RuntimeException('Application files must be outside public_html.');
    }
    foreach (['cache', 'logs', 'uploads-private'] as $name) {
        if (!is_writable($root . '/storage/' . $name)) {
            throw new RuntimeException('Runtime directory is not writable: ' . $name);
        }
    }
    if ($config->string('mail.encryption') === 'none' || $config->string('mail.username') === '' || $config->string('mail.password') === '') {
        throw new RuntimeException('Authenticated encrypted SMTP is required.');
    }
    if (!$config->boolean('stripe.configured') || !str_starts_with($config->string('stripe.secret_key'), 'sk_test_')) {
        throw new RuntimeException('Complete Stripe test configuration is required.');
    }
    $pdo = (new ConnectionFactory($config))->connection();
    $inventory = (new MigrationRunner($pdo, $root . '/database/migrations'))->inventory();
    if (!$inventory['ledger_exists'] || $inventory['migrations'] === []) {
        throw new RuntimeException('Database migrations have not been applied.');
    }
    foreach ($inventory['migrations'] as $migration) {
        if ($migration['state'] !== 'applied') {
            throw new RuntimeException('Migration is not valid and applied: ' . $migration['version']);
        }
    }
    printf("Hostinger configuration, private storage, PHP extensions, SMTP policy, Stripe test mode, and %d migrations: OK\n", count($inventory['migrations']));
} catch (Throwable $exception) {
    fwrite(STDERR, 'Hostinger check failed: ' . ($exception instanceof PDOException ? 'Database check failed; inspect the private server log.' : $exception->getMessage()) . "\n");
    exit(1);
}
