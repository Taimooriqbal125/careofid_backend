<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Admin\AdminRepository;
use CareOfID\Domain\Admin\StaffManagementService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;

final class ApiAdminStaffController
{
    public function __construct(
        private ApiTokenService $tokens,
        private AdminRepository $admins,
        private AdminLoginService $login,
        private StaffManagementService $staff
    ) {}

    public function listStaff(Request $request): Response
    {
        $actor = $this->superadmin($request);
        if ($actor instanceof Response) return $actor;
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $result = $this->admins->managedStaffPage((string) ($request->query['q'] ?? ''), $page);
        return Response::apiSuccess(['staff' => array_map($this->publicAdmin(...), $result['results']), 'pagination' => $this->pagination($result)]);
    }

    public function getStaff(Request $request): Response
    {
        $actor = $this->superadmin($request);
        if ($actor instanceof Response) return $actor;
        $id = $this->routeId($request);
        $staff = $id ? $this->admins->managedStaffById($id) : null;
        return $staff === null ? Response::apiError('not_found', 'Staff account not found.', 404) : Response::apiSuccess(['staff' => $this->publicAdmin($staff)]);
    }

    public function createStaff(Request $request): Response
    {
        $actor = $this->superadmin($request);
        if ($actor instanceof Response) return $actor;
        $body = $request->jsonBody();
        if (!$this->confirmed($actor, $body)) return $this->confirmationFailed();
        $result = $this->staff->create((int) $actor['id'], (string) ($body['email'] ?? ''), (string) ($body['displayName'] ?? ''), (string) ($body['role'] ?? ''), (string) ($body['initialPassword'] ?? ''), (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) return $this->serviceFailure($result->message);
        $admin = $this->admins->findByEmail(strtolower(trim((string) $body['email'])));
        return Response::apiSuccess(['staff' => ['id' => (int) ($admin['id'] ?? 0), 'email' => strtolower(trim((string) $body['email'])), 'displayName' => trim((string) ($body['displayName'] ?? '')), 'role' => (string) ($body['role'] ?? ''), 'status' => 'active', 'mfaEnabled' => false], 'message' => $result->message], 201);
    }

    public function updateStaff(Request $request): Response
    {
        $actor = $this->superadmin($request);
        if ($actor instanceof Response) return $actor;
        $id = $this->routeId($request);
        $existing = $id ? $this->admins->managedStaffById($id) : null;
        if ($existing === null) return Response::apiError('not_found', 'Staff account not found.', 404);
        $body = $request->jsonBody();
        if (!$this->confirmed($actor, $body)) return $this->confirmationFailed();
        $result = $this->staff->update((int) $actor['id'], $id, (string) ($body['displayName'] ?? $existing['display_name']), (string) ($body['role'] ?? $existing['role']), (string) ($body['status'] ?? $existing['status']), (string) ($body['newPassword'] ?? ''), (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) return $this->serviceFailure($result->message);
        $updated = $this->admins->managedStaffById($id);
        return Response::apiSuccess(['staff' => $this->publicAdmin($updated ?? []), 'message' => $result->message]);
    }

    public function createSuperadmin(Request $request): Response
    {
        $actor = $this->superadmin($request);
        if ($actor instanceof Response) return $actor;
        $body = $request->jsonBody();
        if (!$this->confirmed($actor, $body)) return $this->confirmationFailed();
        $result = $this->staff->createSuperadmin((int) $actor['id'], (string) ($body['email'] ?? ''), (string) ($body['displayName'] ?? ''), (string) ($body['initialPassword'] ?? ''), (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) return $this->serviceFailure($result->message);
        $admin = $this->admins->findByEmail(strtolower(trim((string) $body['email'])));
        return Response::apiSuccess(['superadmin' => ['id' => (int) ($admin['id'] ?? 0), 'email' => strtolower(trim((string) $body['email'])), 'displayName' => trim((string) ($body['displayName'] ?? '')), 'role' => 'superadmin', 'status' => 'active', 'mfaEnabled' => false], 'message' => $result->message], 201);
    }

    public function listSuperadmins(Request $request): Response
    {
        $actor = $this->superadmin($request);
        if ($actor instanceof Response) return $actor;
        $result = $this->admins->superadminsPage((string) ($request->query['q'] ?? ''), max(1, (int) ($request->query['page'] ?? 1)));
        return Response::apiSuccess(['superadmins' => array_map($this->publicAdmin(...), $result['results']), 'pagination' => $this->pagination($result)]);
    }

    public function getSuperadmin(Request $request): Response
    {
        $actor = $this->superadmin($request);
        if ($actor instanceof Response) return $actor;
        $id = $this->routeId($request);
        $admin = $id ? $this->admins->superadminById($id) : null;
        return $admin === null ? Response::apiError('not_found', 'Superadministrator not found.', 404) : Response::apiSuccess(['superadmin' => $this->publicAdmin($admin)]);
    }

    public function promote(Request $request): Response
    {
        $actor = $this->superadmin($request);
        if ($actor instanceof Response) return $actor;
        $body = $request->jsonBody();
        if (!$this->confirmed($actor, $body)) return $this->confirmationFailed();
        $id = $this->routeId($request);
        if ($id === null) return Response::apiError('invalid_id', 'A valid staff ID is required.', 422);
        $result = $this->staff->promoteToSuperadmin((int) $actor['id'], $id, (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) return $this->serviceFailure($result->message);
        return Response::apiSuccess(['superadmin' => $this->publicAdmin($this->admins->superadminById($id) ?? []), 'message' => $result->message]);
    }

    public function resetStaffMfa(Request $request): Response
    {
        return $this->resetMfa($request, 'staff');
    }

    public function resetSuperadminMfa(Request $request): Response
    {
        return $this->resetMfa($request, 'superadmin');
    }

    private function resetMfa(Request $request, string $targetRole): Response
    {
        $actor = $this->superadmin($request);
        if ($actor instanceof Response) return $actor;
        $body = $request->jsonBody();
        if (!$this->confirmed($actor, $body)) return $this->confirmationFailed();
        $id = $this->routeId($request);
        if ($id === null) return Response::apiError('invalid_id', 'A valid administrator ID is required.', 422);
        $result = $this->staff->resetMfa((int) $actor['id'], $id, $targetRole, (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        return $result->successful ? Response::apiSuccess(['message' => $result->message]) : $this->serviceFailure($result->message);
    }

    private function superadmin(Request $request): array|Response
    {
        $authorization = trim($request->header('Authorization') ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', $authorization, $matches) !== 1) return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        $admin = $this->tokens->authenticateAdmin(strtolower($matches[1]));
        if ($admin === null) return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        return $admin['role'] === 'superadmin' ? $admin : Response::apiError('forbidden', 'Superadministrator access is required.', 403);
    }

    private function confirmed(array $actor, array $body): bool
    {
        return $this->login->confirm((int) $actor['id'], (string) ($body['currentPassword'] ?? ''));
    }

    private function confirmationFailed(): Response
    {
        return Response::apiError('current_password_required', 'The current superadministrator password is incorrect.', 403);
    }

    private function serviceFailure(string $message): Response
    {
        $code = str_contains($message, 'already registered') ? 'email_exists' : 'validation_error';
        $status = $code === 'email_exists' ? 409 : 422;
        return Response::apiError($code, $message, $status);
    }

    private function routeId(Request $request): ?int
    {
        $value = $request->routeParams['id'] ?? $request->routeParams['staffId'] ?? null;
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : (int) $id;
    }

    private function publicAdmin(array $admin): array
    {
        return ['id' => (int) ($admin['id'] ?? 0), 'email' => (string) ($admin['email_normalized'] ?? ''), 'displayName' => (string) ($admin['display_name'] ?? ''), 'role' => (string) ($admin['role'] ?? ''), 'status' => (string) ($admin['status'] ?? ''), 'mfaEnabled' => ($admin['mfa_enabled_at'] ?? null) !== null, 'lastLoginAt' => $admin['last_login_at'] ?? null];
    }

    private function pagination(array $result): array
    {
        return ['page' => (int) $result['page'], 'perPage' => (int) $result['per_page'], 'total' => (int) $result['total']];
    }
}
