<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Identity\CoidCreationService;
use CareOfID\Domain\Identity\CoidRepository;
use CareOfID\Http\AuthenticatedUser;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;

final class CoidCreateController
{
    public function __construct(
        private AuthenticatedUser $auth,
        private CoidRepository $coids,
        private CoidCreationService $creation,
        private Session $session,
        private PageRenderer $views
    ) {
    }

    public function form(Request $request): Response
    {
        $userId = $this->auth->id();
        if ($userId === null) {
            return Response::redirect('/login', 302);
        }
        if ($this->coids->findByUser($userId) !== null) {
            return Response::redirect('/dashboard', 302);
        }
        $error = $this->session->pullFlash('coid_error');
        $alert = $error ? '<div class="alert alert-error" role="alert">' . PageRenderer::escape($error) . '</div>' : '';
        $csrf = PageRenderer::escape($this->session->token());
        $content = <<<HTML
<section class="card auth-card"><h1>Create your COID</h1>
<p>Your COID becomes your public CareOfID address. Display capitalization is preserved, but availability is case-insensitive.</p>{$alert}
<form method="post" action="/coid/create">
<input type="hidden" name="_csrf" value="{$csrf}">
<div class="field"><label for="coid">Choose your COID</label><p id="coid-help" class="help">3–32 characters. Start with a letter. Use letters, numbers, dots, underscores, or hyphens.</p><input id="coid" name="coid" required minlength="3" maxlength="32" pattern="[A-Za-z][A-Za-z0-9._-]{2,31}" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="coid-help"></div>
<button type="submit">Create COID</button> <a href="/dashboard">Cancel</a>
</form></section>
HTML;
        return Response::html($this->views->page('Create COID', $content));
    }

    public function submit(Request $request): Response
    {
        $userId = $this->auth->id();
        if ($userId === null) {
            return Response::redirect('/login', 303);
        }
        $csrf = $request->form['_csrf'] ?? '';
        if (!is_string($csrf) || !$this->session->validateToken($csrf)) {
            $this->session->flash('coid_error', 'Your session expired. Please try again.');
            return Response::redirect('/coid/create', 303);
        }
        $requested = $request->form['coid'] ?? '';
        $result = $this->creation->create(
            $userId,
            is_string($requested) ? $requested : '',
            $request->correlationId,
            $request->clientIp,
            $request->userAgent
        );
        if (!$result->created) {
            $this->session->flash('coid_error', $result->message);
            return Response::redirect('/coid/create', 303);
        }
        $this->session->flash('message', $result->message);
        return Response::redirect('/dashboard', 303);
    }
}

