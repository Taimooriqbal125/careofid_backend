<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use InvalidArgumentException;

final class EmailNormalizer
{
    public function normalize(string $email): string
    {
        $normalized = strtolower(trim($email));

        if (strlen($normalized) > 254 || filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }

        return $normalized;
    }
}

