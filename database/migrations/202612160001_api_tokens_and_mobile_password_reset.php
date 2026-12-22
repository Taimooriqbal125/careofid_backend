<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Add revocable API tokens and mobile password reset codes';
    }

    public function up(): array
    {
        return [
            <<<'SQL'
CREATE TABLE api_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    admin_user_id BIGINT UNSIGNED NULL,
    token_hash CHAR(64) NOT NULL,
    token_type ENUM('access', 'refresh') NOT NULL,
    token_family CHAR(32) NOT NULL,
    session_version INT UNSIGNED NOT NULL,
    expires_at TIMESTAMP(6) NOT NULL,
    revoked_at TIMESTAMP(6) NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_api_tokens_hash (token_hash),
    KEY idx_api_tokens_user_family (user_id, token_family, revoked_at),
    KEY idx_api_tokens_admin_family (admin_user_id, token_family, revoked_at),
    KEY idx_api_tokens_expiry (expires_at),
    CONSTRAINT chk_api_tokens_single_owner CHECK (
        (user_id IS NOT NULL AND admin_user_id IS NULL)
        OR (user_id IS NULL AND admin_user_id IS NOT NULL)
    ),
    CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_api_tokens_admin FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            "ALTER TABLE authentication_challenges MODIFY purpose ENUM('email_verification', 'password_reset', 'password_reset_code') NOT NULL",
        ];
    }

    public function down(): array
    {
        return [
            "DELETE FROM authentication_challenges WHERE purpose = 'password_reset_code'",
            "ALTER TABLE authentication_challenges MODIFY purpose ENUM('email_verification', 'password_reset') NOT NULL",
            'DROP TABLE IF EXISTS api_tokens',
        ];
    }
};
