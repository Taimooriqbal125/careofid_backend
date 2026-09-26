<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Implement staging feedback for OTP verification, change requests, grandfathered limits, and contact tickets';
    }

    public function up(): array
    {
        return [
            "ALTER TABLE authentication_challenges MODIFY purpose ENUM('email_verification','password_reset','email_change_current','email_change_new') NOT NULL, ADD COLUMN destination_email_normalized VARCHAR(254) NULL AFTER purpose, ADD COLUMN last_sent_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) AFTER attempt_count",
            "CREATE TABLE coid_change_requests (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, coid_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, requested_coid VARCHAR(32) NOT NULL, requested_coid_lc VARCHAR(32) NOT NULL, reason TEXT NOT NULL, status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending', decision_reason TEXT NULL, processed_by_admin_id BIGINT UNSIGNED NULL, submitted_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), processed_at TIMESTAMP(6) NULL, updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6), UNIQUE KEY uq_coid_change_pending_user (user_id,status), KEY idx_coid_change_status (status,submitted_at), KEY idx_coid_change_requested (requested_coid_lc,status), CONSTRAINT fk_coid_change_coid FOREIGN KEY(coid_id) REFERENCES coids(id) ON DELETE RESTRICT, CONSTRAINT fk_coid_change_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT, CONSTRAINT fk_coid_change_admin FOREIGN KEY(processed_by_admin_id) REFERENCES admin_users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci",
            "CREATE TABLE email_change_requests (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, old_email_normalized VARCHAR(254) NOT NULL, new_email_normalized VARCHAR(254) NOT NULL, reason TEXT NOT NULL, status ENUM('pending_current','pending_new','completed','cancelled','expired') NOT NULL DEFAULT 'pending_current', created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), current_verified_at TIMESTAMP(6) NULL, completed_at TIMESTAMP(6) NULL, updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6), KEY idx_email_change_user_status(user_id,status), KEY idx_email_change_new_status(new_email_normalized,status), CONSTRAINT fk_email_change_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci",
            "ALTER TABLE coids ADD COLUMN free_limit_floor SMALLINT UNSIGNED NULL AFTER destination_limit_override, ADD COLUMN free_limit_review_at TIMESTAMP(6) NULL AFTER free_limit_floor",
            "UPDATE coids c JOIN application_settings s ON s.setting_key='free_destination_limit' SET c.free_limit_floor=CAST(s.setting_value AS UNSIGNED), c.free_limit_review_at=TIMESTAMP(DATE_ADD(DATE(c.created_at), INTERVAL (TIMESTAMPDIFF(YEAR, DATE(c.created_at), CURRENT_DATE) + 1) YEAR)) WHERE c.free_limit_floor IS NULL",
            "CREATE TABLE contact_tickets (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, reference_code VARCHAR(24) NOT NULL, name VARCHAR(150) NOT NULL, reply_email_normalized VARCHAR(254) NOT NULL, category VARCHAR(30) NOT NULL, subject VARCHAR(150) NOT NULL, message TEXT NOT NULL, status ENUM('new','open','in_progress','resolved','spam') NOT NULL DEFAULT 'new', assigned_admin_id BIGINT UNSIGNED NULL, resolution_note TEXT NULL, submitted_ip VARBINARY(16) NULL, submitted_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6), UNIQUE KEY uq_contact_reference(reference_code), KEY idx_contact_status_time(status,submitted_at), CONSTRAINT fk_contact_assignee FOREIGN KEY(assigned_admin_id) REFERENCES admin_users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci",
            "DELETE FROM application_settings WHERE setting_key IN ('founding_upgrade_limit','intro_offer_ends_at')",
        ];
    }

    public function down(): array
    {
        return [
            "INSERT IGNORE INTO application_settings(setting_key,setting_value) VALUES('founding_upgrade_limit','1000'),('intro_offer_ends_at','2026-12-31 23:59:59')",
            'DROP TABLE IF EXISTS contact_tickets',
            'ALTER TABLE coids DROP COLUMN free_limit_review_at, DROP COLUMN free_limit_floor',
            'DROP TABLE IF EXISTS email_change_requests',
            'DROP TABLE IF EXISTS coid_change_requests',
            "ALTER TABLE authentication_challenges DROP COLUMN last_sent_at, DROP COLUMN destination_email_normalized, MODIFY purpose ENUM('email_verification','password_reset') NOT NULL",
        ];
    }
};
