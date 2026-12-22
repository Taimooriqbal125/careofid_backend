<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Admin\PlaceholderCreationService;
use CareOfID\Domain\Claim\ClaimDecisionService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;
use PDO;

final class ApiAdminClaimsController
{
    public function __construct(
        private ApiTokenService $tokens,
        private AdminLoginService $login,
        private PDO $db,
        private ClaimDecisionService $decisions,
        private PlaceholderCreationService $placeholders
    ) {}

    public function index(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $status = (string) ($request->query['status'] ?? 'pending');
        if (!in_array($status, ['pending', 'approved', 'rejected', 'superseded', 'all'], true)) return Response::apiError('validation_error', 'Invalid claim status filter.', 422);
        $where = $status === 'all' ? '' : ' WHERE cl.status=:status';
        $sql = "SELECT cl.id,cl.coid_id,c.coid,cl.claimant_user_id,CONCAT_WS(' ',u.first_name,u.last_name) claimant,u.email_normalized,cl.status,cl.claimant_statement,cl.evidence_metadata,cl.decision_reason,cl.processed_by_admin_id,pa.email_normalized processed_by,cl.submitted_at,cl.processed_at FROM coid_claims cl JOIN coids c ON c.id=cl.coid_id JOIN users u ON u.id=cl.claimant_user_id LEFT JOIN admin_users pa ON pa.id=cl.processed_by_admin_id{$where} ORDER BY cl.id DESC LIMIT 200";
        $statement = $this->db->prepare($sql);
        $statement->execute($status === 'all' ? [] : ['status' => $status]);
        $claims = array_map($this->publicClaim(...), $statement->fetchAll());
        return Response::apiSuccess(['claims' => $claims, 'count' => count($claims)]);
    }

    public function show(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        if ($id === null) return Response::apiError('invalid_id', 'A valid claim ID is required.', 422);
        $statement = $this->db->prepare("SELECT cl.id,cl.coid_id,c.coid,cl.claimant_user_id,CONCAT_WS(' ',u.first_name,u.last_name) claimant,u.email_normalized,cl.status,cl.claimant_statement,cl.evidence_metadata,cl.decision_reason,cl.processed_by_admin_id,pa.email_normalized processed_by,cl.submitted_at,cl.processed_at FROM coid_claims cl JOIN coids c ON c.id=cl.coid_id JOIN users u ON u.id=cl.claimant_user_id LEFT JOIN admin_users pa ON pa.id=cl.processed_by_admin_id WHERE cl.id=:id LIMIT 1");
        $statement->execute(['id' => $id]);
        $claim = $statement->fetch();
        return is_array($claim) ? Response::apiSuccess(['claim' => $this->publicClaim($claim)]) : Response::apiError('not_found', 'Claim not found.', 404);
    }

    public function approve(Request $request): Response { return $this->decide($request, 'approved'); }
    public function reject(Request $request): Response { return $this->decide($request, 'rejected'); }

    private function decide(Request $request, string $decision): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        if ($id === null) return Response::apiError('invalid_id', 'A valid claim ID is required.', 422);
        $body = $request->jsonBody();
        if (!$this->login->confirm((int) $admin['id'], (string) ($body['currentPassword'] ?? ''))) return Response::apiError('current_password_required', 'The current administrator password is incorrect.', 403);
        $result = $decision === 'approved'
            ? $this->decisions->approve((int) $admin['id'], $id, (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent)
            : $this->decisions->reject((int) $admin['id'], $id, (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) {
            $conflict = str_contains($result->message, 'already been processed') || str_contains($result->message, 'not found');
            return Response::apiError($conflict ? 'decision_conflict' : 'validation_error', $result->message, $conflict ? 409 : 422);
        }
        $statement = $this->db->prepare("SELECT cl.id,cl.coid_id,c.coid,cl.claimant_user_id,CONCAT_WS(' ',u.first_name,u.last_name) claimant,u.email_normalized,cl.status,cl.claimant_statement,cl.evidence_metadata,cl.decision_reason,cl.processed_by_admin_id,pa.email_normalized processed_by,cl.submitted_at,cl.processed_at FROM coid_claims cl JOIN coids c ON c.id=cl.coid_id JOIN users u ON u.id=cl.claimant_user_id LEFT JOIN admin_users pa ON pa.id=cl.processed_by_admin_id WHERE cl.id=:id LIMIT 1");
        $statement->execute(['id' => $id]);
        return Response::apiSuccess(['claim' => $this->publicClaim($statement->fetch() ?: []), 'message' => $result->message]);
    }

    public function createPlaceholder(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $body = $request->jsonBody();
        if (!$this->login->confirm((int) $admin['id'], (string) ($body['currentPassword'] ?? ''))) return Response::apiError('current_password_required', 'The current administrator password is incorrect.', 403);
        $destinations = $body['destinations'] ?? [];
        if (!is_array($destinations) || !array_is_list($destinations)) return Response::apiError('validation_error', 'The destinations field must be an array.', 422);
        $handles = [];
        foreach ($destinations as $destination) {
            if (!is_array($destination) || !isset($destination['providerId']) || !is_string($destination['value'] ?? null)) return Response::apiError('validation_error', 'Each destination needs a providerId and string value.', 422);
            $providerId = filter_var($destination['providerId'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($providerId === false) return Response::apiError('validation_error', 'Each providerId must be a positive integer.', 422);
            $handles[(int) $providerId] = $destination['value'];
        }
        $result = $this->placeholders->create((int) $admin['id'], (string) ($body['coid'] ?? ''), (string) ($body['firstName'] ?? ''), (string) ($body['lastName'] ?? ''), filter_var($body['isClaimable'] ?? false, FILTER_VALIDATE_BOOLEAN), $handles, (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) return Response::apiError('validation_error', $result->message, 422);
        $statement = $this->db->prepare("SELECT c.id,c.coid,c.status,c.is_claimable,u.first_name,u.last_name FROM coids c JOIN users u ON u.id=c.user_id WHERE c.coid_lc=LOWER(:coid) LIMIT 1");
        $statement->execute(['coid' => trim((string) ($body['coid'] ?? ''))]);
        $row = $statement->fetch();
        return Response::apiSuccess(['placeholder' => is_array($row) ? ['id' => (int) $row['id'], 'coid' => (string) $row['coid'], 'firstName' => (string) $row['first_name'], 'lastName' => (string) ($row['last_name'] ?? ''), 'status' => (string) $row['status'], 'isClaimable' => (bool) $row['is_claimable']] : null, 'message' => $result->message], 201);
    }

    private function admin(Request $request): array|Response
    {
        $authorization = trim($request->header('Authorization') ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', $authorization, $matches) !== 1) return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        $admin = $this->tokens->authenticateAdmin(strtolower($matches[1]));
        if ($admin === null) return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        return in_array($admin['role'], ['admin', 'superadmin'], true) ? $admin : Response::apiError('forbidden', 'Administrator access is required to manage claims.', 403);
    }

    private function id(Request $request): ?int
    {
        $id = filter_var($request->routeParams['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : (int) $id;
    }

    private function publicClaim(array $row): array
    {
        $evidence = json_decode((string) ($row['evidence_metadata'] ?? ''), true);
        return ['id' => (int) ($row['id'] ?? 0), 'coidId' => (int) ($row['coid_id'] ?? 0), 'coid' => (string) ($row['coid'] ?? ''), 'claimantUserId' => (int) ($row['claimant_user_id'] ?? 0), 'claimant' => (string) ($row['claimant'] ?? ''), 'email' => (string) ($row['email_normalized'] ?? ''), 'status' => (string) ($row['status'] ?? ''), 'statement' => (string) ($row['claimant_statement'] ?? ''), 'evidenceReference' => is_array($evidence) ? ($evidence['reference'] ?? null) : null, 'decisionReason' => $row['decision_reason'] ?? null, 'processedBy' => $row['processed_by'] ?? null, 'submittedAt' => $row['submitted_at'] ?? null, 'processedAt' => $row['processed_at'] ?? null];
    }
}
