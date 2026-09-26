<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use InvalidArgumentException;

final class PasswordPolicy
{
    public function validate(string $password): void
    {
        if (strlen($password) < 12) {
            throw new InvalidArgumentException('Use at least 12 characters for your password.');
        }
        if (strlen($password) > 1024) {
            throw new InvalidArgumentException('The password is too long.');
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            throw new InvalidArgumentException('Use at least one letter and one number.');
        }
    }
}

