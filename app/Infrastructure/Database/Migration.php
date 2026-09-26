<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Database;

interface Migration
{
    public function description(): string;

    /** @return list<string> */
    public function up(): array;

    /** @return list<string> */
    public function down(): array;
}

