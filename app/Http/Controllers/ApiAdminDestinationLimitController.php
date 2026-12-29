<?php
declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Admin\DestinationLimitService;
use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;
use CareOfID\Infrastructure\Security\RateLimiter;
use CareOfID\Support\Clock;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class ApiAdminDestinationLimitController
{
    public function __construct(
        private ApiTokenService $tokens,
        private AdminLoginService $login,
        private DestinationLimitRepository $limits,
        private DestinationLimitService $service,
        private RateLimiter $rateLimiter,
        private Clock $clock
    ) {}

    public function show(Request $request): Response
    {
        $admin = $this->superadmin($request);
        return $admin instanceof Response ? $admin : Response::apiSuccess($this->settings());
    }

    public function update(Request $request): Response
    {
        $admin = $this->superadmin($request);
        if ($admin instanceof Response) return $admin;
        if (!$this->rateLimiter->consume('free_destination_limit_update', (string) $admin['id'], 30, new DateInterval('PT1H'), $this->clock->now())) {
            return Response::apiError('rate_limited', 'Too many limit update attempts. Try again later.', 429);
        }
        try {
            $body = $request->jsonBody();
            if (!is_string($body['currentPassword'] ?? null)) throw new InvalidArgumentException('currentPassword must be a string.');
            if (!$this->login->confirm((int) $admin['id'], $body['currentPassword'])) {
                return Response::apiError('current_password_required', 'The current superadministrator password is incorrect.', 403);
            }
            $value = $body['limit'] ?? null;
            if ((!is_int($value) && !is_string($value)) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]) === false) {
                throw new InvalidArgumentException('limit must be an integer from 1 to 100.');
            }
            if (!is_string($body['reason'] ?? null)) throw new InvalidArgumentException('reason must be a string.');
            $result = $this->service->updateGlobal((int) $admin['id'], (int) $value, $body['reason'], $request->correlationId, $request->clientIp, $request->userAgent);
            if (!$result->successful) {
                return str_contains($result->message, 'authorization') ? Response::apiError('forbidden', $result->message, 403) : Response::apiError('validation_error', $result->message, 422);
            }
            return Response::apiSuccess([...$this->settings(), 'message' => $result->message]);
        } catch (InvalidArgumentException $exception) {
            return Response::apiError('validation_error', $exception->getMessage(), 422);
        }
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

    private function settings(): array
    {
        $history = array_map(static function (array $event): array {
            $detail = json_decode((string) $event['detail'], true);
            return [
                'id' => (int) $event['id'],
                'oldLimit' => isset($detail['old_limit']) ? (int) $detail['old_limit'] : null,
                'newLimit' => isset($detail['new_limit']) ? (int) $detail['new_limit'] : null,
                'reason' => (string) ($detail['reason'] ?? ''),
                'changedAt' => (new DateTimeImmutable($event['occurred_at'], new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'),
                'changedBy' => ['id' => (int) $event['actor_id'], 'email' => $event['administrator_email'], 'displayName' => $event['administrator_name']],
            ];
        }, $this->limits->globalHistory());
        return ['freeLimit' => $this->limits->globalFreeLimit(), 'paidLimit' => DestinationLimitRepository::PAID_LIMIT, 'history' => $history, 'historyLimit' => 25];
    }
}
