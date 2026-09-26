<?php
declare(strict_types=1);
namespace CareOfID\Http\Controllers;
use CareOfID\Domain\Claim\ClaimService;
use CareOfID\Http\AuthenticatedUser;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;
final class ClaimController
{
    public function __construct(private AuthenticatedUser $auth,private ClaimService $claims,private Session $session,private PageRenderer $views){}
    public function form(Request $r):Response
    {
        $requested=(string)($r->query['coid']??'');if($this->auth->id()===null){$return='/claim?coid='.rawurlencode($requested);return Response::redirect('/login?return_to='.rawurlencode($return));}$csrf=PageRenderer::escape($this->session->token());$coid=PageRenderer::escape($requested);$error=$this->session->pullFlash('claim_error');$notice=$error?'<div class="alert alert-error">'.PageRenderer::escape($error).'</div>':'';
        $content="<section class=\"card auth-card\"><nav class=\"page-actions\"><a href=\"/dashboard\">← Back to dashboard</a></nav><h1>Claim an existing COID</h1><p>Claims are accepted only for administrator-created claimable COIDs. Your email must already be verified, and an administrator will review the evidence before ownership changes.</p>{$notice}<form method=\"post\" action=\"/claim\"><input type=\"hidden\" name=\"_csrf\" value=\"{$csrf}\"><div class=\"field\"><label for=\"claim-coid\">COID</label><input id=\"claim-coid\" name=\"coid\" value=\"{$coid}\" maxlength=\"32\" required></div><div class=\"field\"><label for=\"claim-statement\">Your connection to this COID</label><textarea id=\"claim-statement\" name=\"statement\" minlength=\"20\" maxlength=\"2000\" required></textarea></div><div class=\"field\"><label for=\"claim-evidence\">Ownership evidence reference</label><input id=\"claim-evidence\" name=\"evidence\" maxlength=\"500\" required><p class=\"help\">For example, an official website, registered organization reference, or public profile. Do not submit passwords or identity-document numbers.</p></div><button>Submit claim</button></form></section>";
        return Response::html($this->views->page('Claim a COID',$content));
    }
    public function submit(Request $r):Response
    {
        $uid=$this->auth->id();if($uid===null)return Response::redirect('/login');if(!$this->session->validateToken(is_string($r->form['_csrf']??null)?$r->form['_csrf']:'')){$this->session->flash('claim_error','Your session expired. Please try again.');return Response::redirect('/claim',303);}$result=$this->claims->submit($uid,(string)($r->form['coid']??''),(string)($r->form['statement']??''),(string)($r->form['evidence']??''),$r->correlationId,$r->clientIp,$r->userAgent);if($result->successful){$this->session->flash('message',$result->message);return Response::redirect('/dashboard',303);}$this->session->flash('claim_error',$result->message);return Response::redirect('/claim?coid='.rawurlencode((string)($r->form['coid']??'')),303);
    }
}
