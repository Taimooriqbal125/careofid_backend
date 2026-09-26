<?php

declare(strict_types=1);

namespace CareOfID\Domain\Identity;

use PDO;

final class PublicProfileRepository
{
    public function __construct(private PDO $database)
    {
    }

    public function findVisible(string $canonicalCoid): ?PublicProfile
    {
        $statement = $this->database->prepare(<<<'SQL'
SELECT c.id AS coid_id, c.coid, c.is_claimable, u.first_name, u.last_name,
       IF(u.is_profile_image_public, u.profile_image_path, NULL) AS profile_image_path,
       IF(u.is_phone_public, u.phone_e164, NULL) AS phone_e164
FROM coids c
INNER JOIN users u ON u.id = c.user_id
WHERE c.coid_lc = :coid_lc
  AND c.status = 'active'
  AND c.is_masked = FALSE
  AND c.deleted_at IS NULL
  AND u.lifecycle_state = 'active'
  AND ((u.account_type = 'normal' AND u.email_verified_at IS NOT NULL)
       OR u.account_type = 'placeholder')
  AND u.deleted_at IS NULL
LIMIT 1
SQL);
        $statement->execute(['coid_lc' => $canonicalCoid]);
        $row = $statement->fetch();
        if (!is_array($row)) {
            return null;
        }

        return new PublicProfile(
            (int) $row['coid_id'],
            $row['coid'],
            trim((string) $row['first_name'] . ' ' . (string) ($row['last_name'] ?? '')),
            is_string($row['profile_image_path']) && $row['profile_image_path'] !== '' ? $row['profile_image_path'] : null,
            is_string($row['phone_e164']) && $row['phone_e164'] !== '' ? $row['phone_e164'] : null,
            (bool)$row['is_claimable']
        );
    }

    public function findVisibleImage(string $canonicalCoid): ?string
    {
        $profile=$this->findVisible($canonicalCoid);
        return $profile?->profileImagePath;
    }
}
