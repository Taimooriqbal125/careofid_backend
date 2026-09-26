<?php

declare(strict_types=1);

use CareOfID\Infrastructure\Database\Migration;

return new class implements Migration {
    public function description(): string { return 'Add auditable refund review outcome details'; }
    public function up(): array { return [
        "ALTER TABLE payment_refund_requests ADD COLUMN external_refund_id VARCHAR(255) NULL AFTER decision_reason, ADD COLUMN decision_note VARCHAR(1000) NULL AFTER external_refund_id, ADD UNIQUE KEY uq_refund_external_id(external_refund_id)",
    ]; }
    public function down(): array { return [
        'ALTER TABLE payment_refund_requests DROP KEY uq_refund_external_id, DROP COLUMN decision_note, DROP COLUMN external_refund_id',
    ]; }
};
