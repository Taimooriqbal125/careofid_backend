<?php

declare(strict_types=1);

namespace CareOfID\Domain\Identity;

use InvalidArgumentException;

final class CoidValidator
{
    public function __construct(private ReservedCoids $reserved)
    {
    }

    public function validate(string $value): CoidValue
    {
        $value = trim($value);
        $length = strlen($value);
        if ($length < 3 || $length > 32) {
            throw new InvalidArgumentException('Your COID must contain between 3 and 32 characters.');
        }
        if (!preg_match('/^[A-Za-z][A-Za-z0-9._-]{2,31}$/D', $value)) {
            throw new InvalidArgumentException('Start with a letter and use only letters, numbers, dots, underscores, or hyphens.');
        }
        $canonical = strtolower($value);
        if ($this->reserved->contains($canonical)) {
            throw new InvalidArgumentException('That COID is reserved. Choose another one.');
        }
        return new CoidValue($value, $canonical);
    }
}

