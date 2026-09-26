<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\LoginService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;

final class LoginSubmitController
{
    public function __construct(private LoginService $login, private Session $session)
    {
    }

    public function __invoke(Request $request): Response
    {
        $returnTo = $this->returnTo($request->form['return_to'] ?? null);
        $loginUrl = $returnTo === null ? '/login' : '/login?return_to=' . rawurlencode($returnTo);
        if (!$this->csrf($request)) {
            $this->session->flash('error', 'Your session expired. Please try again.');
            return Response::redirect($loginUrl, 303);
        }
        $result = $this->login->login($this->value($request, 'email'), $this->value($request, 'password'), $request->clientKey());
        if (!$result->authenticated) {
            $this->session->flash('error', $result->message);
            return Response::redirect($loginUrl, 303);
        }
        $this->session->login($result->userId ?? 0, $result->sessionVersion ?? 0);
        return Response::redirect($returnTo ?? '/dashboard', 303);
    }

    private function csrf(Request $request): bool
    {
        $token = $request->form['_csrf'] ?? '';
        return is_string($token) && $this->session->validateToken($token);
    }

    private function value(Request $request, string $key): string
    {
        $value = $request->form[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    private function returnTo(mixed $value): ?string
    {
        if (!is_string($value) || !str_starts_with($value, '/') || str_starts_with($value, '//') || str_contains($value, "\n") || str_contains($value, "\r")) return null;
        return parse_url($value, PHP_URL_PATH) === '/claim' ? $value : null;
    }
}
