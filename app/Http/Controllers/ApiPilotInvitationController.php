<?php
declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\EmailNormalizer;
use CareOfID\Domain\Account\PilotInvitationService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\Clock;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class ApiPilotInvitationController
{
    public function __construct(private PilotInvitationService $invitations, private RateLimiter $limits, private Clock $clock, private bool $invitationOnly) {}

    public function policy(Request $request): Response
    {
        return Response::apiSuccess(['invitationOnly' => $this->invitationOnly, 'emailVerificationRequired' => true]);
    }

    public function validate(Request $request): Response
    {
        if (!$this->limits->consume('pilot_invitation_validation', $request->clientKey(), 20, new DateInterval('PT1M'), $this->clock->now())) {
            return Response::apiError('rate_limited', 'Too many validation attempts. Try again later.', 429);
        }
        try {
            $body = $request->jsonBody();
            if (!is_string($body['email'] ?? null) || !is_string($body['invitationToken'] ?? null)) throw new InvalidArgumentException('email and invitationToken must be strings.');
            $email = (new EmailNormalizer())->normalize($body['email']);
            $invitation = $this->invitations->inspect(trim($body['invitationToken']));
            if ($invitation === null || !hash_equals($invitation['email_normalized'], $email)) {
                return Response::apiError('invalid_invitation', 'This invitation is invalid, expired, revoked, used, or does not match the email address.', 422);
            }
            return Response::apiSuccess(['valid' => true, 'email' => $email, 'expiresAt' => (new DateTimeImmutable($invitation['expires_at'], new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'), 'invitationOnly' => $this->invitationOnly]);
        } catch (InvalidArgumentException $exception) {
            return Response::apiError('validation_error', $exception->getMessage(), 422);
        }
    }
}
