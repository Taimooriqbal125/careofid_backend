<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\PilotInvitationService;
use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Http\AuthenticatedAdmin;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;
use InvalidArgumentException;

final class AdminPilotInvitationController
{
    public function __construct(
        private AuthenticatedAdmin $auth,
        private AdminLoginService $login,
        private PilotInvitationService $invitations,
        private Session $session,
        private PageRenderer $views
    ) {
    }

    public function index(Request $request): Response
    {
        if ($this->superadmin() === null) {
            return $this->denied();
        }
        $rows = '';
        $now = new \DateTimeImmutable();
        foreach ($this->invitations->recent() as $invitation) {
            $id = (int) $invitation['id'];
            $status = $invitation['consumed_at'] !== null ? 'Used' : ($invitation['revoked_at'] !== null ? 'Revoked' : (new \DateTimeImmutable((string) $invitation['expires_at']) <= $now ? 'Expired' : 'Available'));
            $revoke = $status === 'Available' ? '<form class="invitation-revoke-form" method="post" action="/admin/pilot-invitations/revoke"><input type="hidden" name="_csrf" value="'.PageRenderer::escape($this->session->token()).'"><input type="hidden" name="id" value="'.$id.'"><div class="field"><label for="revoke-reason-'.$id.'">Reason for revocation</label><input id="revoke-reason-'.$id.'" name="reason" minlength="10" maxlength="1000" required></div><div class="field"><label for="revoke-password-'.$id.'">Confirm Superadmin password</label><input id="revoke-password-'.$id.'" name="password" type="password" autocomplete="current-password" required></div><button class="button-danger">Revoke invitation</button></form>' : '';
            $rows .= '<li class="result-card invitation-card"><strong>'.PageRenderer::escape((string) $invitation['email_normalized']).'</strong><span>'.$status.' · expires '.PageRenderer::escape((string) $invitation['expires_at']).' · invited by '.PageRenderer::escape((string) $invitation['created_by']).'</span>'.$revoke.'</li>';
        }
        if ($rows === '') {
            $rows = '<li>No pilot invitations have been created.</li>';
        }
        $notice = $this->notices();
        $csrf = PageRenderer::escape($this->session->token());
        $content = <<<HTML
<section class="card">
<nav class="page-actions"><a href="/admin">← Administrator dashboard</a></nav>
<h1>Pilot invitations</h1>
<p>Create an email-bound, one-time registration link. Links expire automatically and cannot be reused.</p>
{$notice}
<form method="post" action="/admin/pilot-invitations/create" class="auth-card">
<input type="hidden" name="_csrf" value="{$csrf}">
<div class="field"><label for="invite-email">Invitee email</label><input id="invite-email" name="email" type="email" maxlength="254" required></div>
<div class="field"><label for="valid-days">Valid for</label><select id="valid-days" name="valid_days"><option value="7">7 days</option><option value="14">14 days</option><option value="30">30 days</option></select></div>
<div class="field"><label for="invite-reason">Administrative reason</label><textarea id="invite-reason" name="reason" minlength="10" maxlength="1000" required></textarea></div>
<div class="field"><label for="invite-password">Confirm your Superadmin password</label><input id="invite-password" name="password" type="password" required></div>
<button>Create and email invitation</button>
</form>
<h2>Recent invitations</h2><ul class="search-results">{$rows}</ul>
</section>
HTML;
        return Response::html($this->views->page('Pilot invitations', $content))->withHeader('Cache-Control', 'no-store');
    }

    public function create(Request $request): Response
    {
        $actor = $this->authorized($request);
        if ($actor instanceof Response) {
            return $actor;
        }
        try {
            $this->invitations->create((int) $actor['id'], (string) ($request->form['email'] ?? ''), (int) ($request->form['valid_days'] ?? 7), (string) ($request->form['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
            $this->session->flash('pilot_message', 'The invitation was created and queued for email delivery.');
        } catch (InvalidArgumentException $exception) {
            $this->session->flash('pilot_error', $exception->getMessage());
        }
        return Response::redirect('/admin/pilot-invitations', 303);
    }

    public function revoke(Request $request): Response
    {
        $actor = $this->authorized($request);
        if ($actor instanceof Response) {
            return $actor;
        }
        $id = filter_var($request->form['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        try {
            $revoked = $id !== false && $this->invitations->revoke((int) $actor['id'], (int) $id, (string) ($request->form['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
            $this->session->flash($revoked ? 'pilot_message' : 'pilot_error', $revoked ? 'The invitation was revoked.' : 'That invitation is no longer available.');
        } catch (InvalidArgumentException $exception) {
            $this->session->flash('pilot_error', $exception->getMessage());
        }
        return Response::redirect('/admin/pilot-invitations', 303);
    }

    /** @return array<string, mixed>|Response */
    private function authorized(Request $request): array|Response
    {
        $actor = $this->superadmin();
        if ($actor === null) {
            return $this->denied();
        }
        if (!$this->session->validateToken((string) ($request->form['_csrf'] ?? ''))) {
            return Response::redirect('/admin/pilot-invitations', 303);
        }
        if (!$this->login->confirm((int) $actor['id'], (string) ($request->form['password'] ?? ''))) {
            $this->session->flash('pilot_error', 'Superadmin password confirmation failed.');
            return Response::redirect('/admin/pilot-invitations', 303);
        }
        return $actor;
    }

    /** @return array<string, mixed>|null */
    private function superadmin(): ?array
    {
        $identity = $this->auth->identity();
        return $identity !== null && $identity['role'] === 'superadmin' ? $identity : null;
    }

    private function denied(): Response
    {
        return Response::html('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
    }

    private function notices(): string
    {
        $message = $this->session->pullFlash('pilot_message');
        $error = $this->session->pullFlash('pilot_error');
        return $message !== null ? '<div class="alert alert-success">'.PageRenderer::escape($message).'</div>' : ($error !== null ? '<div class="alert alert-error">'.PageRenderer::escape($error).'</div>' : '');
    }
}
