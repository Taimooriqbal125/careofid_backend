<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Messaging;

use PDO;

final class OutboxRepository
{
    public function __construct(private PDO $database)
    {
    }

    /** @param array<string, mixed> $payload */
    public function enqueue(string $type, string $recipient, array $payload): void
    {
        $statement = $this->database->prepare(<<<'SQL'
INSERT INTO outbox_messages (message_type, recipient_reference, message_id, payload)
VALUES (:message_type, :recipient, :message_id, :payload)
SQL);
        $statement->execute([
            'message_type' => $type,
            'recipient' => $recipient,
            'message_id' => sprintf('<%s@careofid.local>', bin2hex(random_bytes(16))),
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ]);
    }
}

