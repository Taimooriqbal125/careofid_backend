<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Http\Request;use CareOfID\Http\Response;use CareOfID\Http\Session;use CareOfID\Http\View\PageRenderer;
final class VerificationResendFormController
{
    public function __construct(private Session $session,private PageRenderer $views){}
    public function __invoke(Request $request):Response
    {
        $notice=$this->session->pullFlash('notice');$message=$notice?'<div class="alert alert-success" role="status">'.PageRenderer::escape($notice).'</div>':'';$token=PageRenderer::escape($this->session->token());
        $content=<<<HTML
<section class="card auth-card"><h1>Send a new verification code</h1><p>Codes are valid for five minutes. You can request a new code after 60 seconds.</p>{$message}<form method="post" action="/verify/resend"><input type="hidden" name="_csrf" value="{$token}"><div class="field"><label for="email">Account email address</label><input id="email" name="email" type="email" required maxlength="254" autocomplete="email" inputmode="email"></div><button type="submit">Send new code</button></form><p><a href="/verify">Enter a code</a></p></section>
HTML;
        return Response::html($this->views->page('Resend verification email',$content))->withHeader('Cache-Control','private, no-store');
    }
}
