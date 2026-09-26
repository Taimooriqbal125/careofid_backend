<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Payment\BillingService;
use CareOfID\Http\AuthenticatedUser;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;

final class BillingController
{
    public function __construct(private AuthenticatedUser $auth,private BillingService $service,private Session $session){}
    public function cancel(Request $request):Response{return $this->act($request,fn(int $id)=>$this->service->cancelRenewal($id,$request->correlationId,$request->clientIp,$request->userAgent));}
    public function resume(Request $request):Response{return $this->act($request,fn(int $id)=>$this->service->resumeRenewal($id,$request->correlationId,$request->clientIp,$request->userAgent));}
    public function refund(Request $request):Response{return $this->act($request,fn(int $id)=>$this->service->requestRefund($id,is_string($request->form['reason']??null)?$request->form['reason']:'',$request->correlationId,$request->clientIp,$request->userAgent));}
    private function act(Request $request,callable $action):Response{$id=$this->auth->id();if($id===null)return Response::redirect('/login');if(!$this->session->validateToken(is_string($request->form['_csrf']??null)?$request->form['_csrf']:'')){$this->session->flash('billing_error','Your session expired. Please try again.');return Response::redirect('/shopping',303);}$result=$action($id);$this->session->flash($result->successful?'billing_notice':'billing_error',$result->message);return Response::redirect('/shopping',303);}
}
