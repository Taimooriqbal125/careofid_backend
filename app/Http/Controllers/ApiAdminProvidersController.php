<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Admin\ProviderManagementService;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;

final class ApiAdminProvidersController
{
    public function __construct(
        private ApiTokenService $tokens,
        private AdminLoginService $login,
        private ProviderRepository $providers,
        private ProviderManagementService $service
    ) {}

    public function index(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $result = $this->providers->administrativePage((string) ($request->query['status'] ?? 'all'), max(1, (int) ($request->query['page'] ?? 1)));
        return Response::apiSuccess(['providers' => array_map($this->publicProvider(...), $result['results']), 'pagination' => ['page' => (int) $result['page'], 'perPage' => (int) $result['per_page'], 'total' => (int) $result['total']]]);
    }

    public function show(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        $provider = $id ? $this->providers->findAdministrative($id) : null;
        return $provider === null ? Response::apiError('not_found', 'Provider not found.', 404) : Response::apiSuccess(['provider' => $this->publicProvider($provider)]);
    }

    public function create(Request $request): Response
    {
        $admin = $this->writer($request);
        if ($admin instanceof Response) return $admin;
        $body = $request->jsonBody();
        if (!$this->login->confirm((int) $admin['id'], (string) ($body['currentPassword'] ?? ''))) return $this->passwordError();
        $slug = (string) ($body['slug'] ?? '');
        $result = $this->service->create((int) $admin['id'], $slug, (string) ($body['displayName'] ?? ''), (string) ($body['urlTemplate'] ?? ''), (string) ($body['inputKind'] ?? ''), (string) ($body['moderationStatus'] ?? 'pending'), (string) ($body['sample'] ?? ''), (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) return $this->serviceError($result->message);
        $provider = $this->providers->findAdministrativeBySlug($slug);
        return Response::apiSuccess(['provider' => $this->publicProvider($provider ?? []), 'message' => $result->message], 201);
    }

    public function update(Request $request): Response
    {
        $admin = $this->writer($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        $existing = $id ? $this->providers->findAdministrative($id) : null;
        if ($existing === null) return Response::apiError('not_found', 'Provider not found.', 404);
        $body = $request->jsonBody();
        if (!$this->login->confirm((int) $admin['id'], (string) ($body['currentPassword'] ?? ''))) return $this->passwordError();
        $kind = (string) ($body['inputKind'] ?? $existing['input_kind']);
        $sample = (string) ($body['sample'] ?? ($kind === 'url' ? 'https://example.com' : 'sample-user'));
        $result = $this->service->update((int) $admin['id'], $id, (string) ($body['slug'] ?? $existing['slug']), (string) ($body['displayName'] ?? $existing['display_name']), (string) ($body['urlTemplate'] ?? $existing['url_template']), $kind, (string) ($body['moderationStatus'] ?? $existing['moderation_status']), $sample, (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) return $this->serviceError($result->message);
        return Response::apiSuccess(['provider' => $this->publicProvider($this->providers->findAdministrative($id) ?? []), 'message' => $result->message]);
    }

    private function admin(Request $request): array|Response
    {
        $authorization = trim($request->header('Authorization') ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', $authorization, $matches) !== 1) return $this->unauthorized();
        $admin = $this->tokens->authenticateAdmin(strtolower($matches[1]));
        return $admin === null ? $this->unauthorized() : $admin;
    }

    private function writer(Request $request): array|Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        return in_array($admin['role'], ['admin', 'superadmin'], true) ? $admin : Response::apiError('forbidden', 'Administrator access is required to change providers.', 403);
    }

    private function id(Request $request): ?int
    {
        $id = filter_var($request->routeParams['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : (int) $id;
    }

    private function publicProvider(array $provider): array
    {
        return ['id' => (int) ($provider['id'] ?? 0), 'slug' => (string) ($provider['slug'] ?? ''), 'displayName' => (string) ($provider['display_name'] ?? ''), 'urlTemplate' => (string) ($provider['url_template'] ?? ''), 'inputKind' => (string) ($provider['input_kind'] ?? ''), 'provenance' => (string) ($provider['provenance'] ?? ''), 'moderationStatus' => (string) ($provider['moderation_status'] ?? ''), 'reviewedAt' => $provider['reviewed_at'] ?? null];
    }

    private function unauthorized(): Response { return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401); }
    private function passwordError(): Response { return Response::apiError('current_password_required', 'The current administrator password is incorrect.', 403); }

    private function serviceError(string $message): Response
    {
        $duplicate = str_contains($message, 'already in use');
        return Response::apiError($duplicate ? 'provider_exists' : 'validation_error', $message, $duplicate ? 409 : 422);
    }
}
