<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Claim\ClaimRepository;
use CareOfID\Domain\Claim\ClaimService;
use CareOfID\Domain\Identity\CoidCreationService;
use CareOfID\Domain\Identity\CoidRepository;
use CareOfID\Domain\Identity\CoidValidator;
use CareOfID\Domain\Identity\CoidChangeService;
use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Domain\Provider\HandleService;
use CareOfID\Domain\Provider\ProviderDestination;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;

final class ApiCoidController
{
    public function __construct(
        private ApiTokenService $tokens,
        private CoidRepository $coids,
        private CoidCreationService $coidCreation,
        private CoidValidator $coidValidator,
        private CoidChangeService $coidChanges,
        private ProviderRepository $providers,
        private HandleService $handles,
        private ProviderDestination $destinations,
        private DestinationLimitRepository $destinationLimits,
        private ClaimService $claims,
        private ClaimRepository $claimHistory
    ) {
    }

    public function coid(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        $coid = $this->coids->findByUser((int) $user['id']);
        return Response::apiSuccess(['coid' => $coid === null ? null : [
            'id' => (int) $coid['id'],
            'value' => (string) $coid['coid'],
            'status' => (string) $coid['status'],
            'isMasked' => (bool) $coid['is_masked'],
            'isClaimable' => (bool) $coid['is_claimable'],
        ]]);
    }

    public function createCoid(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        $body = $request->jsonBody();
        $result = $this->coidCreation->create(
            (int) $user['id'],
            $this->string($body, 'coid'),
            $request->correlationId,
            $request->clientIp,
            $request->userAgent
        );
        if (!$result->created) {
            return Response::apiError('coid_creation_failed', $result->message, 422);
        }
        return Response::apiSuccess(['coid' => $result->coid, 'message' => 'Your COID has been created.'], 201);
    }

    public function requestCoidChange(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        $body = $request->jsonBody();
        $result = $this->coidChanges->submit(
            (int) $user['id'],
            $this->string($body, 'requestedCoid'),
            $this->string($body, 'reason'),
            $request->correlationId,
            $request->clientIp,
            $request->userAgent
        );
        if (!$result->successful) {
            return Response::apiError('coid_change_rejected', $result->message, 422);
        }
        return Response::apiSuccess(['message' => $result->message], 202);
    }

    public function coidChangeState(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        $pending = $this->coidChanges->pendingForUser((int) $user['id']);
        $history = array_map(static fn (array $item): array => [
            'requestedCoid' => (string) $item['requested_coid'],
            'reason' => (string) $item['reason'],
            'status' => (string) $item['status'],
            'decisionReason' => $item['decision_reason'],
            'submittedAt' => (string) $item['submitted_at'],
            'processedAt' => $item['processed_at'],
        ], $this->coidChanges->historyForUser((int) $user['id']));
        return Response::apiSuccess([
            'pending' => $pending === null ? null : [
                'id' => (int) $pending['id'],
                'requestedCoid' => (string) $pending['requested_coid'],
                'reason' => (string) $pending['reason'],
                'submittedAt' => (string) $pending['submitted_at'],
            ],
            'history' => $history,
        ]);
    }

    public function providers(Request $request): Response
    {
        $items = array_map(static fn (array $provider): array => [
            'id' => (int) $provider['id'],
            'slug' => (string) $provider['slug'],
            'displayName' => (string) $provider['display_name'],
            'inputKind' => (string) $provider['input_kind'],
        ], $this->providers->active());
        return Response::apiSuccess(['providers' => $items]);
    }

    public function destinations(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        $coid = $this->coids->findByUser((int) $user['id']);
        if ($coid === null) {
            return Response::apiSuccess(['coid' => null, 'items' => [], 'limit' => null]);
        }
        $values = $this->providers->handles((int) $coid['id']);
        $items = [];
        foreach ($this->providers->active() as $provider) {
            $providerId = (int) $provider['id'];
            $value = $values[$providerId] ?? '';
            $destination = null;
            if (is_string($value) && $value !== '') {
                try {
                    $destination = $this->destinations->build((string) $provider['url_template'], $value);
                } catch (\InvalidArgumentException) {
                    $destination = null;
                }
            }
            $items[] = [
                'providerId' => $providerId,
                'slug' => (string) $provider['slug'],
                'displayName' => (string) $provider['display_name'],
                'inputKind' => (string) $provider['input_kind'],
                'value' => is_string($value) ? $value : '',
                'url' => $destination,
            ];
        }
        $policy = $this->destinationLimits->effectiveForUser((int) $user['id'], (int) $coid['id']);
        return Response::apiSuccess(['coid' => (string) $coid['coid'], 'items' => $items, 'limit' => $policy['limit']]);
    }

    public function saveDestinations(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        $body = $request->jsonBody();
        $submitted = [];
        $items = $body['items'] ?? [];
        if (is_array($items)) {
            foreach ($items as $key => $item) {
                if (is_array($item) && isset($item['providerId']) && is_string($item['value'] ?? null)) {
                    $submitted[(string) $item['providerId']] = $item['value'];
                } elseif ((is_string($key) || is_int($key)) && is_string($item)) {
                    $submitted[(string) $key] = $item;
                }
            }
        }
        if (isset($body['providerId']) && is_string($body['value'] ?? null)) {
            $submitted[(string) $body['providerId']] = $body['value'];
        }
        if (!is_array($items) || !array_key_exists('items', $body)) {
            return Response::apiError('invalid_destinations', 'Provide items containing providerId and value.', 422);
        }
        $result = $this->handles->reconcile((int) $user['id'], $submitted, $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) {
            return Response::apiError('destination_update_failed', $result->message, 422);
        }
        return Response::apiSuccess(['message' => $result->message]);
    }

    public function submitClaim(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        $body = $request->jsonBody();
        $result = $this->claims->submit(
            (int) $user['id'],
            $this->string($body, 'coid'),
            $this->string($body, 'statement'),
            $this->string($body, 'evidence'),
            $request->correlationId,
            $request->clientIp,
            $request->userAgent
        );
        if (!$result->successful) {
            return Response::apiError('claim_rejected', $result->message, 422);
        }
        return Response::apiSuccess(['message' => $result->message], 202);
    }

    public function claims(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        $items = array_map(static fn (array $claim): array => [
            'id' => (int) $claim['id'],
            'coid' => (string) $claim['coid'],
            'status' => (string) $claim['status'],
            'statement' => (string) ($claim['claimant_statement'] ?? ''),
            'decisionReason' => $claim['decision_reason'],
            'submittedAt' => (string) $claim['submitted_at'],
            'processedAt' => $claim['processed_at'],
        ], $this->claimHistory->recentByUser((int) $user['id']));
        return Response::apiSuccess(['claims' => $items]);
    }

    /** @return array<string, mixed>|null */
    private function user(Request $request): ?array
    {
        $authorization = $request->header('Authorization') ?? '';
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', trim($authorization), $matches) !== 1) return null;
        return $this->tokens->authenticateUser(strtolower($matches[1]));
    }

    private function unauthorized(): Response
    {
        return Response::apiError('unauthorized', 'A valid bearer access token is required.', 401);
    }

    /** @param array<string, mixed> $body */
    private function string(array $body, string $key): string
    {
        return is_string($body[$key] ?? null) ? $body[$key] : '';
    }
}
