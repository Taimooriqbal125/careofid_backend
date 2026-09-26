<?php
declare(strict_types=1);
use CareOfID\Infrastructure\Database\Migration;
return new class implements Migration{
 public function description():string{return 'Add administrator session invalidation controls';}
 public function up():array{return ['ALTER TABLE admin_users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER status','ALTER TABLE admin_users ADD COLUMN password_changed_at TIMESTAMP(6) NULL AFTER password_hash'];}
 public function down():array{return ['ALTER TABLE admin_users DROP COLUMN password_changed_at','ALTER TABLE admin_users DROP COLUMN session_version'];}
};
