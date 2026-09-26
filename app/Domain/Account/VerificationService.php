<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use CareOfID\Support\Clock;
use PDO;
use Throwable;

final class VerificationService
{
    public function __construct(
        private PDO $database,
        private UserRepository $users,
        private ChallengeRepository $challenges,
        private Clock $clock
    ) {
    }

    public function verify(string $email, string $code): VerificationResult
    {
        $email=mb_strtolower(trim($email));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || !preg_match('/^[0-9]{6}$/', $code)) {
            return VerificationResult::invalid();
        }

        $user=$this->users->findByEmail($email);
        if($user===null)return VerificationResult::invalid();

        $now = $this->clock->now();
        $this->database->beginTransaction();
        try {
            $challenge = $this->challenges->findVerificationForUpdate((int)$user['id']);
            if ($challenge === null || $challenge['consumed_at'] !== null || (int)$challenge['attempt_count'] >= 6 || $challenge['expires_at'] < $now->format('Y-m-d H:i:s.u')) {
                $this->database->rollBack();
                return VerificationResult::invalid();
            }
            $statement=$this->database->prepare('SELECT token_hash FROM authentication_challenges WHERE id=:id');$statement->execute(['id'=>$challenge['id']]);
            if(!hash_equals((string)$statement->fetchColumn(),hash('sha256',$code))){$this->challenges->recordFailedAttempt((int)$challenge['id']);$this->database->commit();return VerificationResult::invalid();}

            $timestamp = $now->format('Y-m-d H:i:s.u');
            $this->users->activate((int) $challenge['user_id'], $timestamp);
            $this->challenges->consume((int) $challenge['id'], $timestamp);
            $this->database->commit();
            return VerificationResult::verified();
        } catch (Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
    }
}
