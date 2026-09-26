<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string { return 'Add legal-hold and retention disposal run controls'; }
    public function up(): array { return [
        "CREATE TABLE legal_holds (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, scope_category VARCHAR(100) NOT NULL, reason VARCHAR(1000) NOT NULL, authority VARCHAR(255) NOT NULL, placed_by_admin_id BIGINT UNSIGNED NULL, placed_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), review_at TIMESTAMP(6) NOT NULL, released_at TIMESTAMP(6) NULL, release_reason VARCHAR(1000) NULL, KEY idx_legal_holds_active(scope_category,released_at), CONSTRAINT fk_legal_hold_admin FOREIGN KEY(placed_by_admin_id) REFERENCES admin_users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci",
        "CREATE TABLE retention_disposal_runs (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, mode ENUM('dry_run','apply') NOT NULL, status ENUM('running','succeeded','failed') NOT NULL DEFAULT 'running', job_reference VARCHAR(100) NOT NULL, category_report JSON NULL, selected_count INT UNSIGNED NOT NULL DEFAULT 0, deleted_count INT UNSIGNED NOT NULL DEFAULT 0, held_count INT UNSIGNED NOT NULL DEFAULT 0, error_summary VARCHAR(1000) NULL, started_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), finished_at TIMESTAMP(6) NULL, UNIQUE KEY uq_retention_job_reference(job_reference), KEY idx_retention_runs_time(started_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci",
    ]; }
    public function down(): array { return ['DROP TABLE retention_disposal_runs','DROP TABLE legal_holds']; }
};
