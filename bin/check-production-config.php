<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Infrastructure\Database\ConnectionFactory;

require dirname(__DIR__) . '/bootstrap/autoload.php';

try {
    $config = Config::fromEnvironment();
    if ($config->string('app.environment') !== 'production') {
        throw new RuntimeException('APP_ENV must be production.');
    }
    if ($config->boolean('app.debug')) {
        throw new RuntimeException('APP_DEBUG must be false.');
    }
    if ($config->string('app.url') !== 'https://careofid.com') {
        throw new RuntimeException('APP_URL must be https://careofid.com.');
    }
    if ($config->boolean('app.pilot_invitation_only')) {
        throw new RuntimeException('PILOT_INVITATION_ONLY must be false for the approved public launch.');
    }
    if ($config->string('mail.encryption') === 'none') {
        throw new RuntimeException('Encrypted SMTP is required in production.');
    }
    if ($config->string('mail.username') === '' || $config->string('mail.password') === '') {
        throw new RuntimeException('SMTP authentication credentials are required in production.');
    }
    if ($config->string('mail.allowed_recipients') !== '') {
        throw new RuntimeException('MAIL_ALLOWED_RECIPIENTS must be empty in production.');
    }
    if (!str_ends_with($config->string('mail.from_address'), '@careofid.com')) {
        throw new RuntimeException('Production mail must use a careofid.com sender address.');
    }
    if (!$config->boolean('stripe.configured')) {
        throw new RuntimeException('Complete Stripe live-mode configuration is required in production.');
    }
    (new ConnectionFactory($config))->connection()->query('SELECT 1')->fetchColumn();
    $logDirectory = dirname($config->string('app.log_path'));
    if (!is_dir($logDirectory) || !is_writable($logDirectory)) {
        throw new RuntimeException('The application log directory is not writable.');
    }

    fwrite(STDOUT, "Public production launch, open registration, application, database, SMTP policy, Stripe live mode, and log directory: OK\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Production check failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
