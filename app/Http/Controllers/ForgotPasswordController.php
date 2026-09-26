<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\PasswordResetService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;

final class ForgotPasswordController
{
    public function __construct(private PasswordResetService $resets, private Session $session, private PageRenderer $views)
    {
    }

    public function form(Request $request): Response
    {
        $message = $this->session->pullFlash('message');
        $alert = $message ? '<div class="alert alert-success" role="status">' . PageRenderer::escape($message) . '</div>' : '';
        $csrf = PageRenderer::escape($this->session->token());
        $content = <<<HTML
<section class="card auth-card"><nav class="page-actions"><a href="/">Home</a><a href="/login">Sign in</a></nav><h1>Reset your password</h1><p>Enter your email and we will send reset instructions if an active account exists.</p>{$alert}
<form method="post" action="/forgot-password"><input type="hidden" name="_csrf" value="{$csrf}"><div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" required autocomplete="email"></div><button type="submit">Send reset link</button></form><p><a href="/">Return home</a> · <a href="/login">Return to sign in</a></p></section>
HTML;
        return Response::html($this->views->page('Forgot password', $content));
    }

    public function submit(Request $request): Response
    {
        $csrf = $request->form['_csrf'] ?? '';
        if (!is_string($csrf) || !$this->session->validateToken($csrf)) {
            return Response::redirect('/forgot-password', 303);
        }
        $email = $request->form['email'] ?? '';
        $result = $this->resets->request(is_string($email) ? $email : '', $request->clientKey(), $request->clientIp, $request->userAgent);
        $this->session->flash('message', $result->message);
        return Response::redirect('/forgot-password', 303);
    }
}
