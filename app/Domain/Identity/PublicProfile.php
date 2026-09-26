<?php

declare(strict_types=1);

namespace CareOfID\Domain\Identity;

final class PublicProfile
{
    public function __construct(
        public readonly int $coidId,
        public readonly string $coid,
        public readonly string $displayName,
        public readonly ?string $profileImagePath,
        public readonly ?string $phone,
        public readonly bool $isClaimable = false
    ) {
    }
}
