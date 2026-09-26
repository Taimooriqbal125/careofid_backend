<?php
declare(strict_types=1);
use CareOfID\Infrastructure\Database\Migration;
return new class implements Migration {
    public function description(): string { return 'Add website destinations and admin-only unlimited entitlement override'; }
    public function up(): array { return [
        "ALTER TABLE users ADD COLUMN has_unlimited_destinations BOOLEAN NOT NULL DEFAULT FALSE AFTER account_type",
        "ALTER TABLE providers ADD COLUMN input_kind ENUM('handle','url') NOT NULL DEFAULT 'handle' AFTER url_template",
        <<<'SQL'
INSERT INTO providers (slug,display_name,url_template,input_kind,icon_path,provenance,moderation_status,reviewed_at) VALUES
('website-1','Website 1','{handle}','url','/assets/providers/link.svg','system','active',CURRENT_TIMESTAMP(6)),
('website-2','Website 2','{handle}','url','/assets/providers/link.svg','system','active',CURRENT_TIMESTAMP(6)),
('website-3','Website 3','{handle}','url','/assets/providers/link.svg','system','active',CURRENT_TIMESTAMP(6))
SQL,
    ]; }
    public function down(): array { return [
        "DELETE FROM providers WHERE slug IN ('website-1','website-2','website-3') AND provenance='system'",
        'ALTER TABLE providers DROP COLUMN input_kind',
        'ALTER TABLE users DROP COLUMN has_unlimited_destinations',
    ]; }
};
