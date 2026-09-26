<?php
declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string { return 'Add audited global and per-COID destination limits'; }
    public function up(): array { return [
        "CREATE TABLE application_settings (setting_key VARCHAR(100) NOT NULL PRIMARY KEY, setting_value VARCHAR(1000) NOT NULL, updated_by_admin_id BIGINT UNSIGNED NULL, updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6), CONSTRAINT fk_application_settings_admin FOREIGN KEY (updated_by_admin_id) REFERENCES admin_users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci",
        "INSERT INTO application_settings(setting_key,setting_value) VALUES('free_destination_limit','4')",
        'ALTER TABLE coids ADD COLUMN destination_limit_override SMALLINT UNSIGNED NULL AFTER is_masked',
    ]; }
    public function down(): array { return [
        'ALTER TABLE coids DROP COLUMN destination_limit_override',
        'DROP TABLE application_settings',
    ]; }
};
