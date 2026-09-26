<?php

declare(strict_types=1);

namespace CareOfID\Domain\Identity;

final class CoidCreationResult
{
    private function __construct(
        public readonly bool $created,
        public readonly ?string $coid = null,
        public readonly string $message = ''
    ) {
    }

    public static function created(string $coid): self
    {
        return new self(true, $coid, 'Your COID has been created.');
    }

    public static function failed(string $message): self
    {
        return new self(false, message: $message);
    }
}

