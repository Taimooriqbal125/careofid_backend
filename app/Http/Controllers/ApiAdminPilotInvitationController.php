<?php
declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\PilotInvitationException;
use CareOfID\Domain\Account\PilotInvitationService;
use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\Clock;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class ApiAdminPilotInvitationController
{
    public function __construct(
        private ApiTokenService $tokens,
        private AdminLoginService $login,
        private PilotInvitationService $invitations,
        private RateLimiter $limits,
        private Clock $clock,
        private bool $invitationOnly
    ) {}

    public function index(Request $request): Response
    {
        $admin = $this->superadmin($request);
        if ($admin instanceof Response) return $admin;
        try {
            $page = $this->integer($request->query['page'] ?? 1, 1, 1000000, 'page');
            $perPage = $this->integer($request->query['perPage'] ?? 20, 1, 100, 'perPage');
            $result = $this->invitations->page($page, $perPage, $this->string($request->query, 'status', 'all'), $this->string($request->query, 'q'));
            return Response::apiSuccess(['invitationOnly' => $this->invitationOnly, 'invitations' => array_map($this->publicInvitation(...), $result['invitations']), 'pagination' => $result['pagination']]);
        } catch (InvalidArgumentException $exception) { return $this->failure($exception); }
    }

    public function show(Request $request): Response
    {
        $admin = $this->superadmin($request);
        if ($admin instanceof Response) return $admin;
        try {
            $invitation = $this->invitations->find($this->id($request));
            return $invitation === null ? $this->notFound() : Response::apiSuccess(['invitation' => $this->publicInvitation($invitation)]);
        } catch (InvalidArgumentException $exception) { return $this->failure($exception); }
    }

    public function create(Request $request): Response
    {
        $admin = $this->superadmin($request);
        if ($admin instanceof Response) return $admin;
        try {
            $body = $request->jsonBody();
            $confirmation = $this->confirm($request, $admin, $body);
            if ($confirmation !== null) return $confirmation;
            $invitation = $this->invitations->create((int) $admin['id'], $this->string($body, 'email'), $this->integer($body['validDays'] ?? 7, 1, 30, 'validDays'), $this->string($body, 'reason'), $request->correlationId, $request->clientIp, $request->userAgent);
            return Response::apiSuccess(['invitation' => $this->publicInvitation($invitation), 'deliveryStatus' => 'queued', 'message' => 'Invitation created and queued for email delivery.'], 201);
        } catch (InvalidArgumentException $exception) { return $this->failure($exception); }
    }

    public function revoke(Request $request): Response
    {
        $admin = $this->superadmin($request);
        if ($admin instanceof Response) return $admin;
        try {
            $body = $request->jsonBody();
            $confirmation = $this->confirm($request, $admin, $body);
            if ($confirmation !== null) return $confirmation;
            $id = $this->id($request);
            if ($this->invitations->find($id) === null) return $this->notFound();
            if (!$this->invitations->revoke((int) $admin['id'], $id, $this->string($body, 'reason'), $request->correlationId, $request->clientIp, $request->userAgent)) {
                return Response::apiError('invitation_unavailable', 'Invitation was already used or revoked.', 409);
            }
            return Response::apiSuccess(['invitation' => $this->publicInvitation($this->invitations->find($id)), 'message' => 'Invitation revoked.']);
        } catch (InvalidArgumentException $exception) { return $this->failure($exception); }
    }

    public function resend(Request $request): Response
    {
        $admin = $this->superadmin($request);
        if ($admin instanceof Response) return $admin;
        try {
            $body = $request->jsonBody();
            $confirmation = $this->confirm($request, $admin, $body);
            if ($confirmation !== null) return $confirmation;
            $id = $this->id($request);
            $invitation = $this->invitations->resend((int) $admin['id'], $id, $this->integer($body['validDays'] ?? 7, 1, 30, 'validDays'), $this->string($body, 'reason'), $request->correlationId, $request->clientIp, $request->userAgent);
            return Response::apiSuccess(['invitation' => $this->publicInvitation($invitation), 'replacesInvitationId' => $id, 'deliveryStatus' => 'queued', 'message' => 'A replacement invitation was queued. The previous link no longer works.'], 201);
        } catch (InvalidArgumentException $exception) { return $this->failure($exception); }
    }

    private function superadmin(Request $request): array|Response
    {
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', trim($request->header('Authorization') ?? ''), $matches) !== 1) {
            return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        }
        $admin = $this->tokens->authenticateAdmin(strtolower($matches[1]));
        if ($admin === null || $admin['mfa_enabled_at'] === null) return Response::apiError('unauthorized', 'A valid MFA-authenticated administrator access token is required.', 401);
        return $admin['role'] === 'superadmin' ? $admin : Response::apiError('forbidden', 'Superadministrator access is required.', 403);
    }

    private function confirm(Request $request, array $admin, array $body): ?Response
    {
        if (!$this->limits->consume('pilot_invitation_write', (string) $admin['id'], 30, new DateInterval('PT1H'), $this->clock->now())) {
            return Response::apiError('rate_limited', 'Too many invitation changes. Try again later.', 429);
        }
        return $this->login->confirm((int) $admin['id'], $this->string($body, 'currentPassword')) ? null : Response::apiError('current_password_required', 'The current superadministrator password is incorrect.', 403);
    }

    private function publicInvitation(array $row): array
    {
        $status = $row['consumed_at'] !== null ? 'used' : ($row['revoked_at'] !== null ? 'revoked' : (new DateTimeImmutable($row['expires_at'], new DateTimeZone('UTC')) <= $this->clock->now() ? 'expired' : 'available'));
        return ['id' => (int) $row['id'], 'email' => $row['email_normalized'], 'status' => $status, 'reason' => $row['reason'], 'createdAt' => $this->date($row['created_at']), 'expiresAt' => $this->date($row['expires_at']), 'usedAt' => $this->date($row['consumed_at']), 'revokedAt' => $this->date($row['revoked_at']), 'usedByUserId' => $row['consumed_user_id'] === null ? null : (int) $row['consumed_user_id'], 'createdBy' => ['id' => (int) $row['created_by_admin_id'], 'displayName' => $row['created_by']]];
    }

    private function date(?string $value): ?string
    {
        return $value === null ? null : (new DateTimeImmutable($value, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
    }

    private function id(Request $request): int { return $this->integer($request->routeParams['id'] ?? null, 1, PHP_INT_MAX, 'id'); }

    private function integer(mixed $value, int $min, int $max, string $field): int
    {
        if ((!is_int($value) && !is_string($value)) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]) === false) {
            throw new InvalidArgumentException("{$field} must be an integer from {$min} to {$max}.");
        }
        return (int) $value;
    }

    private function string(array $data, string $key, string $default = ''): string
    {
        if (!array_key_exists($key, $data)) return $default;
        if (!is_string($data[$key])) throw new InvalidArgumentException($key.' must be a string.');
        return $data[$key];
    }

    private function notFound(): Response { return Response::apiError('not_found', 'Invitation not found.', 404); }

    private function failure(InvalidArgumentException $exception): Response
    {
        return $exception instanceof PilotInvitationException ? Response::apiError($exception->errorCode, $exception->getMessage(), $exception->httpStatus) : Response::apiError('validation_error', $exception->getMessage(), 422);
    }
}
