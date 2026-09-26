<?php
declare(strict_types=1);
use CareOfID\Infrastructure\Database\Migration;
return new class implements Migration{
 public function description():string{return 'Repair missing versioned legal acceptance columns after schema drift';}
 public function up():array{return [
  "SET @careofid_terms_version_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='terms_version')=0, 'ALTER TABLE users ADD COLUMN terms_version VARCHAR(40) NULL AFTER password_changed_at', 'DO 1')",
  'PREPARE careofid_terms_version_stmt FROM @careofid_terms_version_sql',
  'EXECUTE careofid_terms_version_stmt',
  'DEALLOCATE PREPARE careofid_terms_version_stmt',
  "SET @careofid_terms_accepted_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='terms_accepted_at')=0, 'ALTER TABLE users ADD COLUMN terms_accepted_at TIMESTAMP(6) NULL AFTER terms_version', 'DO 1')",
  'PREPARE careofid_terms_accepted_stmt FROM @careofid_terms_accepted_sql',
  'EXECUTE careofid_terms_accepted_stmt',
  'DEALLOCATE PREPARE careofid_terms_accepted_stmt',
 ];}
 public function down():array{return [];}
};
