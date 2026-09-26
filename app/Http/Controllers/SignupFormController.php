<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\PilotInvitationService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;

final class SignupFormController
{
    public function __construct(private Session $session, private PageRenderer $views, private bool $pilotInvitationOnly = false, private ?PilotInvitationService $pilotInvitations = null)
    {
    }

    public function __invoke(Request $request): Response
    {
        $error = $this->session->pullFlash('error');
        $notice = $this->session->pullFlash('notice');
        $messages = '';
        if ($error !== null) {
            $messages .= '<div class="alert alert-error" role="alert">' . PageRenderer::escape($error) . '</div>';
        }
        if ($notice !== null) {
            $messages .= '<div class="alert alert-success" role="status">' . PageRenderer::escape($notice) . '</div>';
        }
        $token = PageRenderer::escape($this->session->token());
        $invitationToken = is_string($request->query['invite'] ?? null) ? (string) $request->query['invite'] : '';
        $invitation = $this->pilotInvitationOnly ? $this->pilotInvitations?->inspect($invitationToken) : null;
        if ($this->pilotInvitationOnly && $invitation === null) {
            $content = <<<HTML
<section class="card auth-card">
    <h1>Private CareOfID pilot</h1>
    {$messages}
    <p>New accounts are currently available by invitation only. Open the unique invitation link sent to your email address.</p>
    <p>If your link expired or was already used, ask the CareOfID pilot administrator for a new invitation.</p>
    <p><a href="/login">Already registered? Sign in</a></p>
</section>
HTML;
            return Response::html($this->views->page('Invitation required', $content))->withHeader('Cache-Control', 'no-store');
        }
        $invitedEmail = $invitation !== null ? PageRenderer::escape((string) $invitation['email_normalized']) : '';
        $emailField = $invitation !== null
            ? '<div class="field"><label for="email">Invited email address</label><input id="email" name="email" type="email" value="'.$invitedEmail.'" readonly required><input type="hidden" name="invite" value="'.PageRenderer::escape($invitationToken).'"></div>'
            : '<div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" required maxlength="254" autocomplete="email" inputmode="email"></div>';
        $intro = $this->pilotInvitationOnly ? 'Complete your invited registration, verify your email, then create your unique COID.' : 'Register free, verify your email, then create your unique COID.';

        $content = <<<HTML
<section class="card auth-card">
    <h1>Create your CareOfID account</h1>
    <p>{$intro}</p>
    {$messages}
    <form method="post" action="/signup" novalidate>
        <input type="hidden" name="_csrf" value="{$token}">
        <div class="field"><label for="first_name">First name</label><input id="first_name" name="first_name" required maxlength="100" autocomplete="given-name"></div>
        <div class="field"><label for="last_name">Last name or suffix <span class="help">(optional)</span></label><input id="last_name" name="last_name" maxlength="100" autocomplete="family-name"></div>
        {$emailField}
        <div class="field"><label for="password">Password</label><p id="password-help" class="help">Use at least 12 characters, including a letter and a number.</p><input id="password" name="password" type="password" required minlength="12" maxlength="1024" autocomplete="new-password" aria-describedby="password-help"></div>
        <label class="choice legal-acceptance"><input type="checkbox" name="legal_acceptance" value="1" required> <span>I agree to the <a href="/terms" target="_blank">Terms of Service</a> and <a href="/coid-policy" target="_blank">COID Identifier Policy</a>, including CareOfID’s authority to restrict, rename, transfer, or cancel identifiers under that policy.</span></label>
        <button type="submit">Create account</button>
    </form>
    <p><a href="/verify/resend">Didn't receive your verification email? Resend it</a></p>
    <p><a href="/login">Already registered? Sign in</a></p>
</section>
HTML;

        return Response::html($this->views->page('Sign up', $content));
    }
}
