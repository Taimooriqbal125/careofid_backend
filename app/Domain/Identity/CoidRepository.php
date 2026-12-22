<?php

declare(strict_types=1);

namespace CareOfID\Domain\Identity;

use PDO;

final class CoidRepository
{
    public function __construct(private PDO $database)
    {
    }

    /** @return array{id: int, user_id: int, coid: string, coid_lc: string, status: string, is_masked: int}|null */
    public function findByUser(int $userId): ?array
    {
        $statement = $this->database->prepare(
            "SELECT id, user_id, coid, coid_lc, status, is_masked, is_claimable FROM coids WHERE user_id = :user_id AND status <> 'deleted' AND deleted_at IS NULL LIMIT 1"
        );
        $statement->execute(['user_id' => $userId]);
        $coid = $statement->fetch();
        return is_array($coid) ? $coid : null;
    }

    public function create(int $userId, CoidValue $coid): int
    {
        $statement = $this->database->prepare(
            "INSERT INTO coids (user_id, coid, coid_lc, status, is_claimable, is_masked, free_limit_floor, free_limit_review_at) SELECT :user_id,:coid,:coid_lc,'active',FALSE,FALSE,CAST(setting_value AS UNSIGNED),DATE_ADD(CURRENT_TIMESTAMP(6),INTERVAL 1 YEAR) FROM application_settings WHERE setting_key='free_destination_limit'"
        );
        $statement->execute(['user_id' => $userId, 'coid' => $coid->display, 'coid_lc' => $coid->canonical]);
        return (int) $this->database->lastInsertId();
    }
}
