<?php
declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Admin\CustomerDirectoryRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;

final class ApiAdminCustomerController
{
    public function __construct(private ApiTokenService $tokens, private CustomerDirectoryRepository $customers) {}

    public function index(Request $request): Response
    {
        $auth = $this->authorize($request);
        if ($auth !== null) return $auth;
        $query = $request->query;
        $filters = [];
        foreach (['coid' => ['all','with','without'], 'verification' => ['all','verified','unverified'], 'lifecycle' => ['all','pending_verification','active','pending_claim','scheduled_deletion'], 'sort' => ['createdAt','name','email'], 'direction' => ['asc','desc']] as $key => $allowed) {
            $default = $key === 'sort' ? 'createdAt' : ($key === 'direction' ? 'desc' : 'all');
            $value = $query[$key] ?? $default;
            if (!is_string($value) || !in_array($value, $allowed, true)) return $this->invalid();
            $filters[$key] = $value;
        }
        $q = $query['q'] ?? '';
        if (!is_string($q) || mb_strlen(trim($q)) > 254) return $this->invalid();
        $filters['q'] = trim($q);
        foreach (['page' => 1, 'perPage' => 25] as $key => $default) {
            $raw = $query[$key] ?? $default;
            if ((!is_string($raw) && !is_int($raw)) || !preg_match('/^[1-9][0-9]*$/D', (string) $raw)) return $this->invalid();
            $value = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $key === 'perPage' ? 100 : 1000000]]);
            if ($value === false) return $this->invalid();
            $filters[$key] = $value;
        }
        $result = $this->customers->search($filters);
        return Response::apiSuccess(['customers' => array_map($this->serialize(...), $result['results']), 'pagination' => ['page' => $filters['page'], 'perPage' => $filters['perPage'], 'total' => $result['total']]]);
    }

    public function show(Request $request): Response
    {
        $auth = $this->authorize($request);
        if ($auth !== null) return $auth;
        $id = filter_var($request->routeParams['customer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $customer = $id === false ? null : $this->customers->find($id);
        return $customer === null ? Response::apiError('not_found', 'Customer account not found.', 404) : Response::apiSuccess(['customer' => $this->serialize($customer)]);
    }

    private function authorize(Request $request): ?Response
    {
        $header = trim($request->header('Authorization') ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', $header, $match) !== 1) return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        $admin = $this->tokens->authenticateAdmin(strtolower($match[1]));
        if ($admin === null) return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        if (!in_array($admin['role'], ['admin','superadmin'], true)) return Response::apiError('forbidden', 'Administrator access is required to view customers.', 403);
        return null;
    }

    private function invalid(): Response { return Response::apiError('validation_error', 'Invalid customer filter or pagination.', 422); }

    private function serialize(array $row): array
    {
        $coid = $row['coid_id'] === null ? null : ['id' => (int) $row['coid_id'], 'value' => (string) $row['coid'], 'status' => (string) $row['coid_status']];
        $created = new \DateTimeImmutable((string) $row['created_at'], new \DateTimeZone('UTC'));
        return ['id' => (int) $row['id'], 'firstName' => (string) $row['first_name'], 'lastName' => $row['last_name'], 'email' => $row['email_normalized'], 'accountType' => (string) $row['account_type'], 'lifecycleState' => (string) $row['lifecycle_state'], 'emailVerified' => $row['email_verified_at'] !== null, 'hasCoid' => $coid !== null, 'coid' => $coid, 'createdAt' => $created->format('Y-m-d\TH:i:s\Z')];
    }
}
