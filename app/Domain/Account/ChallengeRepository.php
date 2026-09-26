<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use PDO;

final class ChallengeRepository
{
    public function __construct(private PDO $database)
    {
    }

    public function createVerification(int $userId, string $tokenHash, string $expiresAt, ?string $ip, string $userAgent): void
    {
        $statement = $this->database->prepare(<<<'SQL'
INSERT INTO authentication_challenges
    (user_id, purpose, token_hash, expires_at, requested_ip, requested_user_agent)
VALUES
    (:user_id, 'email_verification', :token_hash, :expires_at, INET6_ATON(:ip), :user_agent)
SQL);
        $statement->execute([
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
            'ip' => $ip,
            'user_agent' => mb_substr($userAgent, 0, 500),
        ]);
    }

    /** @return array{id: int, user_id: int, expires_at: string, consumed_at: ?string, attempt_count: int}|null */
    public function findVerificationForUpdate(int $userId): ?array
    {
        $statement = $this->database->prepare(<<<'SQL'
SELECT id, user_id, expires_at, consumed_at, attempt_count
FROM authentication_challenges
WHERE user_id = :user_id AND purpose = 'email_verification'
ORDER BY id DESC LIMIT 1
FOR UPDATE
SQL);
        $statement->execute(['user_id' => $userId]);
        $result = $statement->fetch();

        return is_array($result) ? $result : null;
    }

    public function recordFailedAttempt(int $challengeId): void
    {
        $this->database->prepare('UPDATE authentication_challenges SET attempt_count=attempt_count+1 WHERE id=:id AND consumed_at IS NULL')->execute(['id'=>$challengeId]);
    }

    public function latestSentAt(int $userId, string $purpose): ?string
    {
        $statement=$this->database->prepare('SELECT last_sent_at FROM authentication_challenges WHERE user_id=:user AND purpose=:purpose ORDER BY id DESC LIMIT 1');
        $statement->execute(['user'=>$userId,'purpose'=>$purpose]);
        $value=$statement->fetchColumn();
        return is_string($value)?$value:null;
    }

    public function consume(int $challengeId, string $consumedAt): void
    {
        $statement = $this->database->prepare(
            'UPDATE authentication_challenges SET consumed_at = :consumed_at WHERE id = :id AND consumed_at IS NULL'
        );
        $statement->execute(['consumed_at' => $consumedAt, 'id' => $challengeId]);
    }

    public function invalidateOpen(int $userId, string $purpose, string $consumedAt): void
    {
        $statement = $this->database->prepare(<<<'SQL'
UPDATE authentication_challenges
SET consumed_at = :consumed_at
WHERE user_id = :user_id AND purpose = :purpose AND consumed_at IS NULL
SQL);
        $statement->execute(['consumed_at' => $consumedAt, 'user_id' => $userId, 'purpose' => $purpose]);
    }

    public function createPasswordReset(int $userId, string $tokenHash, string $expiresAt, ?string $ip, string $userAgent): void
    {
        $statement = $this->database->prepare(<<<'SQL'
INSERT INTO authentication_challenges
    (user_id, purpose, token_hash, expires_at, requested_ip, requested_user_agent)
VALUES
    (:user_id, 'password_reset', :token_hash, :expires_at, INET6_ATON(:ip), :user_agent)
SQL);
        $statement->execute([
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
            'ip' => $ip,
            'user_agent' => mb_substr($userAgent, 0, 500),
        ]);
    }

    /** @return array{id: int, user_id: int, expires_at: string, consumed_at: ?string}|null */
    public function findResetForUpdate(string $tokenHash): ?array
    {
        $statement = $this->database->prepare(<<<'SQL'
SELECT id, user_id, expires_at, consumed_at
FROM authentication_challenges
WHERE token_hash = :token_hash AND purpose = 'password_reset'
LIMIT 1
FOR UPDATE
SQL);
        $statement->execute(['token_hash' => $tokenHash]);
        $result = $statement->fetch();
        return is_array($result) ? $result : null;
    }
}
