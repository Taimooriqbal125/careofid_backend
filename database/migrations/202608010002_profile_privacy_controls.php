<?php
declare(strict_types=1);
use CareOfID\Infrastructure\Database\Migration;
return new class implements Migration {
 public function description():string{return 'Add explicit profile image and phone visibility controls';}
 public function up():array{return ['ALTER TABLE users ADD COLUMN is_profile_image_public BOOLEAN NOT NULL DEFAULT FALSE AFTER profile_image_path','ALTER TABLE users ADD COLUMN is_phone_public BOOLEAN NOT NULL DEFAULT FALSE AFTER phone_e164'];}
 public function down():array{return ['ALTER TABLE users DROP COLUMN is_phone_public','ALTER TABLE users DROP COLUMN is_profile_image_public'];}
};
