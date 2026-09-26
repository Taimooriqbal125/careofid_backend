<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use CareOfID\Infrastructure\Audit\AuditRepository;
use CareOfID\Infrastructure\Messaging\OutboxRepository;
use CareOfID\Support\Clock;
use DateInterval;
use InvalidArgumentException;
use PDO;

final class PilotInvitationService
{
    public function __construct(
        private PDO $database,
        private EmailNormalizer $emails,
        private OutboxRepository $outbox,
        private AuditRepository $audit,
        private Clock $clock,
        private string $applicationUrl
    ) {
    }

    /** @return array<string, mixed>|null */
    public function inspect(string $token): ?array
    {
        if (!$this->validToken($token)) {
            return null;
        }
        $statement = $this->database->prepare(<<<'SQL'
SELECT id, email_normalized, expires_at
FROM pilot_invitations
WHERE token_hash = :token_hash
  AND consumed_at IS NULL
  AND revoked_at IS NULL
  AND expires_at > CURRENT_TIMESTAMP(6)
LIMIT 1
SQL);
        $statement->execute(['token_hash' => hash('sha256', $token)]);
        $row = $statement->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function recent(): array
    {
        return $this->database->query(<<<'SQL'
SELECT i.id, i.email_normalized, i.expires_at, i.consumed_at, i.revoked_at, i.created_at,
       a.display_name AS created_by
FROM pilot_invitations i
JOIN admin_users a ON a.id = i.created_by_admin_id
ORDER BY i.id DESC
LIMIT 100
SQL)->fetchAll();
    }

    public function create(int $adminId, string $email, int $validDays, string $reason, string $correlationId, ?string $ip, string $userAgent): void
    {
        $email = $this->emails->normalize($email);
        $reason = trim($reason);
        if ($validDays < 1 || $validDays > 30) {
            throw new InvalidArgumentException('Invitation validity must be between 1 and 30 days.');
        }
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000) {
            throw new InvalidArgumentException('Administrative reason must contain 10 to 1000 characters.');
        }
        $existing = $this->database->prepare('SELECT id FROM users WHERE email_normalized = :email LIMIT 1');
        $existing->execute(['email' => $email]);
        if ($existing->fetchColumn() !== false) {
            throw new InvalidArgumentException('That email already belongs to a CareOfID user.');
        }

        $token = bin2hex(random_bytes(32));
        $now = $this->clock->now();
        $expires = $now->add(new DateInterval('P'.$validDays.'D'));
        $this->database->beginTransaction();
        try {
            $supersede = $this->database->prepare('UPDATE pilot_invitations SET revoked_at = CURRENT_TIMESTAMP(6) WHERE email_normalized = :email AND consumed_at IS NULL AND revoked_at IS NULL');
            $supersede->execute(['email' => $email]);
            $statement = $this->database->prepare(<<<'SQL'
INSERT INTO pilot_invitations
    (email_normalized, token_hash, created_by_admin_id, reason, expires_at)
VALUES
    (:email, :token_hash, :admin_id, :reason, :expires_at)
SQL);
            $statement->execute([
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'admin_id' => $adminId,
                'reason' => $reason,
                'expires_at' => $expires->format('Y-m-d H:i:s.u'),
            ]);
            $invitationId = (int) $this->database->lastInsertId();
            $this->outbox->enqueue('pilot_invitation', $email, [
                'invitation_url' => rtrim($this->applicationUrl, '/').'/signup?invite='.rawurlencode($token),
                'expires_at' => $expires->format('F j, Y g:i A T'),
            ]);
            $this->audit->adminEvent($adminId, 'pilot_invitation_created', 'pilot_invitation', $invitationId, $correlationId, $ip, $userAgent, ['email' => $email, 'valid_days' => $validDays, 'reason' => $reason]);
            $this->database->commit();
        } catch (\Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
    }

    public function revoke(int $adminId, int $invitationId, string $reason, string $correlationId, ?string $ip, string $userAgent): bool
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000) {
            throw new InvalidArgumentException('Administrative reason must contain 10 to 1000 characters.');
        }
        $this->database->beginTransaction();
        try {
            $statement = $this->database->prepare('UPDATE pilot_invitations SET revoked_at = CURRENT_TIMESTAMP(6) WHERE id = :id AND consumed_at IS NULL AND revoked_at IS NULL');
            $statement->execute(['id' => $invitationId]);
            if ($statement->rowCount() !== 1) {
                $this->database->rollBack();
                return false;
            }
            $this->audit->adminEvent($adminId, 'pilot_invitation_revoked', 'pilot_invitation', $invitationId, $correlationId, $ip, $userAgent, ['reason' => $reason]);
            $this->database->commit();
            return true;
        } catch (\Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
    }

    /** Must be called inside the signup transaction. */
    public function consume(string $token, string $email, int $userId): bool
    {
        if (!$this->validToken($token) || !$this->database->inTransaction()) {
            return false;
        }
        $statement = $this->database->prepare(<<<'SQL'
SELECT id, email_normalized
FROM pilot_invitations
WHERE token_hash = :token_hash
  AND consumed_at IS NULL
  AND revoked_at IS NULL
  AND expires_at > CURRENT_TIMESTAMP(6)
LIMIT 1
FOR UPDATE
SQL);
        $statement->execute(['token_hash' => hash('sha256', $token)]);
        $row = $statement->fetch();
        if (!is_array($row) || !hash_equals((string) $row['email_normalized'], $email)) {
            return false;
        }
        $update = $this->database->prepare('UPDATE pilot_invitations SET consumed_at = CURRENT_TIMESTAMP(6), consumed_user_id = :user_id WHERE id = :id AND consumed_at IS NULL');
        $update->execute(['user_id' => $userId, 'id' => $row['id']]);
        return $update->rowCount() === 1;
    }

    private function validToken(string $token): bool
    {
        return strlen($token) === 64 && ctype_xdigit($token);
    }
}
