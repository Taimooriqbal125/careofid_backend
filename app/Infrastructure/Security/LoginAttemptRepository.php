<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Security;

use PDO;

final class LoginAttemptRepository
{
    public function __construct(private PDO $database)
    {
    }

    public function record(string $email, string $clientKey, string $outcome, string $occurredAt): void
    {
        $statement = $this->database->prepare(<<<'SQL'
INSERT INTO login_attempts (surface, identifier_hash, client_key, outcome, occurred_at)
VALUES ('user', :identifier_hash, :client_key, :outcome, :occurred_at)
SQL);
        $statement->bindValue('identifier_hash', hash('sha256', $email, true), PDO::PARAM_LOB);
        $statement->bindValue('client_key', hash('sha256', $clientKey, true), PDO::PARAM_LOB);
        $statement->bindValue('outcome', $outcome);
        $statement->bindValue('occurred_at', $occurredAt);
        $statement->execute();
    }
}

