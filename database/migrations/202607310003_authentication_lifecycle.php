<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Add login session versioning and password lifecycle fields';
    }

    public function up(): array
    {
        return [
            'ALTER TABLE users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER password_hash',
            'ALTER TABLE users ADD COLUMN password_changed_at TIMESTAMP(6) NULL AFTER email_verified_at',
            'ALTER TABLE authentication_challenges ADD KEY idx_auth_challenges_hash_purpose (token_hash, purpose)',
        ];
    }

    public function down(): array
    {
        return [
            'ALTER TABLE authentication_challenges DROP INDEX idx_auth_challenges_hash_purpose',
            'ALTER TABLE users DROP COLUMN password_changed_at',
            'ALTER TABLE users DROP COLUMN session_version',
        ];
    }
};

