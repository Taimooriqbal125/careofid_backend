<?php

declare(strict_types=1);

namespace CareOfID\Domain\Identity;

use CareOfID\Infrastructure\Audit\AuditRepository;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

final class CoidCreationService
{
    public function __construct(
        private PDO $database,
        private CoidRepository $coids,
        private CoidValidator $validator,
        private AuditRepository $audit
    ) {
    }

    public function create(int $userId, string $requested, string $correlationId, ?string $ip, string $userAgent): CoidCreationResult
    {
        try {
            $coid = $this->validator->validate($requested);
        } catch (InvalidArgumentException $exception) {
            return CoidCreationResult::failed($exception->getMessage());
        }

        $this->database->beginTransaction();
        try {
            $lock = $this->database->prepare(
                "SELECT id, lifecycle_state, email_verified_at FROM users WHERE id = :id AND account_type = 'normal' AND deleted_at IS NULL FOR UPDATE"
            );
            $lock->execute(['id' => $userId]);
            $user = $lock->fetch();
            if (!is_array($user) || $user['lifecycle_state'] !== 'active' || $user['email_verified_at'] === null) {
                $this->database->rollBack();
                return CoidCreationResult::failed('Your account must be active and verified before creating a COID.');
            }
            if ($this->coids->findByUser($userId) !== null) {
                $this->database->rollBack();
                return CoidCreationResult::failed('Your account already owns a COID.');
            }
            $coidId = $this->coids->create($userId, $coid);
            $this->audit->userEvent(
                $userId,
                'coid.created',
                'coid',
                $coidId,
                $correlationId,
                $ip,
                $userAgent,
                ['coid' => $coid->display]
            );
            $this->database->commit();
            return CoidCreationResult::created($coid->display);
        } catch (PDOException $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            if ($exception->getCode() === '23000') {
                return CoidCreationResult::failed('That COID is unavailable. Choose another one.');
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }
}

