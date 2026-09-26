<?php
declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Add email-bound, one-time pilot invitations';
    }

    public function up(): array
    {
        return [<<<'SQL'
CREATE TABLE pilot_invitations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email_normalized VARCHAR(254) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    created_by_admin_id BIGINT UNSIGNED NOT NULL,
    reason VARCHAR(1000) NOT NULL,
    expires_at DATETIME(6) NOT NULL,
    consumed_at DATETIME(6) NULL,
    consumed_user_id BIGINT UNSIGNED NULL,
    revoked_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_pilot_invitation_token (token_hash),
    KEY idx_pilot_invitation_email (email_normalized),
    KEY idx_pilot_invitation_status (expires_at, consumed_at, revoked_at),
    CONSTRAINT fk_pilot_invitation_admin FOREIGN KEY (created_by_admin_id) REFERENCES admin_users(id),
    CONSTRAINT fk_pilot_invitation_user FOREIGN KEY (consumed_user_id) REFERENCES users(id)
) ENGINE=InnoDB
SQL,
        ];
    }

    public function down(): array
    {
        return ['DROP TABLE pilot_invitations'];
    }
};
