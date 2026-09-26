<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Domain\Payment\StripeEventWorker;
use CareOfID\Infrastructure\Database\ConnectionFactory;

require dirname(__DIR__) . '/bootstrap/autoload.php';

$config = Config::fromEnvironment();
$worker = new StripeEventWorker(
    (new ConnectionFactory($config))->connection(),
    $config->string('stripe.secret_key')
);
$result = $worker->run(20);
printf("Payment events processed=%d ignored=%d failed=%d\n", $result['processed'], $result['ignored'], $result['failed']);
