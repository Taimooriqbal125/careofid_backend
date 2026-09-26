<?php
declare(strict_types=1);
use CareOfID\Infrastructure\Database\Migration;
return new class implements Migration{
 public function description():string{return 'Record versioned user acceptance of platform legal terms';}
 public function up():array{return ["ALTER TABLE users ADD COLUMN terms_version VARCHAR(40) NULL AFTER password_changed_at, ADD COLUMN terms_accepted_at TIMESTAMP(6) NULL AFTER terms_version"] ;}
 public function down():array{return ['ALTER TABLE users DROP COLUMN terms_accepted_at, DROP COLUMN terms_version'];}
};
