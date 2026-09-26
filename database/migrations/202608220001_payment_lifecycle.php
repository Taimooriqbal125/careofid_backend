<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string { return 'Add subscription cancellation, grace-period, and refund-request controls'; }
    public function up(): array { return [
        "ALTER TABLE entitlements ADD COLUMN cancel_at_period_end BOOLEAN NOT NULL DEFAULT FALSE AFTER expires_at, ADD COLUMN cancelled_at TIMESTAMP(6) NULL AFTER cancel_at_period_end, ADD COLUMN grace_ends_at TIMESTAMP(6) NULL AFTER cancelled_at, ADD COLUMN initial_paid_at TIMESTAMP(6) NULL AFTER grace_ends_at",
        "CREATE TABLE payment_refund_requests (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, entitlement_id BIGINT UNSIGNED NOT NULL, status ENUM('pending','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending', reason VARCHAR(1000) NOT NULL, requested_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), decided_at TIMESTAMP(6) NULL, decided_by_admin_id BIGINT UNSIGNED NULL, decision_reason VARCHAR(1000) NULL, UNIQUE KEY uq_refund_request_open(user_id,status), KEY idx_refund_request_status(status,requested_at), CONSTRAINT fk_refund_request_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT, CONSTRAINT fk_refund_request_entitlement FOREIGN KEY(entitlement_id) REFERENCES entitlements(id) ON DELETE RESTRICT, CONSTRAINT fk_refund_request_admin FOREIGN KEY(decided_by_admin_id) REFERENCES admin_users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci",
    ]; }
    public function down(): array { return [
        'DROP TABLE payment_refund_requests',
        'ALTER TABLE entitlements DROP COLUMN initial_paid_at, DROP COLUMN grace_ends_at, DROP COLUMN cancelled_at, DROP COLUMN cancel_at_period_end',
    ]; }
};
