<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\VerificationResendService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;

final class VerificationResendController
{
    public function __construct(private VerificationResendService $resend, private Session $session)
    {
    }

    public function __invoke(Request $request): Response
    {
        $csrf = $request->form['_csrf'] ?? '';
        if (!is_string($csrf) || !$this->session->validateToken($csrf)) {
            return Response::redirect('/verify/resend', 303);
        }
        $email = $request->form['email'] ?? '';
        $result = $this->resend->request(is_string($email) ? $email : '', $request->clientKey(), $request->clientIp, $request->userAgent);
        $this->session->flash('notice', $result->message);
        return Response::redirect('/verify/resend', 303);
    }
}
