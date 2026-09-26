<?php
declare(strict_types=1);
use CareOfID\Infrastructure\Database\Migration;
return new class implements Migration{
 public function description():string{return 'Add administrator MFA replay and recovery controls';}
 public function up():array{return ['ALTER TABLE admin_users ADD COLUMN mfa_last_counter BIGINT NULL AFTER mfa_enabled_at',<<<'SQL'
CREATE TABLE admin_mfa_recovery_codes (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 admin_user_id BIGINT UNSIGNED NOT NULL,
 code_hash CHAR(64) NOT NULL,
 used_at TIMESTAMP(6) NULL,
 created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_admin_recovery_hash (admin_user_id,code_hash),
 CONSTRAINT fk_admin_recovery_user FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL];}
 public function down():array{return ['DROP TABLE IF EXISTS admin_mfa_recovery_codes','ALTER TABLE admin_users DROP COLUMN mfa_last_counter'];}
};
