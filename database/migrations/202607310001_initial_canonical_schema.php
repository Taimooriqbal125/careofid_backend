<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Create the initial canonical CareOfID application schema';
    }

    public function up(): array
    {
        return [
            <<<'SQL'
CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email_normalized VARCHAR(254) NULL,
    password_hash VARCHAR(255) NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone_e164 VARCHAR(20) NULL,
    profile_image_path VARCHAR(500) NULL,
    account_type ENUM('normal', 'placeholder', 'service') NOT NULL DEFAULT 'normal',
    lifecycle_state ENUM('pending_verification', 'active', 'pending_claim', 'scheduled_deletion', 'deleted') NOT NULL DEFAULT 'pending_verification',
    email_verified_at TIMESTAMP(6) NULL,
    deletion_scheduled_at TIMESTAMP(6) NULL,
    deleted_at TIMESTAMP(6) NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_users_email_normalized (email_normalized),
    KEY idx_users_lifecycle (lifecycle_state, created_at),
    CONSTRAINT chk_users_identity CHECK (
        (account_type = 'normal' AND email_normalized IS NOT NULL AND password_hash IS NOT NULL)
        OR account_type IN ('placeholder', 'service')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE coids (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    coid VARCHAR(32) NOT NULL,
    coid_lc VARCHAR(32) NOT NULL,
    status ENUM('active', 'inactive', 'deleted') NOT NULL DEFAULT 'active',
    is_claimable BOOLEAN NOT NULL DEFAULT FALSE,
    is_masked BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at TIMESTAMP(6) NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_coids_coid_lc (coid_lc),
    UNIQUE KEY uq_coids_user_id (user_id),
    KEY idx_coids_public (status, is_masked, deleted_at),
    CONSTRAINT fk_coids_user FOREIGN KEY (user_id) REFERENCES users (id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_coids_format CHECK (coid REGEXP '^[A-Za-z][A-Za-z0-9._-]{2,31}$'),
    CONSTRAINT chk_coids_canonical CHECK (coid_lc = LOWER(coid))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE providers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(64) NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    url_template VARCHAR(1000) NOT NULL,
    icon_path VARCHAR(500) NULL,
    provenance ENUM('system', 'admin', 'user_request') NOT NULL DEFAULT 'system',
    moderation_status ENUM('pending', 'active', 'disabled', 'rejected') NOT NULL DEFAULT 'pending',
    created_by_user_id BIGINT UNSIGNED NULL,
    reviewed_by_admin_id BIGINT UNSIGNED NULL,
    reviewed_at TIMESTAMP(6) NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_providers_slug (slug),
    KEY idx_providers_status (moderation_status, display_name),
    CONSTRAINT fk_providers_created_by_user FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_providers_slug CHECK (slug REGEXP '^[a-z][a-z0-9-]{1,63}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE user_provider_handles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    coid_id BIGINT UNSIGNED NOT NULL,
    provider_id BIGINT UNSIGNED NOT NULL,
    handle_value VARCHAR(500) NOT NULL,
    status ENUM('active', 'disabled') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_handles_coid_provider (coid_id, provider_id),
    KEY idx_handles_provider_value (provider_id, handle_value(191)),
    CONSTRAINT fk_handles_coid FOREIGN KEY (coid_id) REFERENCES coids (id) ON DELETE CASCADE,
    CONSTRAINT fk_handles_provider FOREIGN KEY (provider_id) REFERENCES providers (id) ON DELETE RESTRICT,
    CONSTRAINT chk_handles_not_empty CHECK (CHAR_LENGTH(TRIM(handle_value)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE admin_users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email_normalized VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    display_name VARCHAR(150) NOT NULL,
    role ENUM('viewer', 'admin', 'superadmin') NOT NULL DEFAULT 'viewer',
    status ENUM('active', 'suspended', 'disabled') NOT NULL DEFAULT 'active',
    mfa_secret_encrypted TEXT NULL,
    mfa_enabled_at TIMESTAMP(6) NULL,
    failed_login_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until TIMESTAMP(6) NULL,
    last_login_at TIMESTAMP(6) NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_admin_users_email (email_normalized),
    KEY idx_admin_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            'ALTER TABLE providers ADD CONSTRAINT fk_providers_reviewer FOREIGN KEY (reviewed_by_admin_id) REFERENCES admin_users (id) ON DELETE SET NULL',
            <<<'SQL'
CREATE TABLE coid_claims (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    coid_id BIGINT UNSIGNED NOT NULL,
    claimant_user_id BIGINT UNSIGNED NOT NULL,
    old_owner_user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('pending', 'approved', 'rejected', 'cancelled', 'superseded') NOT NULL DEFAULT 'pending',
    claimant_statement TEXT NOT NULL,
    evidence_metadata JSON NULL,
    decision_reason TEXT NULL,
    processed_by_admin_id BIGINT UNSIGNED NULL,
    submitted_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    processed_at TIMESTAMP(6) NULL,
    updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    KEY idx_claims_coid_status (coid_id, status, submitted_at),
    KEY idx_claims_claimant_status (claimant_user_id, status, submitted_at),
    CONSTRAINT fk_claims_coid FOREIGN KEY (coid_id) REFERENCES coids (id) ON DELETE RESTRICT,
    CONSTRAINT fk_claims_claimant FOREIGN KEY (claimant_user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_claims_old_owner FOREIGN KEY (old_owner_user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_claims_processor FOREIGN KEY (processed_by_admin_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE entitlements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    plan ENUM('free', 'paid') NOT NULL DEFAULT 'free',
    status ENUM('pending', 'active', 'past_due', 'cancelled', 'refunded', 'disputed', 'expired') NOT NULL DEFAULT 'active',
    stripe_customer_id VARCHAR(255) NULL,
    stripe_subscription_id VARCHAR(255) NULL,
    effective_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    expires_at TIMESTAMP(6) NULL,
    last_external_event_id VARCHAR(255) NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_entitlements_user (user_id),
    UNIQUE KEY uq_entitlements_customer (stripe_customer_id),
    UNIQUE KEY uq_entitlements_subscription (stripe_subscription_id),
    CONSTRAINT fk_entitlements_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE payment_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    external_event_id VARCHAR(255) NOT NULL,
    event_type VARCHAR(150) NOT NULL,
    object_id VARCHAR(255) NULL,
    status ENUM('received', 'processing', 'processed', 'retry', 'failed', 'ignored') NOT NULL DEFAULT 'received',
    payload_sha256 CHAR(64) NOT NULL,
    attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    error_code VARCHAR(100) NULL,
    error_summary VARCHAR(500) NULL,
    external_created_at TIMESTAMP(6) NULL,
    received_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    processed_at TIMESTAMP(6) NULL,
    UNIQUE KEY uq_payment_events_external_id (external_event_id),
    KEY idx_payment_events_status (status, received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE audit_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    actor_type ENUM('user', 'admin', 'system') NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    target_type VARCHAR(100) NULL,
    target_id BIGINT UNSIGNED NULL,
    ip_address VARBINARY(16) NULL,
    user_agent VARCHAR(500) NULL,
    correlation_id CHAR(16) NOT NULL,
    detail JSON NULL,
    occurred_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_audit_action_time (action, occurred_at),
    KEY idx_audit_target (target_type, target_id, occurred_at),
    KEY idx_audit_actor (actor_type, actor_id, occurred_at),
    KEY idx_audit_correlation (correlation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE analytics_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event_type ENUM('search', 'profile_view', 'provider_forward', 'qr_download') NOT NULL,
    source VARCHAR(50) NOT NULL DEFAULT 'direct',
    coid_id BIGINT UNSIGNED NULL,
    provider_id BIGINT UNSIGNED NULL,
    visitor_key BINARY(32) NULL,
    occurred_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_analytics_type_time (event_type, occurred_at),
    KEY idx_analytics_coid_time (coid_id, occurred_at),
    CONSTRAINT fk_analytics_coid FOREIGN KEY (coid_id) REFERENCES coids (id) ON DELETE SET NULL,
    CONSTRAINT fk_analytics_provider FOREIGN KEY (provider_id) REFERENCES providers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE authentication_challenges (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    purpose ENUM('email_verification', 'password_reset') NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at TIMESTAMP(6) NOT NULL,
    consumed_at TIMESTAMP(6) NULL,
    attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    requested_ip VARBINARY(16) NULL,
    requested_user_agent VARCHAR(500) NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_auth_challenges_hash (token_hash),
    KEY idx_auth_challenges_user_purpose (user_id, purpose, created_at),
    KEY idx_auth_challenges_expiry (expires_at),
    CONSTRAINT fk_auth_challenges_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE outbox_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    message_type VARCHAR(100) NOT NULL,
    recipient_reference VARCHAR(255) NOT NULL,
    payload JSON NOT NULL,
    status ENUM('pending', 'processing', 'retry', 'delivered', 'failed') NOT NULL DEFAULT 'pending',
    attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    delivered_at TIMESTAMP(6) NULL,
    terminal_at TIMESTAMP(6) NULL,
    error_code VARCHAR(100) NULL,
    error_summary VARCHAR(500) NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_outbox_work (status, next_attempt_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE job_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    job_name VARCHAR(100) NOT NULL,
    lock_key VARCHAR(150) NOT NULL,
    status ENUM('running', 'succeeded', 'failed', 'abandoned') NOT NULL DEFAULT 'running',
    selected_count INT UNSIGNED NOT NULL DEFAULT 0,
    processed_count INT UNSIGNED NOT NULL DEFAULT 0,
    skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
    failed_count INT UNSIGNED NOT NULL DEFAULT 0,
    error_summary VARCHAR(1000) NULL,
    started_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    finished_at TIMESTAMP(6) NULL,
    KEY idx_job_runs_name_time (job_name, started_at),
    KEY idx_job_runs_status (status, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
            <<<'SQL'
CREATE TABLE login_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    surface ENUM('user', 'admin') NOT NULL,
    identifier_hash BINARY(32) NOT NULL,
    client_key BINARY(32) NOT NULL,
    outcome ENUM('success', 'invalid', 'blocked', 'inactive') NOT NULL,
    occurred_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_login_attempts_identifier (surface, identifier_hash, occurred_at),
    KEY idx_login_attempts_client (surface, client_key, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        ];
    }

    public function down(): array
    {
        return [
            'DROP TABLE IF EXISTS login_attempts',
            'DROP TABLE IF EXISTS job_runs',
            'DROP TABLE IF EXISTS outbox_messages',
            'DROP TABLE IF EXISTS authentication_challenges',
            'DROP TABLE IF EXISTS analytics_events',
            'DROP TABLE IF EXISTS audit_events',
            'DROP TABLE IF EXISTS payment_events',
            'DROP TABLE IF EXISTS entitlements',
            'DROP TABLE IF EXISTS coid_claims',
            'DROP TABLE IF EXISTS user_provider_handles',
            'DROP TABLE IF EXISTS providers',
            'DROP TABLE IF EXISTS admin_users',
            'DROP TABLE IF EXISTS coids',
            'DROP TABLE IF EXISTS users',
        ];
    }
};
