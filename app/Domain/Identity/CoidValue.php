<?php

declare(strict_types=1);

namespace CareOfID\Domain\Identity;

final class CoidValue
{
    public function __construct(public readonly string $display, public readonly string $canonical)
    {
    }
}

