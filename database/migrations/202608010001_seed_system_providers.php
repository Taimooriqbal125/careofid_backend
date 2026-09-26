<?php
declare(strict_types=1);
use CareOfID\Infrastructure\Database\Migration;
return new class implements Migration {
    public function description(): string { return 'Seed approved system provider catalog'; }
    public function up(): array { return [<<<'SQL'
INSERT INTO providers (slug, display_name, url_template, provenance, moderation_status, reviewed_at) VALUES
('facebook','Facebook','https://www.facebook.com/{handle}','system','active',CURRENT_TIMESTAMP(6)),
('github','GitHub','https://github.com/{handle}','system','active',CURRENT_TIMESTAMP(6)),
('instagram','Instagram','https://www.instagram.com/{handle}/','system','active',CURRENT_TIMESTAMP(6)),
('linkedin','LinkedIn','https://www.linkedin.com/in/{handle}','system','active',CURRENT_TIMESTAMP(6)),
('tiktok','TikTok','https://www.tiktok.com/@{handle}','system','active',CURRENT_TIMESTAMP(6)),
('twitter','X','https://x.com/{handle}','system','active',CURRENT_TIMESTAMP(6)),
('youtube','YouTube','https://www.youtube.com/@{handle}','system','active',CURRENT_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE display_name=VALUES(display_name), url_template=VALUES(url_template)
SQL]; }
    public function down(): array { return ["DELETE FROM providers WHERE provenance='system' AND slug IN ('facebook','github','instagram','linkedin','tiktok','twitter','youtube')"]; }
};
