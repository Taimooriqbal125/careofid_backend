<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Analytics;

use DateTimeImmutable;
use PDO;

final class ProfileViewRecorder
{
    public function __construct(private PDO $database, private string $salt)
    {
    }

    public function record(int $coidId, ?string $clientIp, string $userAgent, DateTimeImmutable $occurredAt): void
    {
        $visitorKey = hash_hmac(
            'sha256',
            $occurredAt->format('Y-m-d') . '|' . ($clientIp ?? 'unknown') . '|' . mb_substr($userAgent, 0, 200),
            $this->salt,
            true
        );
        $statement = $this->database->prepare(<<<'SQL'
INSERT INTO analytics_events (event_type, source, coid_id, visitor_key, occurred_at)
VALUES ('profile_view', 'direct', :coid_id, :visitor_key, :occurred_at)
SQL);
        $statement->bindValue('coid_id', $coidId, PDO::PARAM_INT);
        $statement->bindValue('visitor_key', $visitorKey, PDO::PARAM_LOB);
        $statement->bindValue('occurred_at', $occurredAt->format('Y-m-d H:i:s.u'));
        $statement->execute();
    }
}

