<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Payment;

use CareOfID\Domain\Payment\RefundContext;

final class UnavailableRefundContext implements RefundContext
{
    public function lookup(string $subscriptionId): array
    {
        return ['error' => 'Stripe payment details are not configured.'];
    }

    public function verifyFullRefund(string $subscriptionId, string $refundId): array
    {
        return ['error' => 'Stripe refund verification is not configured.'];
    }
}
