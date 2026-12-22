<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Identity\CoidChangeService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;

final class ApiAdminCoidChangeController
{
    public function __construct(private ApiTokenService $tokens, private AdminLoginService $login, private CoidChangeService $changes) {}

    public function index(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $status = (string) ($request->query['status'] ?? 'all');
        $rows = array_map($this->publicRequest(...), $this->changes->requests($status));
        return Response::apiSuccess(['requests' => $rows, 'count' => count($rows)]);
    }

    public function show(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        $row = $id ? $this->changes->findRequest($id) : null;
        return $row === null ? Response::apiError('not_found', 'COID change request not found.', 404) : Response::apiSuccess(['request' => $this->publicRequest($row)]);
    }

    public function approve(Request $request): Response { return $this->decide($request, 'approved'); }
    public function reject(Request $request): Response { return $this->decide($request, 'rejected'); }

    private function decide(Request $request, string $decision): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        if ($id === null) return Response::apiError('invalid_id', 'A valid change request ID is required.', 422);
        $body = $request->jsonBody();
        if (!$this->login->confirm((int) $admin['id'], (string) ($body['currentPassword'] ?? ''))) return Response::apiError('current_password_required', 'The current administrator password is incorrect.', 403);
        $result = $this->changes->decide((int) $admin['id'], $id, $decision, (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) {
            $conflict = str_contains($result->message, 'no longer pending') || str_contains($result->message, 'no longer available');
            return Response::apiError($conflict ? 'decision_conflict' : 'validation_error', $result->message, $conflict ? 409 : 422);
        }
        return Response::apiSuccess(['request' => $this->publicRequest($this->changes->findRequest($id) ?? []), 'message' => $result->message]);
    }

    private function admin(Request $request): array|Response
    {
        $authorization = trim($request->header('Authorization') ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', $authorization, $matches) !== 1) return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        $admin = $this->tokens->authenticateAdmin(strtolower($matches[1]));
        if ($admin === null) return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        return in_array($admin['role'], ['admin', 'superadmin'], true) ? $admin : Response::apiError('forbidden', 'Administrator access is required to review COID changes.', 403);
    }

    private function id(Request $request): ?int
    {
        $id = filter_var($request->routeParams['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : (int) $id;
    }

    private function publicRequest(array $row): array
    {
        return ['id' => (int) ($row['id'] ?? 0), 'coidId' => (int) ($row['coid_id'] ?? 0), 'currentCoid' => (string) ($row['current_coid'] ?? ''), 'requestedCoid' => (string) ($row['requested_coid'] ?? ''), 'userId' => (int) ($row['user_id'] ?? 0), 'name' => trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? '')), 'email' => (string) ($row['email_normalized'] ?? ''), 'reason' => (string) ($row['reason'] ?? ''), 'status' => (string) ($row['status'] ?? ''), 'decisionReason' => $row['decision_reason'] ?? null, 'processedBy' => $row['processed_by'] ?? null, 'submittedAt' => $row['submitted_at'] ?? null, 'processedAt' => $row['processed_at'] ?? null];
    }
}
