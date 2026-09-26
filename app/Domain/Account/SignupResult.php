<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

final class SignupResult
{
    private function __construct(public readonly bool $accepted, public readonly ?string $error = null)
    {
    }

    public static function accepted(): self
    {
        return new self(true);
    }

    public static function rejected(string $error): self
    {
        return new self(false, $error);
    }
}

