<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

final class LoginResult
{
    private function __construct(
        public readonly bool $authenticated,
        public readonly ?int $userId = null,
        public readonly ?int $sessionVersion = null,
        public readonly string $message = ''
    ) {
    }

    public static function success(int $userId, int $sessionVersion): self
    {
        return new self(true, $userId, $sessionVersion);
    }

    public static function failed(string $message = 'The email or password is incorrect.'): self
    {
        return new self(false, message: $message);
    }
}

