<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Preserve password reset and email change purposes for mobile challenges';
    }

    public function up(): array
    {
        return [
            "ALTER TABLE authentication_challenges MODIFY purpose ENUM('email_verification','password_reset','password_reset_code','email_change_current','email_change_new') NOT NULL",
        ];
    }

    public function down(): array
    {
        return [
            "ALTER TABLE authentication_challenges MODIFY purpose ENUM('email_verification','password_reset') NOT NULL",
        ];
    }
};
