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

    public function create(int $adminId, string $email, int $validDays, string $reason, string $correlationId, ?string $ip, string $userAgent): array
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
            throw new PilotInvitationException('That email already belongs to a CareOfID user.', 'email_exists', 409);
        }

        $token = bin2hex(random_bytes(32));
        $now = $this->clock->now();
        $expires = $now->add(new DateInterval('P'.$validDays.'D'));
        $ownsTransaction = !$this->database->inTransaction();
        if ($ownsTransaction) $this->database->beginTransaction();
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
            $invitation = $this->find($invitationId);
            if ($invitation === null) throw new \RuntimeException('Created invitation could not be loaded.');
            if ($ownsTransaction) $this->database->commit();
            return $invitation;
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->database->inTransaction()) $this->database->rollBack();
            throw $exception;
        }
    }

    public function find(int $id): ?array
    {
        $statement = $this->database->prepare($this->selectDetails().' WHERE i.id=:id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        return is_array($row) ? $row : null;
    }

    public function page(int $page = 1, int $perPage = 20, string $status = 'all', string $query = ''): array
    {
        if ($page < 1 || $page > 1000000 || $perPage < 1 || $perPage > 100) {
            throw new InvalidArgumentException('Use page 1–1000000 and perPage 1–100.');
        }
        if (!in_array($status, ['all', 'available', 'used', 'revoked', 'expired'], true)) {
            throw new InvalidArgumentException('Invalid invitation status filter.');
        }
        $query = trim($query);
        if (mb_strlen($query) > 254) throw new InvalidArgumentException('Search must contain at most 254 characters.');
        $where = [];
        $parameters = [];
        if ($status !== 'all') {
            $where[] = "(CASE WHEN i.consumed_at IS NOT NULL THEN 'used' WHEN i.revoked_at IS NOT NULL THEN 'revoked' WHEN i.expires_at<=CURRENT_TIMESTAMP(6) THEN 'expired' ELSE 'available' END)=:status";
            $parameters['status'] = $status;
        }
        if ($query !== '') {
            $where[] = "i.email_normalized LIKE :query ESCAPE '!'";
            $parameters['query'] = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], strtolower($query)).'%';
        }
        $clause = $where === [] ? '' : ' WHERE '.implode(' AND ', $where);
        $count = $this->database->prepare('SELECT COUNT(*) FROM pilot_invitations i'.$clause);
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $offset = ($page - 1) * $perPage;
        $statement = $this->database->prepare($this->selectDetails().$clause." ORDER BY i.id DESC LIMIT {$perPage} OFFSET {$offset}");
        $statement->execute($parameters);
        return ['invitations' => $statement->fetchAll(), 'pagination' => ['page' => $page, 'perPage' => $perPage, 'total' => $total, 'totalPages' => (int) ceil($total / $perPage)]];
    }

    public function resend(int $adminId, int $id, int $validDays, string $reason, string $correlationId, ?string $ip, string $userAgent): array
    {
        $this->database->beginTransaction();
        try {
            $statement = $this->database->prepare('SELECT email_normalized,consumed_at,revoked_at FROM pilot_invitations WHERE id=:id FOR UPDATE');
            $statement->execute(['id' => $id]);
            $previous = $statement->fetch();
            if (!is_array($previous)) throw new PilotInvitationException('Invitation not found.', 'not_found', 404);
            if ($previous['consumed_at'] !== null || $previous['revoked_at'] !== null) {
                throw new PilotInvitationException('Used or revoked invitations cannot be resent. Create a new invitation instead.', 'invitation_unavailable', 409);
            }
            $invitation = $this->create($adminId, (string) $previous['email_normalized'], $validDays, $reason, $correlationId, $ip, $userAgent);
            $this->audit->adminEvent($adminId, 'pilot_invitation_resent', 'pilot_invitation', (int) $invitation['id'], $correlationId, $ip, $userAgent, ['replaces_invitation_id' => $id]);
            $this->database->commit();
            return $invitation;
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) $this->database->rollBack();
            throw $exception;
        }
    }

    private function selectDetails(): string
    {
        return 'SELECT i.id,i.email_normalized,i.reason,i.expires_at,i.consumed_at,i.consumed_user_id,i.revoked_at,i.created_at,i.created_by_admin_id,a.display_name AS created_by FROM pilot_invitations i JOIN admin_users a ON a.id=i.created_by_admin_id';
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
