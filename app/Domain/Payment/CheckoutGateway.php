<?php

declare(strict_types=1);

namespace CareOfID\Domain\Payment;

interface CheckoutGateway
{
    /** @param array<string, mixed> $parameters @return array{id: string, url: string} */
    public function create(array $parameters, string $idempotencyKey): array;

    /** @return array{id: string, url: string}|null */
    public function findOpen(string $sessionId): ?array;

    /** @return array{status:string,payment_status:string} */
    public function status(string $sessionId): array;
}
