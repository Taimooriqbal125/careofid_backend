<?php

declare(strict_types=1);

namespace CareOfID\Support;

use DateTimeImmutable;

interface Clock
{
    public function now(): DateTimeImmutable;
}

