<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Support\ContactService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;
use PDO;

final class ApiContactController
{
    public function __construct(private ApiTokenService $tokens, private ContactService $contacts, private PDO $database)
    {
    }

    public function submit(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }
        $body = $request->jsonBody();
        $name = trim((string) $user['first_name'] . ' ' . (string) ($user['last_name'] ?? ''));
        $result = $this->contacts->submit(
            $name,
            (string) $user['email'],
            $this->string($body, 'category'),
            $this->string($body, 'subject'),
            $this->string($body, 'message'),
            $request->clientKey(),
            '',
            $request->clientIp
        );
        if (!$result->successful) {
            return Response::apiError('contact_ticket_rejected', $result->message, 422);
        }

        preg_match('/CF-[0-9]{6}-[A-F0-9]{6}/', $result->message, $matches);
        return Response::apiSuccess([
            'message' => $result->message,
            'reference' => $matches[0] ?? null,
        ], 201);
    }

    public function submitGuest(Request $request): Response
    {
        $body = $request->jsonBody();
        $result = $this->contacts->submit(
            $this->string($body, 'name'),
            $this->string($body, 'replyEmail'),
            $this->string($body, 'requestType'),
            $this->string($body, 'subject'),
            $this->string($body, 'message'),
            $request->clientKey(),
            '',
            $request->clientIp
        );
        if (!$result->successful) {
            return Response::apiError('contact_ticket_rejected', $result->message, 422);
        }
        preg_match('/CF-[0-9]{6}-[A-F0-9]{6}/', $result->message, $matches);
        return Response::apiSuccess(['message' => $result->message, 'reference' => $matches[0] ?? null], 201);
    }

    public function mine(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }

        $statement = $this->database->prepare(<<<'SQL'
SELECT reference_code, category, subject, status, submitted_at, updated_at
FROM contact_tickets
WHERE reply_email_normalized = :email
ORDER BY submitted_at DESC
LIMIT 100
SQL);
        $statement->execute(['email' => $user['email']]);
        $tickets = array_map(static fn (array $ticket): array => [
            'reference' => (string) $ticket['reference_code'],
            'category' => (string) $ticket['category'],
            'subject' => (string) $ticket['subject'],
            'status' => (string) $ticket['status'],
            'submittedAt' => (string) $ticket['submitted_at'],
            'updatedAt' => (string) $ticket['updated_at'],
        ], $statement->fetchAll());

        return Response::apiSuccess(['tickets' => $tickets]);
    }

    /** @return array<string, mixed>|null */
    private function user(Request $request): ?array
    {
        $authorization = $request->header('Authorization') ?? '';
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', trim($authorization), $matches) !== 1) {
            return null;
        }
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
