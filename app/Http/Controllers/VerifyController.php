<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\VerificationService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;

final class VerifyController
{
    public function __construct(private VerificationService $verification, private PageRenderer $views, private Session $session)
    {
    }

    public function __invoke(Request $request): Response
    {
        $email=is_string($request->query['email']??null)?$request->query['email']:'';
        if($request->method==='GET'){
            $csrf=PageRenderer::escape($this->session->token());$shown=PageRenderer::escape($email);
            $content="<section class=\"card auth-card\"><h1>Verify your email</h1><p>Enter the six-digit code sent to your email. It expires after five minutes.</p><form method=\"post\" action=\"/verify\"><input type=\"hidden\" name=\"_csrf\" value=\"{$csrf}\"><div class=\"field\"><label>Email address<input type=\"email\" name=\"email\" value=\"{$shown}\" required></label></div><div class=\"field\"><label>Six-digit code<input name=\"code\" inputmode=\"numeric\" pattern=\"[0-9]{6}\" maxlength=\"6\" required></label></div><button>Verify email</button></form><p><a href=\"/verify/resend\">Send a new code</a></p></section>";
            return Response::html($this->views->page('Verify email',$content))->withHeader('Cache-Control','no-store');
        }
        if(!$this->session->validateToken(is_string($request->form['_csrf']??null)?$request->form['_csrf']:''))return Response::redirect('/verify',303);
        $email=is_string($request->form['email']??null)?$request->form['email']:'';$code=is_string($request->form['code']??null)?$request->form['code']:'';
        $result = $this->verification->verify($email,$code);
        $class = $result->verified ? 'alert-success' : 'alert-error';
        $message = PageRenderer::escape($result->message);
        $next = $result->verified
            ? '<a class="button" href="/login">Continue to sign in</a>'
            : '<a class="button" href="/verify?email='.rawurlencode($email).'">Try again</a>';
        $content = "<section class=\"card auth-card\"><h1>Email verification</h1><div class=\"alert {$class}\" role=\"status\">{$message}</div>{$next}</section>";

        return Response::html($this->views->page('Verify email', $content), $result->verified ? 200 : 400);
    }
}
