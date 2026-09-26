<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

final class VerificationResult
{
    private function __construct(public readonly bool $verified, public readonly string $message)
    {
    }

    public static function verified(): self
    {
        return new self(true, 'Your email is verified. You can now create your COID.');
    }

    public static function invalid(): self
    {
        return new self(false, 'This verification link is invalid or has expired. Request a new link.');
    }
}

