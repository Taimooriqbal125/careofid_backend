<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use CareOfID\Infrastructure\Messaging\OutboxRepository;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\Clock;
use DateInterval;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

final class SignupService
{
    public const TERMS_VERSION = '2026-08-09';
    public function __construct(
        private PDO $database,
        private UserRepository $users,
        private ChallengeRepository $challenges,
        private OutboxRepository $outbox,
        private RateLimiter $rateLimiter,
        private EmailNormalizer $emails,
        private PasswordPolicy $passwords,
        private Clock $clock,
        private string $applicationUrl,
        private bool $pilotInvitationOnly = false,
        private ?PilotInvitationService $pilotInvitations = null
    ) {
    }

    public function signup(
        string $email,
        string $password,
        string $firstName,
        string $lastName,
        string $clientKey,
        ?string $ip,
        string $userAgent,
        bool $termsAccepted = false,
        string $invitationToken = ''
    ): SignupResult {
        if (!$termsAccepted) {
            return SignupResult::rejected('You must accept the Terms and COID Identifier Policy.');
        }
        try {
            $email = $this->emails->normalize($email);
            $this->passwords->validate($password);
            $firstName = $this->name($firstName, 'first');
            $lastName = $this->optionalName($lastName, 'last name or suffix');
        } catch (InvalidArgumentException $exception) {
            return SignupResult::rejected($exception->getMessage());
        }

        if ($this->pilotInvitationOnly) {
            $invitation = $this->pilotInvitations?->inspect($invitationToken);
            if ($invitation === null || !hash_equals((string) $invitation['email_normalized'], $email)) {
                return SignupResult::rejected('A valid invitation for this email address is required during the private pilot.');
            }
        }

        $now = $this->clock->now();
        if (!$this->rateLimiter->consume('signup_client', $clientKey, 5, new DateInterval('PT1H'), $now)) {
            return SignupResult::rejected('Too many signup attempts. Please try again later.');
        }

        $this->database->beginTransaction();
        try {
            $userId = $this->users->createPending(
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $firstName,
                $lastName,
                self::TERMS_VERSION,
                $now->format('Y-m-d H:i:s.u')
            );
            if ($this->pilotInvitationOnly && !$this->pilotInvitations?->consume($invitationToken, $email, $userId)) {
                $this->database->rollBack();
                return SignupResult::rejected('This invitation is invalid, expired, revoked, or already used. Request a new invitation.');
            }
            $token = (string) random_int(100000, 999999);
            $this->challenges->createVerification(
                $userId,
                hash('sha256', $token),
                $now->add(new DateInterval('PT5M'))->format('Y-m-d H:i:s.u'),
                $ip,
                $userAgent
            );
            $this->outbox->enqueue('email_verification', $email, [
                'first_name' => $firstName,
                'verification_code' => $token,
            ]);
            $this->database->commit();
        } catch (PDOException $exception) {
            $this->database->rollBack();
            if ($exception->getCode() === '23000') {
                return SignupResult::accepted();
            }
            throw $exception;
        } catch (Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }

        return SignupResult::accepted();
    }

    private function name(string $value, string $label): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 100) {
            throw new InvalidArgumentException(sprintf('Enter a valid %s name.', $label));
        }
        return $value;
    }

    private function optionalName(string $value, string $label): ?string
    {
        $value = trim($value);
        if (mb_strlen($value) > 100) {
            throw new InvalidArgumentException(sprintf('Enter a valid %s.', $label));
        }
        return $value === '' ? null : $value;
    }
}
