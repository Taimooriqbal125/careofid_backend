<?php
declare(strict_types=1);

namespace CareOfID\Domain\Account;

final class PilotInvitationException extends \InvalidArgumentException
{
    public function __construct(string $message, public readonly string $errorCode, public readonly int $httpStatus)
    {
        parent::__construct($message);
    }
}
