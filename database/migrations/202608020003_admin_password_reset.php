<?php
declare(strict_types=1);
use CareOfID\Infrastructure\Database\Migration;
return new class implements Migration{
 public function description():string{return 'Add secure administrator password reset challenges';}
 public function up():array{return [<<<'SQL'
CREATE TABLE admin_password_reset_challenges (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 admin_user_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL,
 expires_at TIMESTAMP(6) NOT NULL,
 consumed_at TIMESTAMP(6) NULL,
 request_ip VARBINARY(16) NULL,
 request_user_agent VARCHAR(500) NULL,
 created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_admin_reset_token (token_hash),
 KEY idx_admin_reset_user_open (admin_user_id,consumed_at,expires_at),
 CONSTRAINT fk_admin_reset_user FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL];}
 public function down():array{return ['DROP TABLE admin_password_reset_challenges'];}
};
