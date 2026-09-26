<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Payment\CheckoutService;
use CareOfID\Http\AuthenticatedUser;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;

final class CheckoutController
{
    public function __construct(private AuthenticatedUser $auth, private CheckoutService $service, private Session $session) {}

    public function __invoke(Request $request): Response
    {
        $userId=$this->auth->id();if($userId===null)return Response::redirect('/login');
        if(!$this->session->validateToken(is_string($request->form['_csrf']??null)?$request->form['_csrf']:'')){$this->session->flash('checkout_error','Your session expired. Please try again.');return Response::redirect('/shopping',303);}
        $result=$this->service->start($userId);
        if(!$result['successful']||$result['url']===null){$this->session->flash('checkout_error',$result['message']);return Response::redirect('/shopping',303);}
        return Response::externalRedirect($result['url']);
    }
}
