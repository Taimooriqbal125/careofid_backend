<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use PDO;

final class UserRepository
{
    public function __construct(private PDO $database)
    {
    }

    public function createPending(string $email, string $passwordHash, string $firstName, ?string $lastName, string $termsVersion, string $acceptedAt): int
    {
        $statement = $this->database->prepare(<<<'SQL'
INSERT INTO users (email_normalized, password_hash, first_name, last_name, account_type, lifecycle_state, terms_version, terms_accepted_at)
VALUES (:email, :password_hash, :first_name, :last_name, 'normal', 'pending_verification', :terms_version, :accepted_at)
SQL);
        $statement->execute([
            'email' => $email,
            'password_hash' => $passwordHash,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'terms_version' => $termsVersion,
            'accepted_at' => $acceptedAt,
        ]);

        return (int) $this->database->lastInsertId();
    }

    public function activate(int $userId, string $verifiedAt): void
    {
        $statement = $this->database->prepare(<<<'SQL'
UPDATE users
SET lifecycle_state = 'active', email_verified_at = :verified_at
WHERE id = :id AND lifecycle_state = 'pending_verification' AND email_verified_at IS NULL
SQL);
        $statement->execute(['verified_at' => $verifiedAt, 'id' => $userId]);
    }

    /** @return array{id: int, email_normalized: string, password_hash: string, lifecycle_state: string, email_verified_at: ?string, session_version: int}|null */
    public function findByEmail(string $email): ?array
    {
        $statement = $this->database->prepare(<<<'SQL'
SELECT id, email_normalized, password_hash, lifecycle_state, email_verified_at, session_version
FROM users
WHERE email_normalized = :email AND account_type = 'normal' AND deleted_at IS NULL
LIMIT 1
SQL);
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();
        return is_array($user) ? $user : null;
    }

    /** @return array{id: int, session_version: int, lifecycle_state: string}|null */
    public function findSessionState(int $userId): ?array
    {
        $statement = $this->database->prepare(
            "SELECT id, session_version, lifecycle_state FROM users WHERE id = :id AND account_type = 'normal' AND deleted_at IS NULL LIMIT 1"
        );
        $statement->execute(['id' => $userId]);
        $user = $statement->fetch();
        return is_array($user) ? $user : null;
    }

    public function updatePassword(int $userId, string $passwordHash, string $changedAt): void
    {
        $statement = $this->database->prepare(<<<'SQL'
UPDATE users
SET password_hash = :password_hash,
    password_changed_at = :changed_at,
    session_version = session_version + 1
WHERE id = :id AND lifecycle_state = 'active' AND deleted_at IS NULL
SQL);
        $statement->execute(['password_hash' => $passwordHash, 'changed_at' => $changedAt, 'id' => $userId]);
    }

    public function rehashPassword(int $userId, string $passwordHash): void
    {
        $statement = $this->database->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
        $statement->execute(['password_hash' => $passwordHash, 'id' => $userId]);
    }
}
