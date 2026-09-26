<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use CareOfID\Infrastructure\Security\LoginAttemptRepository;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\Clock;
use DateInterval;
use InvalidArgumentException;

final class LoginService
{
    public function __construct(
        private UserRepository $users,
        private EmailNormalizer $emails,
        private RateLimiter $rateLimiter,
        private LoginAttemptRepository $attempts,
        private Clock $clock
    ) {
    }

    public function login(string $email, string $password, string $clientKey): LoginResult
    {
        try {
            $email = $this->emails->normalize($email);
        } catch (InvalidArgumentException) {
            $email = strtolower(trim($email));
        }
        $now = $this->clock->now();
        $timestamp = $now->format('Y-m-d H:i:s.u');

        $clientAllowed = $this->rateLimiter->consume('login_client', $clientKey, 20, new DateInterval('PT15M'), $now);
        $accountAllowed = $this->rateLimiter->consume('login_account', $email, 10, new DateInterval('PT15M'), $now);
        if (!$clientAllowed || !$accountAllowed) {
            $this->attempts->record($email, $clientKey, 'blocked', $timestamp);
            return LoginResult::failed('Too many login attempts. Please try again later.');
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            password_verify($password, '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
            $this->attempts->record($email, $clientKey, 'invalid', $timestamp);
            return LoginResult::failed();
        }

        if ($user['lifecycle_state'] !== 'active' || $user['email_verified_at'] === null) {
            $this->attempts->record($email, $clientKey, 'inactive', $timestamp);
            return LoginResult::failed('Verify your email before signing in.');
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->rehashPassword((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }
        $this->attempts->record($email, $clientKey, 'success', $timestamp);
        return LoginResult::success((int) $user['id'], (int) $user['session_version']);
    }
}

