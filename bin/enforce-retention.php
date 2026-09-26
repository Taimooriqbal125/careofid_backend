<?php

declare(strict_types=1);

use CareOfID\Config\Config;
use CareOfID\Domain\Support\RetentionWorker;
use CareOfID\Infrastructure\Database\ConnectionFactory;

require dirname(__DIR__).'/bootstrap/autoload.php';

$apply=in_array('--apply',$argv,true);$limit=1000;foreach($argv as $argument)if(str_starts_with($argument,'--limit='))$limit=(int)substr($argument,8);
$result=(new RetentionWorker((new ConnectionFactory(Config::fromEnvironment()))->connection()))->run($apply,$limit);
printf("Retention %s run=%d selected=%d deleted=%d held_categories=%d\n",$result['mode'],$result['run_id'],$result['selected'],$result['deleted'],$result['held']);
foreach($result['categories'] as $category=>$row)printf("%-36s cutoff=%s selected=%d deleted=%d%s\n",$category,$row['cutoff'],$row['selected'],$row['deleted'],$row['held']?' HELD':'');
