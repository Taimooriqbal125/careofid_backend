<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Support\ContactTicketService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;

final class ApiAdminContactController
{
    public function __construct(private ApiTokenService $tokens, private ContactTicketService $tickets) {}

    public function index(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $tickets = $this->tickets->search((string) ($request->query['status'] ?? 'all'), (string) ($request->query['q'] ?? ''));
        return Response::apiSuccess(['tickets' => array_map($this->publicTicket(...), $tickets), 'count' => count($tickets)]);
    }

    public function show(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $id = filter_var($request->routeParams['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $ticket = $id === false ? null : $this->tickets->find((int) $id);
        return $ticket === null ? Response::apiError('not_found', 'Contact ticket not found.', 404) : Response::apiSuccess(['ticket' => $this->publicTicket($ticket)]);
    }

    public function update(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        if (!in_array($admin['role'], ['admin', 'superadmin'], true)) return Response::apiError('forbidden', 'Administrator access is required to update contact tickets.', 403);
        $id = filter_var($request->routeParams['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) return Response::apiError('invalid_id', 'A valid ticket ID is required.', 422);
        $body = $request->jsonBody();
        $result = $this->tickets->update((int) $admin['id'], (int) $id, (string) ($body['status'] ?? ''), (string) ($body['note'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) {
            $notFound = str_contains($result->message, 'not found');
            return Response::apiError($notFound ? 'not_found' : 'validation_error', $result->message, $notFound ? 404 : 422);
        }
        return Response::apiSuccess(['ticket' => $this->publicTicket($this->tickets->find((int) $id) ?? []), 'message' => $result->message]);
    }

    private function admin(Request $request): array|Response
    {
        $authorization = trim($request->header('Authorization') ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', $authorization, $matches) !== 1) return $this->unauthorized();
        $admin = $this->tokens->authenticateAdmin(strtolower($matches[1]));
        return $admin === null ? $this->unauthorized() : $admin;
    }

    private function publicTicket(array $ticket): array
    {
        return [
            'id' => (int) ($ticket['id'] ?? 0),
            'referenceCode' => (string) ($ticket['reference_code'] ?? ''),
            'name' => (string) ($ticket['name'] ?? ''),
            'email' => (string) ($ticket['reply_email_normalized'] ?? ''),
            'subject' => (string) ($ticket['subject'] ?? ''),
            'message' => (string) ($ticket['message'] ?? ''),
            'status' => (string) ($ticket['status'] ?? ''),
            'resolutionNote' => $ticket['resolution_note'] ?? null,
            'assignedEmail' => $ticket['assigned_email'] ?? null,
            'submittedAt' => $ticket['submitted_at'] ?? null,
        ];
    }

    private function unauthorized(): Response { return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401); }
}
