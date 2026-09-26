<?php
declare(strict_types=1);
use CareOfID\Infrastructure\Database\Migration;
return new class implements Migration {
 public function description():string{return 'Enforce one pending COID and email change request per user without limiting history';}
 public function up():array{return [
  'ALTER TABLE coid_change_requests ADD KEY idx_coid_change_user(user_id), DROP INDEX uq_coid_change_pending_user, ADD COLUMN pending_user_id BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status=\'pending\',user_id,NULL)) STORED, ADD UNIQUE KEY uq_coid_change_pending_user(pending_user_id)',
 ];}
 public function down():array{return [
  'ALTER TABLE coid_change_requests DROP INDEX uq_coid_change_pending_user, DROP COLUMN pending_user_id, DROP INDEX idx_coid_change_user, ADD UNIQUE KEY uq_coid_change_pending_user(user_id,status)',
 ];}
};
