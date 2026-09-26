<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use CareOfID\Infrastructure\Messaging\OutboxRepository;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\Clock;
use DateInterval;
use InvalidArgumentException;
use PDO;
use Throwable;

final class PasswordResetService
{
    public function __construct(
        private PDO $database,
        private UserRepository $users,
        private ChallengeRepository $challenges,
        private OutboxRepository $outbox,
        private RateLimiter $rateLimiter,
        private EmailNormalizer $emails,
        private PasswordPolicy $passwords,
        private Clock $clock,
        private string $applicationUrl
    ) {
    }

    public function request(string $email, string $clientKey, ?string $ip, string $userAgent): ActionResult
    {
        $generic = 'If an active account exists, a password-reset email has been sent.';
        try {
            $email = $this->emails->normalize($email);
        } catch (InvalidArgumentException) {
            return ActionResult::success($generic);
        }
        $now = $this->clock->now();
        if (!$this->rateLimiter->consume('password_reset', $email . '|' . $clientKey, 3, new DateInterval('PT1H'), $now)) {
            return ActionResult::success($generic);
        }
        $user = $this->users->findByEmail($email);
        if ($user === null || $user['lifecycle_state'] !== 'active' || $user['email_verified_at'] === null) {
            return ActionResult::success($generic);
        }

        $this->database->beginTransaction();
        try {
            $timestamp = $now->format('Y-m-d H:i:s.u');
            $this->challenges->invalidateOpen((int) $user['id'], 'password_reset', $timestamp);
            $token = bin2hex(random_bytes(32));
            $this->challenges->createPasswordReset(
                (int) $user['id'],
                hash('sha256', $token),
                $now->add(new DateInterval('PT1H'))->format('Y-m-d H:i:s.u'),
                $ip,
                $userAgent
            );
            $this->outbox->enqueue('password_reset', $email, [
                'reset_url' => rtrim($this->applicationUrl, '/') . '/reset-password?token=' . rawurlencode($token),
            ]);
            $this->database->commit();
        } catch (Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
        return ActionResult::success($generic);
    }

    public function reset(string $token, string $password, string $confirmation): ActionResult
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return ActionResult::failure('This password-reset link is invalid or has expired.');
        }
        if ($password !== $confirmation) {
            return ActionResult::failure('The new password and confirmation do not match.');
        }
        try {
            $this->passwords->validate($password);
        } catch (InvalidArgumentException $exception) {
            return ActionResult::failure($exception->getMessage());
        }
        $now = $this->clock->now();
        $this->database->beginTransaction();
        try {
            $challenge = $this->challenges->findResetForUpdate(hash('sha256', $token));
            if ($challenge === null || $challenge['consumed_at'] !== null || $challenge['expires_at'] < $now->format('Y-m-d H:i:s.u')) {
                $this->database->rollBack();
                return ActionResult::failure('This password-reset link is invalid or has expired.');
            }
            $timestamp = $now->format('Y-m-d H:i:s.u');
            $this->users->updatePassword((int) $challenge['user_id'], password_hash($password, PASSWORD_DEFAULT), $timestamp);
            $this->challenges->consume((int) $challenge['id'], $timestamp);
            $this->database->commit();
            return ActionResult::success('Your password has been changed. Sign in with your new password.');
        } catch (Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
    }
}
