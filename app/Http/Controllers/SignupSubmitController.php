<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\SignupService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;

final class SignupSubmitController
{
    public function __construct(private SignupService $signup, private Session $session)
    {
    }

    public function __invoke(Request $request): Response
    {
        $csrf = $request->form['_csrf'] ?? '';
        if (!is_string($csrf) || !$this->session->validateToken($csrf)) {
            $this->session->flash('error', 'Your session expired. Please try again.');
            return Response::redirect('/signup', 303);
        }

        $result = $this->signup->signup(
            $this->value($request, 'email'),
            $this->value($request, 'password'),
            $this->value($request, 'first_name'),
            $this->value($request, 'last_name'),
            $request->clientKey(),
            $request->clientIp,
            $request->userAgent,
            ($request->form['legal_acceptance'] ?? null) === '1',
            $this->value($request, 'invite')
        );

        if (!$result->accepted) {
            $this->session->flash('error', $result->error ?? 'We could not create the account.');
            $invite = $this->value($request, 'invite');
            return Response::redirect('/signup'.($invite !== '' ? '?invite='.rawurlencode($invite) : ''), 303);
        }

        $this->session->flash('notice', 'If the address can be registered, a six-digit verification code has been sent.');
        return Response::redirect('/verify?email='.rawurlencode($this->value($request,'email')), 303);
    }

    private function value(Request $request, string $key): string
    {
        $value = $request->form[$key] ?? '';
        return is_string($value) ? $value : '';
    }
}
