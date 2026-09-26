<?php

declare(strict_types=1);

namespace CareOfID\Domain\Payment;

use PDO;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

final class StripeWebhookService
{
    public function __construct(private PDO $database, private string $signingSecret)
    {
    }

    /** @return array{accepted: bool, duplicate: bool, message: string} */
    public function receive(string $payload, string $signature): array
    {
        if ($this->signingSecret === '') {
            return ['accepted' => false, 'duplicate' => false, 'message' => 'Webhook signing secret is not configured.'];
        }
        try {
            $event = Webhook::constructEvent($payload, $signature, $this->signingSecret);
        } catch (UnexpectedValueException|SignatureVerificationException) {
            return ['accepted' => false, 'duplicate' => false, 'message' => 'Invalid Stripe webhook signature or payload.'];
        }

        $eventId = (string) $event->id;
        $eventType = (string) $event->type;
        $object = $event->data->object ?? null;
        $objectId = is_object($object) && isset($object->id) ? (string) $object->id : null;
        $externalCreated = isset($event->created) ? gmdate('Y-m-d H:i:s', (int) $event->created) : null;
        $statement = $this->database->prepare(<<<'SQL'
INSERT IGNORE INTO payment_events
    (external_event_id, event_type, object_id, status, payload_sha256, external_created_at)
VALUES
    (:event_id, :event_type, :object_id, 'received', :payload_sha256, :external_created_at)
SQL);
        $statement->execute([
            'event_id' => $eventId,
            'event_type' => $eventType,
            'object_id' => $objectId,
            'payload_sha256' => hash('sha256', $payload),
            'external_created_at' => $externalCreated,
        ]);

        return ['accepted' => true, 'duplicate' => $statement->rowCount() === 0, 'message' => 'Webhook accepted.'];
    }
}
