<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Payment;

use CareOfID\Domain\Payment\CheckoutGateway;
use RuntimeException;

final class UnavailableCheckoutGateway implements CheckoutGateway
{
    public function create(array $parameters, string $idempotencyKey): array
    {
        throw new RuntimeException('Stripe Checkout is not configured.');
    }

    public function findOpen(string $sessionId): ?array
    {
        throw new RuntimeException('Stripe Checkout is not configured.');
    }

    public function status(string $sessionId): array
    {
        throw new RuntimeException('Stripe Checkout is not configured.');
    }
}
