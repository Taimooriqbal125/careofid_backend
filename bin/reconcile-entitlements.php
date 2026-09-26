<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Domain\Payment\EntitlementExpiryWorker;
use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Infrastructure\Audit\AuditRepository;
use CareOfID\Infrastructure\Database\ConnectionFactory;

require dirname(__DIR__).'/bootstrap/autoload.php';
$db=(new ConnectionFactory(Config::fromEnvironment()))->connection();
$result=(new EntitlementExpiryWorker($db,new DestinationLimitRepository($db),new AuditRepository($db)))->run(100);
printf("Entitlements expired=%d destinations_disabled=%d failed=%d\n",$result['expired'],$result['disabled'],$result['failed']);
