<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;

final class LogoutController
{
    public function __construct(private Session $session)
    {
    }

    public function __invoke(Request $request): Response
    {
        $token = $request->form['_csrf'] ?? '';
        if (is_string($token) && $this->session->validateToken($token)) {
            $this->session->logout();
        }
        return Response::redirect('/login', 303);
    }
}

