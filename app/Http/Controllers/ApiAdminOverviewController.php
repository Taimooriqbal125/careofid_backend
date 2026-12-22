<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Payment\PaymentStatusRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;
use PDO;

final class ApiAdminOverviewController
{
    public function __construct(private ApiTokenService $tokens, private PaymentStatusRepository $payments, private PDO $db) {}

    public function dashboard(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $metrics = [
            'pendingClaims' => $this->count("SELECT COUNT(*) FROM coid_claims WHERE status='pending'"),
            'pendingCoidChanges' => $this->count("SELECT COUNT(*) FROM coid_change_requests WHERE status='pending'"),
            'openContactTickets' => $this->count("SELECT COUNT(*) FROM contact_tickets WHERE status IN ('new','open','in_progress')"),
            'providersPendingReview' => $this->count("SELECT COUNT(*) FROM providers WHERE moderation_status='pending'"),
        ];
        if ($admin['role'] === 'superadmin') {
            $metrics['paidSubscriptions'] = $this->count("SELECT COUNT(*) FROM entitlements WHERE plan='paid'");
            $metrics['activePaidSubscriptions'] = $this->count("SELECT COUNT(*) FROM entitlements WHERE plan='paid' AND status='active'");
        }
        return Response::apiSuccess(['admin' => ['id' => (int) $admin['id'], 'role' => (string) $admin['role']], 'summary' => $metrics]);
    }

    public function subscriptions(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        if ($admin['role'] !== 'superadmin') return Response::apiError('forbidden', 'Superadministrator access is required to view subscriptions.', 403);
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $result = $this->payments->search((string) ($request->query['q'] ?? ''), (string) ($request->query['status'] ?? 'all'), $page);
        $rows = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'userId' => (int) $row['user_id'],
            'email' => $row['email_normalized'],
            'coid' => $row['coid'],
            'status' => $row['status'],
            'cancelAtPeriodEnd' => (bool) $row['cancel_at_period_end'],
            'effectiveAt' => $row['effective_at'],
            'expiresAt' => $row['expires_at'],
            'graceEndsAt' => $row['grace_ends_at'],
            'stripeCustomerId' => $row['stripe_customer_id'],
            'stripeSubscriptionId' => $row['stripe_subscription_id'],
            'refundStatus' => $row['refund_status'],
        ], $result['results']);
        return Response::apiSuccess(['subscriptions' => $rows, 'pagination' => ['page' => (int) $result['page'], 'perPage' => (int) $result['per_page'], 'total' => (int) $result['total']]]);
    }

    private function admin(Request $request): array|Response
    {
        $authorization = trim($request->header('Authorization') ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', $authorization, $matches) !== 1) return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        $admin = $this->tokens->authenticateAdmin(strtolower($matches[1]));
        return $admin === null ? Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401) : $admin;
    }

    private function count(string $sql): int
    {
        return (int) $this->db->query($sql)->fetchColumn();
    }
}
