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

final class VerificationResendService
{
    public function __construct(
        private PDO $database,
        private UserRepository $users,
        private ChallengeRepository $challenges,
        private OutboxRepository $outbox,
        private RateLimiter $rateLimiter,
        private EmailNormalizer $emails,
        private Clock $clock,
        private string $applicationUrl
    ) {
    }

    public function request(string $email, string $clientKey, ?string $ip, string $userAgent): ActionResult
    {
        $generic = 'If the account is eligible, a new verification email has been sent.';
        try {
            $email = $this->emails->normalize($email);
        } catch (InvalidArgumentException) {
            return ActionResult::success($generic);
        }
        $now = $this->clock->now();
        if (!$this->rateLimiter->consume('verification_resend', $email . '|' . $clientKey, 3, new DateInterval('PT1H'), $now)) {
            return ActionResult::success($generic);
        }
        $user = $this->users->findByEmail($email);
        if ($user === null || $user['lifecycle_state'] !== 'pending_verification' || $user['email_verified_at'] !== null) {
            return ActionResult::success($generic);
        }
        $last=$this->challenges->latestSentAt((int)$user['id'],'email_verification');
        if($last!==null && strtotime($last)>$now->getTimestamp()-60)return ActionResult::success($generic);

        $this->database->beginTransaction();
        try {
            $timestamp = $now->format('Y-m-d H:i:s.u');
            $this->challenges->invalidateOpen((int) $user['id'], 'email_verification', $timestamp);
            $token = (string) random_int(100000, 999999);
            $this->challenges->createVerification(
                (int) $user['id'],
                hash('sha256', $token),
                $now->add(new DateInterval('PT5M'))->format('Y-m-d H:i:s.u'),
                $ip,
                $userAgent
            );
            $this->outbox->enqueue('email_verification', $email, [
                'first_name' => 'there',
                'verification_code' => $token,
            ]);
            $this->database->commit();
        } catch (Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
        return ActionResult::success($generic);
    }
}
