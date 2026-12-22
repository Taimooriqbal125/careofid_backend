<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use CareOfID\Infrastructure\Messaging\OutboxRepository;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\Clock;
use DateInterval;
use PDO;
use Throwable;

final class ApiPasswordResetCodeService
{
    public function __construct(
        private PDO $database,
        private UserRepository $users,
        private OutboxRepository $outbox,
        private RateLimiter $rateLimiter,
        private EmailNormalizer $emails,
        private Clock $clock
    ) {
    }

    public function request(string $email, string $clientKey, ?string $ip, string $userAgent): ActionResult
    {
        $generic = 'If an active account exists, a password reset code has been sent.';
        try {
            $email = $this->emails->normalize($email);
        } catch (\InvalidArgumentException) {
            return ActionResult::success($generic);
        }

        $now = $this->clock->now();
        if (!$this->rateLimiter->consume('api_password_reset', $email . '|' . $clientKey, 3, new DateInterval('PT1H'), $now)) {
            return ActionResult::success($generic);
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || $user['lifecycle_state'] !== 'active' || $user['email_verified_at'] === null) {
            return ActionResult::success($generic);
        }

        $this->database->beginTransaction();
        try {
            $timestamp = $now->format('Y-m-d H:i:s.u');
            $this->database->prepare("UPDATE authentication_challenges SET consumed_at = :now WHERE user_id = :user AND purpose = 'password_reset_code' AND consumed_at IS NULL")
                ->execute(['now' => $timestamp, 'user' => $user['id']]);
            $code = (string) random_int(100000, 999999);
            $this->database->prepare(<<<'SQL'
INSERT INTO authentication_challenges
    (user_id, purpose, token_hash, expires_at, requested_ip, requested_user_agent)
VALUES
    (:user, 'password_reset_code', :hash, :expires, INET6_ATON(:ip), :agent)
SQL)->execute([
                'user' => $user['id'],
                'hash' => hash('sha256', $code),
                'expires' => $now->add(new DateInterval('PT10M'))->format('Y-m-d H:i:s.u'),
                'ip' => $ip,
                'agent' => mb_substr($userAgent, 0, 500),
            ]);
            $this->outbox->enqueue('password_reset_code', $email, ['verification_code' => $code]);
            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }

        return ActionResult::success($generic);
    }

    /** @return array{resetToken: string}|null */
    public function verify(string $email, string $code): ?array
    {
        try {
            $email = $this->emails->normalize($email);
        } catch (\InvalidArgumentException) {
            return null;
        }
        if (preg_match('/^[0-9]{6}$/D', $code) !== 1) {
            return null;
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || $user['lifecycle_state'] !== 'active' || $user['email_verified_at'] === null) {
            return null;
        }

        $now = $this->clock->now();
        $this->database->beginTransaction();
        try {
            $select = $this->database->prepare("SELECT id, token_hash, expires_at, consumed_at, attempt_count FROM authentication_challenges WHERE user_id = :user AND purpose = 'password_reset_code' ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $select->execute(['user' => $user['id']]);
            $challenge = $select->fetch();
            if (!is_array($challenge) || $challenge['consumed_at'] !== null || (int) $challenge['attempt_count'] >= 6 || $challenge['expires_at'] < $now->format('Y-m-d H:i:s.u')) {
                $this->database->rollBack();
                return null;
            }

            if (!hash_equals((string) $challenge['token_hash'], hash('sha256', $code))) {
                $this->database->prepare('UPDATE authentication_challenges SET attempt_count = attempt_count + 1 WHERE id = :id')
                    ->execute(['id' => $challenge['id']]);
                $this->database->commit();
                return null;
            }

            $timestamp = $now->format('Y-m-d H:i:s.u');
            $this->database->prepare('UPDATE authentication_challenges SET consumed_at = :now WHERE id = :id')
                ->execute(['now' => $timestamp, 'id' => $challenge['id']]);
            $resetToken = bin2hex(random_bytes(32));
            $this->database->prepare(<<<'SQL'
INSERT INTO authentication_challenges
    (user_id, purpose, token_hash, expires_at)
VALUES
    (:user, 'password_reset', :hash, :expires)
SQL)->execute([
                'user' => $user['id'],
                'hash' => hash('sha256', $resetToken),
                'expires' => $now->add(new DateInterval('PT15M'))->format('Y-m-d H:i:s.u'),
            ]);
            $this->database->commit();
            return ['resetToken' => $resetToken];
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }
}
