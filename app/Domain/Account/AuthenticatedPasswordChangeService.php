<?php

declare(strict_types=1);

namespace CareOfID\Domain\Account;

use CareOfID\Infrastructure\Audit\AuditRepository;
use CareOfID\Infrastructure\Messaging\OutboxRepository;
use InvalidArgumentException;
use PDO;
use Throwable;

final class AuthenticatedPasswordChangeService
{
    public function __construct(
        private PDO $database,
        private PasswordPolicy $passwords,
        private OutboxRepository $outbox,
        private AuditRepository $audit
    ) {
    }

    public function changeUser(int $userId, string $currentPassword, string $newPassword, string $confirmation, string $correlationId, ?string $ip, string $agent): ActionResult
    {
        if ($newPassword !== $confirmation) {
            return ActionResult::failure('The new password and confirmation do not match.');
        }
        try {
            $this->passwords->validate($newPassword);
        } catch (InvalidArgumentException $exception) {
            return ActionResult::failure($exception->getMessage());
        }
        if (hash_equals($currentPassword, $newPassword)) {
            return ActionResult::failure('Choose a new password that is different from your current password.');
        }

        $this->database->beginTransaction();
        try {
            $statement = $this->database->prepare("SELECT email_normalized,password_hash FROM users WHERE id=:id AND lifecycle_state='active' AND deleted_at IS NULL FOR UPDATE");
            $statement->execute(['id' => $userId]);
            $user = $statement->fetch();
            if (!is_array($user) || !password_verify($currentPassword, (string) $user['password_hash'])) {
                $this->database->rollBack();
                return ActionResult::failure('Current password is incorrect.');
            }
            $this->database->prepare('UPDATE users SET password_hash=:hash,password_changed_at=CURRENT_TIMESTAMP(6),session_version=session_version+1 WHERE id=:id')
                ->execute(['hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $userId]);
            $this->outbox->enqueue('password_changed', (string) $user['email_normalized'], ['account_type' => 'user']);
            $this->audit->userEvent($userId, 'password.changed', 'user', $userId, $correlationId, $ip, $agent, ['sessions_revoked' => true]);
            $this->database->commit();
            return ActionResult::success('Your password has been changed. Your email address was not changed. All sessions were signed out.');
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function changeAdmin(int $adminId, string $currentPassword, string $newPassword, string $confirmation, string $correlationId, ?string $ip, string $agent): ActionResult
    {
        if ($newPassword !== $confirmation) {
            return ActionResult::failure('The new password and confirmation do not match.');
        }
        try {
            $this->passwords->validate($newPassword);
        } catch (InvalidArgumentException $exception) {
            return ActionResult::failure($exception->getMessage());
        }
        if (hash_equals($currentPassword, $newPassword)) {
            return ActionResult::failure('Choose a new password that is different from your current password.');
        }

        $this->database->beginTransaction();
        try {
            $statement = $this->database->prepare("SELECT email_normalized,password_hash FROM admin_users WHERE id=:id AND status='active' FOR UPDATE");
            $statement->execute(['id' => $adminId]);
            $admin = $statement->fetch();
            if (!is_array($admin) || !password_verify($currentPassword, (string) $admin['password_hash'])) {
                $this->database->rollBack();
                return ActionResult::failure('Current password is incorrect.');
            }
            $this->database->prepare('UPDATE admin_users SET password_hash=:hash,password_changed_at=CURRENT_TIMESTAMP(6),session_version=session_version+1,failed_login_count=0,locked_until=NULL WHERE id=:id')
                ->execute(['hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $adminId]);
            $this->outbox->enqueue('password_changed', (string) $admin['email_normalized'], ['account_type' => 'administrator']);
            $this->audit->adminEvent($adminId, 'admin.password_changed', 'admin_user', $adminId, $correlationId, $ip, $agent, ['sessions_revoked' => true]);
            $this->database->commit();
            return ActionResult::success('Your administrator password has been changed. All administrator sessions were signed out.');
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }
}

