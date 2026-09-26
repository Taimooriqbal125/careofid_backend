<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Add authentication rate limiting and outbox delivery controls';
    }

    public function up(): array
    {
        return [
            <<<'SQL'
CREATE TABLE rate_limit_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    action_key VARCHAR(100) NOT NULL,
    subject_hash BINARY(32) NOT NULL,
    occurred_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_rate_limit_window (action_key, subject_hash, occurred_at),
    KEY idx_rate_limit_retention (occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            'ALTER TABLE outbox_messages ADD COLUMN locked_at TIMESTAMP(6) NULL AFTER next_attempt_at',
            'ALTER TABLE outbox_messages ADD COLUMN message_id VARCHAR(255) NULL AFTER recipient_reference',
            'ALTER TABLE outbox_messages ADD UNIQUE KEY uq_outbox_message_id (message_id)',
        ];
    }

    public function down(): array
    {
        return [
            'ALTER TABLE outbox_messages DROP INDEX uq_outbox_message_id',
            'ALTER TABLE outbox_messages DROP COLUMN message_id',
            'ALTER TABLE outbox_messages DROP COLUMN locked_at',
            'DROP TABLE IF EXISTS rate_limit_events',
        ];
    }
};

