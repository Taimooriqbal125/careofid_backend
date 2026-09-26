<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\PasswordResetService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;

final class ResetPasswordController
{
    public function __construct(private PasswordResetService $resets, private Session $session, private PageRenderer $views)
    {
    }

    public function form(Request $request): Response
    {
        $token = $request->query['token'] ?? '';
        $token = is_string($token) ? $token : '';
        $csrf = PageRenderer::escape($this->session->token());
        $safeToken = PageRenderer::escape($token);
        $error = $this->session->pullFlash('error');
        $alert = $error ? '<div class="alert alert-error" role="alert">' . PageRenderer::escape($error) . '</div>' : '';
        $content = <<<HTML
<section class="card auth-card"><nav class="page-actions"><a href="/">Home</a><a href="/login">Sign in</a></nav><h1>Choose a new password</h1>{$alert}
<form method="post" action="/reset-password"><input type="hidden" name="_csrf" value="{$csrf}"><input type="hidden" name="token" value="{$safeToken}"><div class="field"><label for="password">New password</label><p id="password-help" class="help">Use at least 12 characters, including a letter and a number.</p><input id="password" name="password" type="password" required minlength="12" autocomplete="new-password" aria-describedby="password-help"></div><div class="field"><label for="password-confirmation">Confirm new password</label><input id="password-confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password"></div><button type="submit">Change password</button></form></section>
HTML;
        return Response::html($this->views->page('New password', $content));
    }

    public function submit(Request $request): Response
    {
        $csrf = $request->form['_csrf'] ?? '';
        if (!is_string($csrf) || !$this->session->validateToken($csrf)) {
            return Response::redirect('/forgot-password', 303);
        }
        $token = $request->form['token'] ?? '';
        $password = $request->form['password'] ?? '';
        $confirmation = $request->form['password_confirmation'] ?? '';
        $result = $this->resets->reset(is_string($token) ? $token : '', is_string($password) ? $password : '', is_string($confirmation) ? $confirmation : '');
        if (!$result->successful) {
            $this->session->flash('error', $result->message);
            return Response::redirect('/reset-password?token=' . rawurlencode(is_string($token) ? $token : ''), 303);
        }
        $this->session->flash('message', $result->message);
        return Response::redirect('/login', 303);
    }
}
