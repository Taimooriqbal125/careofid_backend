<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/autoload.php';

use CareOfID\Config\Config;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Infrastructure\Database\ConnectionFactory;

$db = (new ConnectionFactory(Config::fromEnvironment()))->connection();
$db->exec('CREATE TEMPORARY TABLE providers (id INT PRIMARY KEY, slug VARCHAR(64), display_name VARCHAR(100), input_kind VARCHAR(10), moderation_status VARCHAR(20))');
$db->exec('CREATE TEMPORARY TABLE user_provider_handles (id INT PRIMARY KEY, coid_id INT, provider_id INT, handle_value VARCHAR(500), status VARCHAR(20))');
$db->exec("INSERT INTO providers VALUES (1,'active','Active','handle','active'),(2,'disabled','Disabled','url','disabled')");
$db->exec("INSERT INTO user_provider_handles VALUES (1,10,1,'first','active'),(2,10,2,'second','disabled'),(3,10,3,'orphan','active')");
$repository = new ProviderRepository($db);
$rows = $repository->allStoredDestinations(10);
if (count($rows) !== 3 || $rows[1]['provider_status'] !== 'disabled' || $rows[1]['destination_status'] !== 'disabled' || $rows[2]['provider_status'] !== null || $rows[2]['handle_value'] !== 'orphan') {
    throw new RuntimeException('Stored destination records were omitted or changed.');
}
if ($repository->allStoredDestinations(11) !== []) throw new RuntimeException('Empty destination set was not empty.');
echo "Admin destination read tests passed.\n";
