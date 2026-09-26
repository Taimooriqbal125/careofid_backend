<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Infrastructure\Database\ConnectionFactory;
use CareOfID\Infrastructure\Messaging\OutboxWorker;
use CareOfID\Infrastructure\Messaging\SmtpClient;

require dirname(__DIR__) . '/bootstrap/autoload.php';

$config = Config::fromEnvironment();
$worker = new OutboxWorker(
    (new ConnectionFactory($config))->connection(),
    new SmtpClient(
        $config->string('mail.host'),
        $config->integer('mail.port'),
        $config->string('mail.from_address'),
        $config->string('mail.from_name'),
        $config->string('mail.encryption'),
        $config->string('mail.username'),
        $config->string('mail.password'),
        $config->string('mail.allowed_recipients')
    )
);
$result = $worker->run(20);
printf("Outbox processed=%d delivered=%d failed=%d\n", $result['processed'], $result['delivered'], $result['failed']);
