<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Domain\Payment\EntitlementExpiryWorker;
use CareOfID\Domain\Payment\StripeEventWorker;
use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Infrastructure\Audit\AuditRepository;
use CareOfID\Infrastructure\Database\ConnectionFactory;
use CareOfID\Infrastructure\Messaging\OutboxWorker;
use CareOfID\Infrastructure\Messaging\SmtpClient;

require dirname(__DIR__) . '/bootstrap/autoload.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$lock = fopen($root . '/storage/cache/hostinger-workers.lock', 'c');
if ($lock === false) {
    fwrite(STDERR, "Could not open worker lock.\n");
    exit(1);
}
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    fclose($lock);
    exit;
}

$failed = false;
try {
    $config = Config::fromEnvironment();
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', $config->string('app.log_path'));
    date_default_timezone_set($config->string('app.timezone'));
    $pdo = (new ConnectionFactory($config))->connection();
    $jobs = [
        'outbox' => static fn (): array => (new OutboxWorker($pdo, new SmtpClient(
            $config->string('mail.host'), $config->integer('mail.port'),
            $config->string('mail.from_address'), $config->string('mail.from_name'),
            $config->string('mail.encryption'), $config->string('mail.username'),
            $config->string('mail.password'), $config->string('mail.allowed_recipients')
        )))->run(20),
        'payments' => static fn (): array => (new StripeEventWorker($pdo, $config->string('stripe.secret_key')))->run(20),
        'entitlements' => static fn (): array => (new EntitlementExpiryWorker($pdo, new DestinationLimitRepository($pdo), new AuditRepository($pdo)))->run(100),
    ];
    foreach ($jobs as $name => $run) {
        try {
            $result = $run();
            printf("%s %s %s\n", gmdate('c'), $name, json_encode($result, JSON_THROW_ON_ERROR));
            $failed = $failed || ($result['failed'] ?? 0) > 0;
        } catch (Throwable $exception) {
            error_log('Hostinger worker ' . $name . ' failed (' . $exception::class . ').');
            fwrite(STDERR, $name . " failed; inspect the private application log.\n");
            $failed = true;
        }
    }
} catch (Throwable $exception) {
    error_log('Hostinger workers failed (' . $exception::class . ').');
    fwrite(STDERR, "Worker initialization failed; inspect the private application log.\n");
    $failed = true;
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
exit($failed ? 1 : 0);
