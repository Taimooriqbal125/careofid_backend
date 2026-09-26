<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Payment;

use CareOfID\Domain\Payment\CheckoutGateway;
use RuntimeException;
use Stripe\StripeClient;

final class StripeCheckoutGateway implements CheckoutGateway
{
    private StripeClient $client;

    public function __construct(string $secretKey)
    {
        $this->client = new StripeClient($secretKey);
    }

    public function create(array $parameters, string $idempotencyKey): array
    {
        $session = $this->client->checkout->sessions->create($parameters, ['idempotency_key' => $idempotencyKey]);
        if (!is_string($session->id) || !is_string($session->url) || $session->url === '') {
            throw new RuntimeException('Stripe did not return a Checkout URL.');
        }
        return ['id' => $session->id, 'url' => $session->url];
    }

    public function findOpen(string $sessionId): ?array
    {
        $session = $this->client->checkout->sessions->retrieve($sessionId, []);
        if ($session->status !== 'open' || !is_string($session->url) || $session->url === '') {
            return null;
        }
        return ['id' => $session->id, 'url' => $session->url];
    }

    public function status(string $sessionId): array
    {
        $session = $this->client->checkout->sessions->retrieve($sessionId, []);
        return [
            'status' => is_string($session->status) ? $session->status : 'unknown',
            'payment_status' => is_string($session->payment_status) ? $session->payment_status : 'unknown',
        ];
    }
}
