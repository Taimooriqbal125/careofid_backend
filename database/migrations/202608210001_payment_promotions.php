<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string { return 'Add transactional Stripe promotion allocation controls'; }
    public function up(): array { return [
        "INSERT INTO application_settings(setting_key,setting_value) VALUES('founding_upgrade_limit','1000'),('intro_offer_ends_at','2026-12-31 23:59:59')",
        "CREATE TABLE payment_test_users (user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, reason VARCHAR(500) NOT NULL, created_by_admin_id BIGINT UNSIGNED NULL, active BOOLEAN NOT NULL DEFAULT TRUE, created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6), CONSTRAINT fk_payment_test_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT, CONSTRAINT fk_payment_test_admin FOREIGN KEY(created_by_admin_id) REFERENCES admin_users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci",
        "CREATE TABLE payment_promotion_allocations (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, coid_id BIGINT UNSIGNED NOT NULL, offer ENUM('founding_free','intro_2026','standard') NOT NULL, counts_toward_founding BOOLEAN NOT NULL DEFAULT FALSE, status ENUM('reserved','checkout_created','activated','released') NOT NULL DEFAULT 'reserved', stripe_checkout_session_id VARCHAR(255) NULL, reserved_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), reservation_expires_at TIMESTAMP(6) NOT NULL, activated_at TIMESTAMP(6) NULL, updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6), UNIQUE KEY uq_payment_promotion_user(user_id), UNIQUE KEY uq_payment_promotion_coid(coid_id), UNIQUE KEY uq_payment_promotion_checkout(stripe_checkout_session_id), KEY idx_payment_promotion_capacity(offer,counts_toward_founding,status), CONSTRAINT fk_payment_promotion_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT, CONSTRAINT fk_payment_promotion_coid FOREIGN KEY(coid_id) REFERENCES coids(id) ON DELETE RESTRICT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci",
    ]; }
    public function down(): array { return [
        'DROP TABLE payment_promotion_allocations',
        'DROP TABLE payment_test_users',
        "DELETE FROM application_settings WHERE setting_key IN ('founding_upgrade_limit','intro_offer_ends_at')",
    ]; }
};
