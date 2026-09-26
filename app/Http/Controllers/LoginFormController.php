<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;

final class LoginFormController
{
    public function __construct(private Session $session, private PageRenderer $views)
    {
    }

    public function __invoke(Request $request): Response
    {
        $message = $this->session->pullFlash('message');
        $error = $this->session->pullFlash('error');
        $alerts = $message ? '<div class="alert alert-success" role="status">' . PageRenderer::escape($message) . '</div>' : '';
        $alerts .= $error ? '<div class="alert alert-error" role="alert">' . PageRenderer::escape($error) . '</div>' : '';
        $csrf = PageRenderer::escape($this->session->token());
        $returnTo = $this->returnTo($request->query['return_to'] ?? null);
        $returnField = $returnTo === null ? '' : '<input type="hidden" name="return_to" value="' . PageRenderer::escape($returnTo) . '">';
        $claimNotice = $returnTo !== null && str_starts_with($returnTo, '/claim?') ? '<div class="alert" role="status">Sign in to continue your COID ownership claim.</div>' : '';
        $content = <<<HTML
<section class="card auth-card"><nav class="page-actions"><a href="/">Home</a></nav><h1>Sign in</h1>{$alerts}{$claimNotice}
<form method="post" action="/login">
<input type="hidden" name="_csrf" value="{$csrf}">
{$returnField}
<div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" required autocomplete="email"></div>
<div class="field"><label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="current-password"></div>
<button type="submit">Sign in</button>
</form>
<p><a href="/forgot-password">Forgot your password?</a></p>
<p><a href="/signup">Create an account</a></p>
</section>
HTML;
        return Response::html($this->views->page('Sign in', $content));
    }

    private function returnTo(mixed $value): ?string
    {
        if (!is_string($value) || !str_starts_with($value, '/') || str_starts_with($value, '//') || str_contains($value, "\n") || str_contains($value, "\r")) return null;
        $path = parse_url($value, PHP_URL_PATH);
        return $path === '/claim' ? $value : null;
    }
}
