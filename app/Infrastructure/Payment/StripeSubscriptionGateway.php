<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Payment;

use CareOfID\Domain\Payment\SubscriptionGateway;
use Stripe\StripeClient;

final class StripeSubscriptionGateway implements SubscriptionGateway
{
    private StripeClient $client;

    public function __construct(string $secretKey) { $this->client = new StripeClient($secretKey); }

    public function cancelAtPeriodEnd(string $subscriptionId): array
    {
        $subscription = $this->client->subscriptions->update($subscriptionId, ['cancel_at_period_end' => true]);
        return $this->periodEnd($subscription);
    }

    public function resumeRenewal(string $subscriptionId): array
    {
        $subscription = $this->client->subscriptions->update($subscriptionId, ['cancel_at_period_end' => false]);
        return $this->periodEnd($subscription);
    }

    /** @return array{current_period_end:?int} */
    private function periodEnd(object $subscription): array
    {
        $periodEnd = is_numeric($subscription->current_period_end ?? null) ? (int) $subscription->current_period_end : null;
        if ($periodEnd === null && isset($subscription->items->data[0]) && is_numeric($subscription->items->data[0]->current_period_end ?? null)) {
            $periodEnd = (int) $subscription->items->data[0]->current_period_end;
        }
        return ['current_period_end' => $periodEnd];
    }
}
