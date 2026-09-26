<?php

declare(strict_types=1);

namespace CareOfID\Domain\Payment;

interface SubscriptionGateway
{
    /** @return array{current_period_end:?int} */
    public function cancelAtPeriodEnd(string $subscriptionId): array;

    /** @return array{current_period_end:?int} */
    public function resumeRenewal(string $subscriptionId): array;
}
