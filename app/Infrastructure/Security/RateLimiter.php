<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Security;

use DateInterval;
use DateTimeImmutable;
use PDO;

final class RateLimiter
{
    public function __construct(private PDO $database)
    {
    }

    public function consume(string $action, string $subject, int $limit, DateInterval $window, DateTimeImmutable $now): bool
    {
        $subjectHash = hash('sha256', $subject, true);
        $threshold = $now->sub($window)->format('Y-m-d H:i:s.u');

        $statement = $this->database->prepare(
            'SELECT COUNT(*) FROM rate_limit_events WHERE action_key = :action AND subject_hash = :subject AND occurred_at >= :threshold'
        );
        $statement->bindValue('action', $action);
        $statement->bindValue('subject', $subjectHash, PDO::PARAM_LOB);
        $statement->bindValue('threshold', $threshold);
        $statement->execute();

        if ((int) $statement->fetchColumn() >= $limit) {
            return false;
        }

        $insert = $this->database->prepare(
            'INSERT INTO rate_limit_events (action_key, subject_hash, occurred_at) VALUES (:action, :subject, :occurred_at)'
        );
        $insert->bindValue('action', $action);
        $insert->bindValue('subject', $subjectHash, PDO::PARAM_LOB);
        $insert->bindValue('occurred_at', $now->format('Y-m-d H:i:s.u'));
        $insert->execute();

        return true;
    }
}

