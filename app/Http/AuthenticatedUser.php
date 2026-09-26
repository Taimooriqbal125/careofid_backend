<?php

declare(strict_types=1);

namespace CareOfID\Http;

use CareOfID\Domain\Account\UserRepository;

final class AuthenticatedUser
{
    public function __construct(private Session $session, private UserRepository $users)
    {
    }

    public function id(): ?int
    {
        $auth = $this->session->authentication();
        if ($auth === null) {
            return null;
        }
        $state = $this->users->findSessionState($auth['user_id']);
        if ($state === null || $state['lifecycle_state'] !== 'active' || (int) $state['session_version'] !== $auth['session_version']) {
            $this->session->logout();
            return null;
        }
        return $auth['user_id'];
    }
}

