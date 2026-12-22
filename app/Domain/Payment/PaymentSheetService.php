<?php

declare(strict_types=1);

namespace CareOfID\Domain\Payment;

use PDO;
use Stripe\Stripe;
use Stripe\StripeClient;
use Throwable;

final class PaymentSheetService
{
    private StripeClient $stripe;

    public function __construct(
        private PDO $database,
        string $secretKey,
        private string $publishableKey,
        private string $annualPriceId
    ) {
        $caBundle = ini_get('curl.cainfo') ?: ini_get('openssl.cafile');
        if (is_string($caBundle) && $caBundle !== '' && is_file($caBundle)) {
            Stripe::setCABundlePath($caBundle);
        }
        $this->stripe = new StripeClient($secretKey);
    }

    /** @return array{successful: bool, message: string, paymentSheet?: array<string, mixed>} */
    public function create(int $userId, array $billingAddress): array
    {
        $this->database->beginTransaction();
        try {
            $account = $this->database->prepare("SELECT u.email_normalized,c.id AS coid_id FROM users u JOIN coids c ON c.user_id=u.id AND c.status='active' AND c.deleted_at IS NULL WHERE u.id=:user AND u.lifecycle_state='active' AND u.email_verified_at IS NOT NULL AND u.deleted_at IS NULL LIMIT 1 FOR UPDATE");
            $account->execute(['user' => $userId]);
            $identity = $account->fetch();
            if (!is_array($identity)) {
                $this->database->rollBack();
                return ['successful' => false, 'message' => 'Create an active COID before upgrading.'];
            }

            $paid = $this->database->prepare("SELECT id FROM entitlements WHERE user_id=:user AND plan='paid' AND status IN ('pending','active','past_due','disputed') LIMIT 1 FOR UPDATE");
            $paid->execute(['user' => $userId]);
            if ($paid->fetchColumn() !== false) {
                $allocationQuery = $this->database->prepare("SELECT stripe_customer_id,stripe_subscription_id,status FROM payment_promotion_allocations WHERE user_id=:user FOR UPDATE");
                $allocationQuery->execute(['user' => $userId]);
                $existingAllocation = $allocationQuery->fetch();
                if (!is_array($existingAllocation) || $existingAllocation['status'] !== 'payment_sheet_created' || !is_string($existingAllocation['stripe_subscription_id']) || !is_string($existingAllocation['stripe_customer_id'])) {
                    $this->database->rollBack();
                    return ['successful' => false, 'message' => 'This COID already has a paid service or unresolved payment.'];
                }
                $this->database->commit();
                $this->stripe->customers->update((string) $existingAllocation['stripe_customer_id'], ['address' => $billingAddress]);
                return $this->paymentSheetFor(
                    (int) $identity['coid_id'],
                    $userId,
                    (string) $identity['email_normalized'],
                    (string) $existingAllocation['stripe_customer_id'],
                    (string) $existingAllocation['stripe_subscription_id']
                );
            }

            $allocationQuery = $this->database->prepare('SELECT id,status,stripe_customer_id,stripe_subscription_id,reservation_expires_at,stripe_checkout_session_id FROM payment_promotion_allocations WHERE user_id=:user FOR UPDATE');
            $allocationQuery->execute(['user' => $userId]);
            $allocation = $allocationQuery->fetch();
            if (is_array($allocation) && $allocation['status'] === 'checkout_created' && is_string($allocation['stripe_checkout_session_id'])) {
                $this->database->rollBack();
                return ['successful' => false, 'message' => 'A web Checkout is already in progress. Finish or expire it before starting mobile payment.'];
            }

            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $reservationExpiry = $now->modify('+30 minutes')->format('Y-m-d H:i:s.u');
            if (is_array($allocation) && $allocation['status'] === 'payment_sheet_created' && is_string($allocation['stripe_subscription_id']) && is_string($allocation['stripe_customer_id'])) {
                $allocationId = (int) $allocation['id'];
                $customerId = (string) $allocation['stripe_customer_id'];
                $subscriptionId = (string) $allocation['stripe_subscription_id'];
                $this->database->commit();
                $this->stripe->customers->update($customerId, ['address' => $billingAddress]);
                return $this->paymentSheetFor((int) $identity['coid_id'], $userId, (string) $identity['email_normalized'], $customerId, $subscriptionId);
            }

            if (is_array($allocation)) {
                $allocationId = (int) $allocation['id'];
                $customerId = is_string($allocation['stripe_customer_id']) ? (string) $allocation['stripe_customer_id'] : null;
                $this->database->prepare("UPDATE payment_promotion_allocations SET coid_id=:coid,offer='standard',counts_toward_founding=FALSE,status='reserved',stripe_checkout_session_id=NULL,stripe_subscription_id=NULL,reserved_at=:now,reservation_expires_at=:expires WHERE id=:id")
                    ->execute(['coid' => $identity['coid_id'], 'now' => $now->format('Y-m-d H:i:s.u'), 'expires' => $reservationExpiry, 'id' => $allocationId]);
            } else {
                $customerId = null;
                $insert = $this->database->prepare("INSERT INTO payment_promotion_allocations(user_id,coid_id,offer,counts_toward_founding,status,reservation_expires_at) VALUES(:user,:coid,'standard',FALSE,'reserved',:expires)");
                $insert->execute(['user' => $userId, 'coid' => $identity['coid_id'], 'expires' => $reservationExpiry]);
                $allocationId = (int) $this->database->lastInsertId();
            }
            $this->database->commit();

            if ($customerId === null) {
                $customer = $this->stripe->customers->create([
                    'email' => (string) $identity['email_normalized'],
                    'address' => $billingAddress,
                    'metadata' => ['careofid_user_id' => (string) $userId, 'careofid_coid_id' => (string) $identity['coid_id']],
                ], ['idempotency_key' => 'careofid-mobile-customer-' . $userId]);
                $customerId = (string) $customer->id;
                $this->database->prepare('UPDATE payment_promotion_allocations SET stripe_customer_id=:customer WHERE id=:id AND status=\'reserved\'')
                    ->execute(['customer' => $customerId, 'id' => $allocationId]);
            } else {
                $this->stripe->customers->update($customerId, ['address' => $billingAddress]);
            }

            $metadata = [
                'careofid_user_id' => (string) $userId,
                'careofid_coid_id' => (string) $identity['coid_id'],
                'careofid_allocation_id' => (string) $allocationId,
                'careofid_offer' => 'standard',
                'careofid_purchase_source' => 'mobile',
            ];
            $subscription = $this->stripe->subscriptions->create([
                'customer' => $customerId,
                'items' => [['price' => $this->annualPriceId, 'quantity' => 1]],
                'payment_behavior' => 'default_incomplete',
                'payment_settings' => ['save_default_payment_method' => 'on_subscription'],
                'automatic_tax' => ['enabled' => true],
                'expand' => ['latest_invoice.payment_intent', 'latest_invoice.confirmation_secret'],
                'metadata' => $metadata,
            ], ['idempotency_key' => 'careofid-mobile-subscription-' . $allocationId]);
            $subscriptionId = (string) $subscription->id;
            $this->database->beginTransaction();
            $this->database->prepare("UPDATE payment_promotion_allocations SET stripe_customer_id=:customer,stripe_subscription_id=:subscription,status='payment_sheet_created' WHERE id=:id AND status='reserved'")
                ->execute(['customer' => $customerId, 'subscription' => $subscriptionId, 'id' => $allocationId]);
            $this->database->prepare(<<<'SQL'
INSERT INTO entitlements(user_id,plan,status,stripe_customer_id,stripe_subscription_id,effective_at)
VALUES(:user,'paid','pending',:customer,:subscription,CURRENT_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE plan='paid',status='pending',stripe_customer_id=VALUES(stripe_customer_id),stripe_subscription_id=VALUES(stripe_subscription_id),effective_at=CURRENT_TIMESTAMP(6),expires_at=NULL,grace_ends_at=NULL,cancel_at_period_end=FALSE
SQL)->execute(['user' => $userId, 'customer' => $customerId, 'subscription' => $subscriptionId]);
            $this->database->commit();

            return $this->paymentSheetFor((int) $identity['coid_id'], $userId, (string) $identity['email_normalized'], $customerId, $subscriptionId, $subscription);
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            error_log(sprintf('Mobile payment setup failed for user %d: %s: %s', $userId, $exception::class, $exception->getMessage()));
            return ['successful' => false, 'message' => 'Mobile payment setup is temporarily unavailable. Please try again later.'];
        }
    }

    private function paymentSheetFor(int $coidId, int $userId, string $email, string $customerId, string $subscriptionId, ?object $subscription = null): array
    {
        $subscription ??= $this->stripe->subscriptions->retrieve($subscriptionId, ['expand' => ['latest_invoice.payment_intent', 'latest_invoice.confirmation_secret']]);
        $invoice = $subscription->latest_invoice ?? null;
        if (is_string($invoice)) {
            $invoice = $this->stripe->invoices->retrieve($invoice, ['expand' => ['payment_intent', 'confirmation_secret']]);
        }

        $paymentIntentSecret = null;
        if (is_object($invoice)) {
            $paymentIntent = $invoice->payment_intent ?? null;
            if (is_object($paymentIntent) && is_string($paymentIntent->client_secret ?? null)) {
                $paymentIntentSecret = $paymentIntent->client_secret;
            }
            if ($paymentIntentSecret === null && is_object($invoice->confirmation_secret ?? null) && is_string($invoice->confirmation_secret->client_secret ?? null)) {
                $paymentIntentSecret = $invoice->confirmation_secret->client_secret;
            }
        }
        if ($paymentIntentSecret === null) {
            if (($subscription->status ?? '') === 'active') {
                return ['successful' => true, 'message' => 'Subscription is active.', 'paymentSheet' => [
                    'customerId' => $customerId,
                    'subscriptionId' => $subscriptionId,
                    'publishableKey' => $this->publishableKey,
                    'paymentIntentClientSecret' => null,
                    'ephemeralKeySecret' => null,
                    'alreadyActive' => true,
                ]];
            }
            throw new \RuntimeException('Stripe did not return a payment intent for the incomplete subscription.');
        }

        $ephemeralKey = $this->stripe->ephemeralKeys->create(['customer' => $customerId]);
        return ['successful' => true, 'message' => 'PaymentSheet is ready.', 'paymentSheet' => [
            'customerId' => $customerId,
            'subscriptionId' => $subscriptionId,
            'publishableKey' => $this->publishableKey,
            'paymentIntentClientSecret' => $paymentIntentSecret,
            'ephemeralKeySecret' => (string) $ephemeralKey->secret,
            'alreadyActive' => false,
        ]];
    }
}
