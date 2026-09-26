<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\AuthenticatedPasswordChangeService;
use CareOfID\Http\AuthenticatedAdmin;
use CareOfID\Http\AuthenticatedUser;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;

final class PasswordChangeController
{
    public function __construct(
        private AuthenticatedPasswordChangeService $service,
        private Session $session,
        private PageRenderer $views,
        private ?AuthenticatedUser $user = null,
        private ?AuthenticatedAdmin $admin = null
    ) {
    }

    public function userForm(Request $request): Response
    {
        if ($this->user?->id() === null) {
            return Response::redirect('/login');
        }
        return $this->form(false);
    }

    public function userSubmit(Request $request): Response
    {
        $id = $this->user?->id();
        if ($id === null) {
            return Response::redirect('/login');
        }
        if (!$this->validCsrf($request)) {
            return Response::redirect('/account/password', 303);
        }
        $result = $this->service->changeUser($id, (string) ($request->form['current_password'] ?? ''), (string) ($request->form['new_password'] ?? ''), (string) ($request->form['confirm_password'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) {
            $this->session->flash('password_error', $result->message);
            return Response::redirect('/account/password', 303);
        }
        $this->session->logout();
        return $this->completed(false, $result->message);
    }

    public function adminForm(Request $request): Response
    {
        if ($this->admin?->identity() === null) {
            return Response::redirect('/admin/login');
        }
        return $this->form(true);
    }

    public function adminSubmit(Request $request): Response
    {
        $identity = $this->admin?->identity();
        if ($identity === null) {
            return Response::redirect('/admin/login');
        }
        if (!$this->validCsrf($request)) {
            return Response::redirect('/admin/password', 303);
        }
        $result = $this->service->changeAdmin((int) $identity['id'], (string) ($request->form['current_password'] ?? ''), (string) ($request->form['new_password'] ?? ''), (string) ($request->form['confirm_password'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        if (!$result->successful) {
            $this->session->flash('password_error', $result->message);
            return Response::redirect('/admin/password', 303);
        }
        $this->session->logout();
        return $this->completed(true, $result->message);
    }

    private function form(bool $admin): Response
    {
        $csrf = PageRenderer::escape($this->session->token());
        $error = $this->session->pullFlash('password_error');
        $notice = $error === null ? '' : '<div class="alert alert-error">'.PageRenderer::escape($error).'</div>';
        $back = $admin ? '/admin' : '/dashboard';
        $action = $admin ? '/admin/password' : '/account/password';
        $label = $admin ? 'administrator password' : 'password';
        $content = '<section class="card auth-card"><nav class="page-actions"><a href="'.$back.'">← Dashboard</a></nav><h1>Change '.$label.'</h1><p>This changes only your password; your email address remains the same. Success signs out every existing session.</p>'.$notice.'<form method="post" action="'.$action.'"><input type="hidden" name="_csrf" value="'.$csrf.'"><div class="field"><label for="current-password">Current password</label><input id="current-password" name="current_password" type="password" autocomplete="current-password" required></div><div class="field"><label for="new-password">New password</label><input id="new-password" name="new_password" type="password" minlength="12" autocomplete="new-password" required><p class="help">At least 12 characters containing a letter and number. Do not base it on your email address.</p></div><div class="field"><label for="confirm-password">Confirm new password</label><input id="confirm-password" name="confirm_password" type="password" minlength="12" autocomplete="new-password" required></div><button>Change password</button></form></section>';
        return Response::html($this->views->page('Change password', $content))->withHeader('Cache-Control', 'no-store');
    }

    private function completed(bool $admin, string $message): Response
    {
        $login = $admin ? '/admin/login' : '/login';
        $content = '<section class="card auth-card"><h1>Password changed</h1><div class="alert alert-success">'.PageRenderer::escape($message).'</div><p>A security notification was sent to your email address.</p><p><a href="'.$login.'">Sign in with the new password</a></p></section>';
        return Response::html($this->views->page('Password changed', $content))->withHeader('Cache-Control', 'no-store');
    }

    private function validCsrf(Request $request): bool
    {
        return $this->session->validateToken(is_string($request->form['_csrf'] ?? null) ? $request->form['_csrf'] : '');
    }
}

