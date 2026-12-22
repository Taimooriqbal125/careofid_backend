<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Add native mobile subscription PaymentSheet allocations';
    }

    public function up(): array
    {
        return [
            "ALTER TABLE payment_promotion_allocations MODIFY status ENUM('reserved','checkout_created','payment_sheet_created','activated','released') NOT NULL DEFAULT 'reserved', ADD COLUMN stripe_customer_id VARCHAR(255) NULL AFTER stripe_checkout_session_id, ADD COLUMN stripe_subscription_id VARCHAR(255) NULL AFTER stripe_customer_id, ADD UNIQUE KEY uq_payment_promotion_subscription (stripe_subscription_id)",
        ];
    }

    public function down(): array
    {
        return [
            "UPDATE payment_promotion_allocations SET status = 'released' WHERE status = 'payment_sheet_created'",
            'ALTER TABLE payment_promotion_allocations DROP INDEX uq_payment_promotion_subscription, DROP COLUMN stripe_subscription_id, DROP COLUMN stripe_customer_id',
            "ALTER TABLE payment_promotion_allocations MODIFY status ENUM('reserved','checkout_created','activated','released') NOT NULL DEFAULT 'reserved'",
        ];
    }
};
