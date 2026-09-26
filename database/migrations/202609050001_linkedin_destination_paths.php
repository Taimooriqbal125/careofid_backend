<?php
declare(strict_types=1);
use CareOfID\Infrastructure\Database\Migration;
return new class implements Migration {
    public function description(): string { return 'Support LinkedIn personal and company destination paths'; }
    public function up(): array { return [
        "UPDATE user_provider_handles h JOIN providers p ON p.id=h.provider_id SET h.handle_value=CONCAT('in/',h.handle_value) WHERE p.slug='linkedin' AND h.handle_value NOT LIKE 'in/%' AND h.handle_value NOT LIKE 'company/%'",
        "UPDATE providers SET url_template='https://www.linkedin.com/{handle}' WHERE slug='linkedin'",
    ]; }
    public function down(): array { return [
        "UPDATE providers SET url_template='https://www.linkedin.com/in/{handle}' WHERE slug='linkedin'",
        "UPDATE user_provider_handles h JOIN providers p ON p.id=h.provider_id SET h.handle_value=SUBSTRING(h.handle_value,4) WHERE p.slug='linkedin' AND h.handle_value LIKE 'in/%'",
    ]; }
};
