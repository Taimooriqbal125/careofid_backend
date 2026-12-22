<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Restore email change verification purposes on authentication challenges';
    }

    public function up(): array
    {
        return [
            "ALTER TABLE authentication_challenges MODIFY purpose ENUM('email_verification','password_reset','email_change_current','email_change_new') NOT NULL",
        ];
    }

    public function down(): array
    {
        return [
            "ALTER TABLE authentication_challenges MODIFY purpose ENUM('email_verification','password_reset') NOT NULL",
        ];
    }
};
