<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Allow accounts and administrative COIDs to omit last name or suffix';
    }

    public function up(): array
    {
        return ['ALTER TABLE users MODIFY last_name VARCHAR(100) NULL'];
    }

    public function down(): array
    {
        return ["UPDATE users SET last_name='' WHERE last_name IS NULL", 'ALTER TABLE users MODIFY last_name VARCHAR(100) NOT NULL'];
    }
};
