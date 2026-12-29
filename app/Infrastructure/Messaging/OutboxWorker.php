<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Messaging;

use PDO;
use Throwable;

final class OutboxWorker
{
    public function __construct(private PDO $database, private SmtpClient $smtp)
    {
    }

    public function run(int $limit = 20): array
    {
        $processed = 0;
        $delivered = 0;
        $failed = 0;

        while ($processed < $limit) {
            $message = $this->claim();
            if ($message === null) {
                break;
            }
            $processed++;

            try {
                $payload = json_decode($message['payload'], true, 20, JSON_THROW_ON_ERROR);
                if (!is_array($payload) || !in_array($message['message_type'], ['email_verification', 'password_reset', 'password_reset_code', 'admin_password_reset', 'password_changed', 'claim_decision', 'coid_change_decision', 'contact_support','email_change_current','email_change_new','email_change_notice','pilot_invitation'], true)) {
                    throw new \RuntimeException('Unsupported outbox message.');
                }
                if ($message['message_type'] === 'pilot_invitation') {
                    $url = is_string($payload['invitation_url'] ?? null) ? $payload['invitation_url'] : '';
                    $expires = is_string($payload['expires_at'] ?? null) ? $payload['expires_at'] : '';
                    $subject = 'Your private CareOfID pilot invitation';
                    $body = "You have been invited to the private CareOfID pilot.\n\nCreate your account using this unique link:\n{$url}\n\nThis invitation is for your email address only, expires {$expires}, and can be used once. If you did not expect this invitation, you can ignore this message.";
                } elseif ($message['message_type'] === 'email_verification') {
                    $firstName = is_string($payload['first_name'] ?? null) ? $payload['first_name'] : 'there';
                    $code = is_string($payload['verification_code'] ?? null) ? $payload['verification_code'] : '';
                    $subject = 'Verify your CareOfID email';
                    $body = "Hello {$firstName},\n\nYour CareOfID verification code is: {$code}\n\nThis code expires in five minutes and allows six attempts. If you did not register, you can ignore this message.";
                } elseif ($message['message_type'] === 'password_reset_code') {
                    $code = is_string($payload['verification_code'] ?? null) ? $payload['verification_code'] : '';
                    $subject = 'Your CareOfID password reset code';
                    $body = "Your CareOfID password reset code is: {$code}\n\nThis code expires in ten minutes and allows six attempts. If you did not request a password reset, you can ignore this message.";
                } elseif (in_array($message['message_type'],['email_change_current','email_change_new'],true)) {
                    $code=is_string($payload['verification_code']??null)?$payload['verification_code']:'';$subject='Confirm your CareOfID email change';$body="Your CareOfID email change verification code is: {$code}\n\nThis code expires in five minutes and allows six attempts. If you did not request this change, contact CareOfID immediately.";
                } elseif ($message['message_type']==='email_change_notice') {
                    $new=is_string($payload['new_email']??null)?$payload['new_email']:'';$subject='Your CareOfID email address changed';$body="Your CareOfID sign-in email was changed to {$new}. If you did not authorize this change, contact CareOfID immediately.";
                } elseif ($message['message_type'] === 'password_changed') {
                    $administrator = ($payload['account_type'] ?? '') === 'administrator';
                    $subject = 'Your CareOfID'.($administrator ? ' administrator' : '').' password changed';
                    $body = 'The password for your CareOfID'.($administrator ? ' administrator' : '')." account was changed. All existing sessions were signed out.\n\nIf you did not make this change, use password recovery and contact CareOfID immediately.";
                } elseif (in_array($message['message_type'], ['password_reset', 'admin_password_reset'], true)) {
                    $url = is_string($payload['reset_url'] ?? null) ? $payload['reset_url'] : '';
                    $adminReset=$message['message_type']==='admin_password_reset';
                    $subject = $adminReset?'Reset your CareOfID administrator password':'Reset your CareOfID password';
                    $body = "Reset your ".($adminReset?'administrator ':'')."password by opening this link:\n{$url}\n\nThis link expires in one hour and can be used once. If you did not request it, you can ignore this message.";
                } elseif ($message['message_type'] === 'claim_decision') {
                    $coid = is_string($payload['coid'] ?? null) ? $payload['coid'] : 'your requested COID';
                    $approved = ($payload['decision'] ?? '') === 'approved';
                    $reason = is_string($payload['reason'] ?? null) ? $payload['reason'] : '';
                    $subject = $approved ? 'Your CareOfID claim was approved' : 'Your CareOfID claim was reviewed';
                    $body = $approved ? "Your claim for {$coid} was approved.\n\nDecision reason: {$reason}\n\nSign in to manage your COID." : "Your claim for {$coid} was not approved.\n\nDecision reason: {$reason}\n\nSign in to review your claim status or contact support if you need help.";
                } elseif ($message['message_type'] === 'coid_change_decision') {
                    $requested = is_string($payload['requested_coid'] ?? null) ? $payload['requested_coid'] : 'your requested COID';
                    $previous = is_string($payload['previous_coid'] ?? null) ? $payload['previous_coid'] : 'your current COID';
                    $reason = is_string($payload['reason'] ?? null) ? $payload['reason'] : '';
                    $approved = ($payload['decision'] ?? '') === 'approved';
                    $subject = $approved ? 'Your CareOfID change was approved' : 'Your CareOfID change was not approved';
                    $body = $approved ? "Your COID was changed from {$previous} to {$requested}.\n\nDecision reason: {$reason}\n\nYour public profile is now https://careofid.com/".rawurlencode($requested) : "Your request to change {$previous} to {$requested} was not approved.\n\nDecision reason: {$reason}\n\nYour current COID remains unchanged.";
                } else {
                    $name=is_string($payload['name']??null)?$payload['name']:'';$reply=is_string($payload['reply_email']??null)?$payload['reply_email']:'';$category=is_string($payload['category_label']??null)?$payload['category_label']:'General';$requestSubject=is_string($payload['subject']??null)?$payload['subject']:'';$requestMessage=is_string($payload['message']??null)?$payload['message']:'';
                    $subject='CareOfID contact: '.mb_substr($requestSubject,0,150);
                    $body="New CareOfID contact request\n\nCategory: {$category}\nName: {$name}\nReply email: {$reply}\n\nSubject: {$requestSubject}\n\nMessage:\n{$requestMessage}";
                }
                $body .= "\n\nThis mailbox is not monitored. For assistance, visit https://careofid.com/contact.";
                if (str_ends_with($message['recipient_reference'], '@example.test')) {
                    $subject = '[AUTOMATED TEST] ' . $subject;
                }
                $this->smtp->send(
                    $message['recipient_reference'],
                    $subject,
                    $body,
                    $message['message_id']
                );
                $this->complete((int) $message['id']);
                $delivered++;
                error_log(sprintf('[mail-outbox] delivered id=%d type=%s', (int) $message['id'], (string) $message['message_type']));
            } catch (Throwable $exception) {
                $this->fail((int) $message['id'], $exception, (string) $message['message_type']);
                $failed++;
            }
        }

        return ['processed' => $processed, 'delivered' => $delivered, 'failed' => $failed];
    }

    /** @return array<string, mixed>|null */
    private function claim(): ?array
    {
        $this->database->beginTransaction();
        $statement = $this->database->query(<<<'SQL'
SELECT id, message_type, recipient_reference, message_id, payload
FROM outbox_messages
WHERE status IN ('pending', 'retry') AND next_attempt_at <= CURRENT_TIMESTAMP(6)
ORDER BY id
LIMIT 1
FOR UPDATE
SQL);
        $message = $statement->fetch();
        if (!is_array($message)) {
            $this->database->commit();
            return null;
        }

        $update = $this->database->prepare(
            "UPDATE outbox_messages SET status = 'processing', locked_at = CURRENT_TIMESTAMP(6), attempt_count = attempt_count + 1 WHERE id = :id"
        );
        $update->execute(['id' => $message['id']]);
        $this->database->commit();
        return $message;
    }

    private function complete(int $id): void
    {
        $statement = $this->database->prepare(
            "UPDATE outbox_messages SET status = 'delivered', delivered_at = CURRENT_TIMESTAMP(6), terminal_at = CURRENT_TIMESTAMP(6), locked_at = NULL, error_code = NULL, error_summary = NULL WHERE id = :id"
        );
        $statement->execute(['id' => $id]);
    }

    private function fail(int $id, Throwable $exception, string $messageType): void
    {
        $statement = $this->database->prepare(<<<'SQL'
UPDATE outbox_messages
SET status = IF(attempt_count >= 5, 'failed', 'retry'),
    terminal_at = IF(attempt_count >= 5, CURRENT_TIMESTAMP(6), NULL),
    next_attempt_at = TIMESTAMPADD(MINUTE, LEAST(60, POW(2, attempt_count)), CURRENT_TIMESTAMP(6)),
    locked_at = NULL,
    error_code = :error_code,
    error_summary = :error_summary
WHERE id = :id
SQL);
        $statement->execute([
            'error_code' => mb_substr($exception::class, 0, 100),
            'error_summary' => mb_substr($exception->getMessage(), 0, 500),
            'id' => $id,
        ]);
        $summary = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $exception->getMessage()) ?? 'SMTP delivery failed.';
        $summary = preg_replace('/\b(password|passwd|token|code)\s*[:=]\s*[^\s,;]+/i', '$1=[redacted]', $summary) ?? 'SMTP delivery failed.';
        error_log(sprintf('[mail-outbox] failed id=%d type=%s exception=%s summary=%s', $id, $messageType, $exception::class, mb_substr($summary, 0, 300)));
    }
}
