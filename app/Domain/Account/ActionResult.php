<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

final class ActionResult
{
    private function __construct(public readonly bool $successful, public readonly string $message)
    {
    }

    public static function success(string $message): self
    {
        return new self(true, $message);
    }

    public static function failure(string $message): self
    {
        return new self(false, $message);
    }
}

