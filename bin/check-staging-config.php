<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Infrastructure\Database\ConnectionFactory;

require dirname(__DIR__) . '/bootstrap/autoload.php';

try {
    $config = Config::fromEnvironment();
    if ($config->string('app.environment') !== 'staging') {
        throw new RuntimeException('APP_ENV must be staging.');
    }
    if ($config->boolean('app.debug')) {
        throw new RuntimeException('APP_DEBUG must be false.');
    }
    if ($config->string('app.url') !== 'https://staging.careofid.com') {
        throw new RuntimeException('Staging APP_URL must be https://staging.careofid.com.');
    }
    if ($config->string('mail.encryption') === 'none') {
        throw new RuntimeException('Encrypted SMTP is required on staging.');
    }
    if ($config->string('mail.username') === '' || $config->string('mail.password') === '') {
        throw new RuntimeException('SMTP authentication credentials are required on staging.');
    }
    if ($config->string('mail.allowed_recipients') === '') {
        throw new RuntimeException('MAIL_ALLOWED_RECIPIENTS must restrict staging email delivery.');
    }
    if (!$config->boolean('stripe.configured')) {
        throw new RuntimeException('Complete Stripe test-mode configuration is required on staging.');
    }
    (new ConnectionFactory($config))->connection()->query('SELECT 1')->fetchColumn();
    if (!is_dir(dirname($config->string('app.log_path'))) || !is_writable(dirname($config->string('app.log_path')))) {
        throw new RuntimeException('The application log directory is not writable.');
    }

    fwrite(STDOUT, "Staging configuration, database, Stripe test mode, and log directory: OK\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Staging check failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
