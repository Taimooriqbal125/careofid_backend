<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Payment;

use CareOfID\Domain\Payment\SubscriptionGateway;
use RuntimeException;

final class UnavailableSubscriptionGateway implements SubscriptionGateway
{
    public function cancelAtPeriodEnd(string $subscriptionId): array
    {
        throw new RuntimeException('Stripe subscriptions are not configured.');
    }

    public function resumeRenewal(string $subscriptionId): array
    {
        throw new RuntimeException('Stripe subscriptions are not configured.');
    }
}
