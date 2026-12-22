<?php
declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string { return 'Track destination set changes for conditional administration'; }
    public function up(): array { return ['ALTER TABLE coids ADD COLUMN destination_set_version BIGINT UNSIGNED NOT NULL DEFAULT 0']; }
    public function down(): array { return ['ALTER TABLE coids DROP COLUMN destination_set_version']; }
};
